<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class SaleConcurrencyTest extends TestCase
{
    private static ?Process $server = null;

    private static string $baseUrl = '';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        $host = '127.0.0.1';
        $port = (string) random_int(18020, 18999);
        self::$baseUrl = "http://{$host}:{$port}";
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$server) {
            self::$server->stop(2);
            self::$server = null;
        }

        parent::tearDownAfterClass();
    }

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'mysql']);
        config(['database.connections.mysql.database' => env('DB_DATABASE', 'koperasi_test')]);
        DB::purge('mysql');
        DB::reconnect('mysql');

        Artisan::call('migrate:fresh', ['--force' => true]);

        $this->startServerIfNeeded();
    }

    protected function tearDown(): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        foreach (['stock_movements', 'sale_items', 'sales', 'personal_access_tokens', 'products', 'categories', 'users'] as $table) {
            DB::table($table)->truncate();
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        parent::tearDown();
    }

    private function startServerIfNeeded(): void
    {
        if (self::$server && self::$server->isRunning()) {
            return;
        }

        $env = self::buildProcessEnv();
        $env['APP_ENV'] = 'testing';
        $env['DB_CONNECTION'] = 'mysql';
        $env['DB_HOST'] = env('DB_HOST', '127.0.0.1');
        $env['DB_PORT'] = (string) env('DB_PORT', '3306');
        $env['DB_DATABASE'] = env('DB_DATABASE', 'koperasi_test');
        $env['DB_USERNAME'] = env('DB_USERNAME', 'root');
        $env['DB_PASSWORD'] = (string) env('DB_PASSWORD', '');

        $parts = parse_url(self::$baseUrl);
        $host = $parts['host'] ?? '127.0.0.1';
        $port = (string) ($parts['port'] ?? 18020);

        self::$server = new Process([PHP_BINARY, 'artisan', 'serve', "--host={$host}", "--port={$port}"], dirname(__DIR__, 2), $env);
        self::$server->start();

        $deadline = microtime(true) + 30;
        while (microtime(true) < $deadline) {
            if (self::$server->isTerminated()) {
                throw new \RuntimeException('Failed to start test server: '.self::$server->getErrorOutput().self::$server->getOutput());
            }
            $ch = curl_init(self::$baseUrl.'/up');
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 2]);
            curl_exec($ch);
            $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($status >= 200 && $status < 500) {
                return;
            }
            usleep(200000);
        }

        throw new \RuntimeException('Test server did not become ready.');
    }

    public function test_real_http_login_and_authenticated_read_smoke(): void
    {
        $admin = User::factory()->admin()->create(['email' => 'smoke-admin@koperasi.test']);
        $category = Category::factory()->create();
        Product::factory()->create(['category_id' => $category->id, 'is_active' => true]);

        $login = $this->httpRequest('POST', '/api/auth/login', [
            'email' => $admin->email,
            'password' => 'password',
        ]);

        $this->assertSame(200, $login['status'], json_encode($login['body']));
        $this->assertTrue($login['body']['success']);
        $token = $login['body']['data']['token'];
        $this->assertNotEmpty($token);

        $me = $this->httpRequest('GET', '/api/auth/me', null, $token);
        $this->assertSame(200, $me['status']);
        $this->assertSame('admin', $me['body']['data']['role']);

        $products = $this->httpRequest('GET', '/api/products', null, $token);
        $this->assertSame(200, $products['status']);
        $this->assertTrue($products['body']['success']);
        $this->assertCount(1, $products['body']['data']);

        $report = $this->httpRequest('GET', '/api/reports/sales', null, $token);
        $this->assertSame(200, $report['status']);
        $this->assertSame(0, $report['body']['data']['summary']['transaction_count']);
    }

    public function test_real_http_crud_checkout_reports_and_logout_flow(): void
    {
        $admin = User::factory()->admin()->create(['email' => 'flow-admin@koperasi.test']);
        $kasir = User::factory()->kasir()->create(['email' => 'flow-kasir@koperasi.test']);
        $today = now()->toDateString();

        $adminLogin = $this->httpRequest('POST', '/api/auth/login', [
            'email' => $admin->email,
            'password' => 'password',
        ]);
        $this->assertSame(200, $adminLogin['status'], json_encode($adminLogin['body']));
        $adminToken = $adminLogin['body']['data']['token'];

        $categoryResponse = $this->httpRequest('POST', '/api/categories', [
            'name' => 'HTTP Kategori',
        ], $adminToken);
        $this->assertSame(201, $categoryResponse['status'], json_encode($categoryResponse['body']));
        $categoryId = $categoryResponse['body']['data']['id'];

        $productResponse = $this->httpRequest('POST', '/api/products', [
            'category_id' => $categoryId,
            'sku' => 'HTTP-001',
            'name' => 'HTTP Barang',
            'price' => 1250.50,
            'stock' => 4,
        ], $adminToken);
        $this->assertSame(201, $productResponse['status'], json_encode($productResponse['body']));
        $productId = $productResponse['body']['data']['id'];
        $this->assertSame('1250.50', $productResponse['body']['data']['price']);
        $this->assertSame(4, $productResponse['body']['data']['stock']);

        $patched = $this->httpRequest('PATCH', '/api/products/'.$productId, [
            'name' => 'HTTP Barang Update',
            'price' => 1250.50,
        ], $adminToken);
        $this->assertSame(200, $patched['status'], json_encode($patched['body']));
        $this->assertSame('HTTP Barang Update', $patched['body']['data']['name']);
        $this->assertSame(4, $patched['body']['data']['stock']);

        $adjustment = $this->httpRequest('POST', '/api/products/'.$productId.'/stock-adjustment', [
            'quantity_change' => 1,
            'note' => 'Stok masuk HTTP',
        ], $adminToken);
        $this->assertSame(201, $adjustment['status'], json_encode($adjustment['body']));
        $this->assertSame(5, $adjustment['body']['data']['stock_after']);

        $movements = $this->httpRequest('GET', '/api/products/'.$productId.'/stock-movements', null, $adminToken);
        $this->assertSame(200, $movements['status'], json_encode($movements['body']));
        $this->assertCount(1, $movements['body']['data']);

        $categories = $this->httpRequest('GET', '/api/categories', null, $adminToken);
        $this->assertSame(200, $categories['status']);
        $this->assertCount(1, $categories['body']['data']);

        $products = $this->httpRequest('GET', '/api/products?search=HTTP', null, $adminToken);
        $this->assertSame(200, $products['status']);
        $this->assertCount(1, $products['body']['data']);

        $kasirLogin = $this->httpRequest('POST', '/api/auth/login', [
            'email' => $kasir->email,
            'password' => 'password',
        ]);
        $this->assertSame(200, $kasirLogin['status'], json_encode($kasirLogin['body']));
        $kasirToken = $kasirLogin['body']['data']['token'];

        $saleResponse = $this->httpRequest('POST', '/api/sales', [
            'items' => [['product_id' => $productId, 'quantity' => 2]],
            'paid_amount' => 5000,
            'idempotency_key' => 'http-flow-001',
        ], $kasirToken);
        $this->assertSame(201, $saleResponse['status'], json_encode($saleResponse['body']));
        $saleId = $saleResponse['body']['data']['id'];
        $this->assertSame('2501.00', $saleResponse['body']['data']['total_amount']);
        $this->assertSame('2499.00', $saleResponse['body']['data']['change_amount']);

        $saleDetail = $this->httpRequest('GET', '/api/sales/'.$saleId, null, $kasirToken);
        $this->assertSame(200, $saleDetail['status']);
        $this->assertSame('2501.00', $saleDetail['body']['data']['total_amount']);
        $this->assertCount(1, $saleDetail['body']['data']['items']);

        $history = $this->httpRequest('GET', '/api/sales', null, $kasirToken);
        $this->assertSame(200, $history['status']);
        $this->assertCount(1, $history['body']['data']);

        $forbiddenReport = $this->httpRequest('GET', '/api/reports/sales', null, $kasirToken);
        $this->assertSame(403, $forbiddenReport['status']);
        $this->assertFalse($forbiddenReport['body']['success']);

        $report = $this->httpRequest('GET', '/api/reports/sales?from='.$today.'&to='.$today, null, $adminToken);
        $this->assertSame(200, $report['status'], json_encode($report['body']));
        $this->assertSame(1, $report['body']['data']['summary']['transaction_count']);
        $this->assertSame('2501.00', $report['body']['data']['summary']['total_amount']);

        $topProducts = $this->httpRequest('GET', '/api/reports/top-products?from='.$today.'&to='.$today.'&limit=5', null, $adminToken);
        $this->assertSame(200, $topProducts['status']);
        $this->assertSame(2, (int) $topProducts['body']['data'][0]['total_quantity']);
        $this->assertSame('2501.00', number_format((float) $topProducts['body']['data'][0]['total_revenue'], 2, '.', ''));

        $stockReport = $this->httpRequest('GET', '/api/reports/stock-movements?from='.$today.'&to='.$today, null, $adminToken);
        $this->assertSame(200, $stockReport['status']);
        $this->assertCount(2, $stockReport['body']['data']);

        $deleted = $this->httpRequest('DELETE', '/api/products/'.$productId, null, $adminToken);
        $this->assertSame(200, $deleted['status'], json_encode($deleted['body']));
        $this->assertFalse($deleted['body']['data']['deleted']);

        $logout = $this->httpRequest('POST', '/api/auth/logout', null, $kasirToken);
        $this->assertSame(200, $logout['status']);

        $afterLogout = $this->httpRequest('GET', '/api/auth/me', null, $kasirToken);
        $this->assertSame(401, $afterLogout['status']);
    }

    public function test_two_kasir_buy_last_stock_concurrently_only_one_commits(): void
    {
        $category = Category::factory()->create();
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'sku' => 'LAST-1',
            'name' => 'Barang Terakhir',
            'price' => 10000,
            'stock' => 1,
            'is_active' => true,
        ]);
        $kasirA = User::factory()->kasir()->create();
        $kasirB = User::factory()->kasir()->create();
        $tokenA = $kasirA->createToken('test')->plainTextToken;
        $tokenB = $kasirB->createToken('test')->plainTextToken;

        $payload = json_encode([
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'paid_amount' => 10000,
        ], JSON_THROW_ON_ERROR);

        $script = $this->workerScript();
        $baseUrl = self::$baseUrl;
        $startAt = microtime(true) + 1.5;

        $p1 = new Process([PHP_BINARY, $script, $baseUrl, $tokenA, $payload, 'key-a', (string) $startAt], base_path(), self::buildProcessEnv());
        $p2 = new Process([PHP_BINARY, $script, $baseUrl, $tokenB, $payload, 'key-b', (string) $startAt], base_path(), self::buildProcessEnv());

        $p1->start();
        $p2->start();
        $p1->wait();
        $p2->wait();

        $this->assertSame(0, $p1->getExitCode(), 'Worker A failed: '.$p1->getErrorOutput().$p1->getOutput());
        $this->assertSame(0, $p2->getExitCode(), 'Worker B failed: '.$p2->getErrorOutput().$p2->getOutput());

        $r1 = json_decode(trim($p1->getOutput()), true, 512, JSON_THROW_ON_ERROR);
        $r2 = json_decode(trim($p2->getOutput()), true, 512, JSON_THROW_ON_ERROR);

        $statuses = [$r1['status'], $r2['status']];
        sort($statuses);

        $this->assertSame([201, 409], $statuses, 'Expected one success and one conflict. Got: '.json_encode([$r1, $r2]));
        $this->assertSame(0, (int) Product::query()->find($product->id)->stock);
        $this->assertSame(1, DB::table('sales')->count());
        $this->assertSame(1, DB::table('sale_items')->count());
        $this->assertSame(1, DB::table('stock_movements')->count());
    }

    public function test_duplicate_idempotency_key_does_not_create_double_transaction(): void
    {
        $category = Category::factory()->create();
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'sku' => 'IDEMP-1',
            'name' => 'Barang Idempoten',
            'price' => 5000,
            'stock' => 10,
            'is_active' => true,
        ]);
        $kasir = User::factory()->kasir()->create();
        $token = $kasir->createToken('test')->plainTextToken;

        $payload = json_encode([
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'paid_amount' => 5000,
            'idempotency_key' => 'same-key-123',
        ], JSON_THROW_ON_ERROR);

        $script = $this->workerScript();
        $baseUrl = self::$baseUrl;
        $startAt = microtime(true) + 1.5;

        $p1 = new Process([PHP_BINARY, $script, $baseUrl, $token, $payload, 'same-key-123', (string) $startAt], base_path(), self::buildProcessEnv());
        $p2 = new Process([PHP_BINARY, $script, $baseUrl, $token, $payload, 'same-key-123', (string) $startAt], base_path(), self::buildProcessEnv());

        $p1->start();
        $p2->start();
        $p1->wait();
        $p2->wait();

        $this->assertSame(0, $p1->getExitCode(), $p1->getErrorOutput().$p1->getOutput());
        $this->assertSame(0, $p2->getExitCode(), $p2->getErrorOutput().$p2->getOutput());

        $r1 = json_decode(trim($p1->getOutput()), true, 512, JSON_THROW_ON_ERROR);
        $r2 = json_decode(trim($p2->getOutput()), true, 512, JSON_THROW_ON_ERROR);

        $this->assertContains($r1['status'], [200, 201]);
        $this->assertContains($r2['status'], [200, 201]);
        $this->assertSame(1, DB::table('sales')->count(), 'Duplicate checkout created extra sale: '.json_encode([$r1, $r2]));
        $this->assertSame(1, DB::table('sale_items')->count());
        $this->assertSame(1, DB::table('stock_movements')->count());
        $this->assertSame(9, (int) Product::query()->find($product->id)->stock);
    }

    /**
     * @param  array<string, mixed>|null  $payload
     * @return array{status: int, body: array<string, mixed>}
     */
    private function httpRequest(string $method, string $path, ?array $payload = null, ?string $token = null): array
    {
        $ch = curl_init(self::$baseUrl.$path);
        $headers = ['Accept: application/json'];

        if ($payload !== null) {
            $headers[] = 'Content-Type: application/json';
        }

        if ($token !== null) {
            $headers[] = 'Authorization: Bearer '.$token;
        }

        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => 30,
        ]);

        if ($payload !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload, JSON_THROW_ON_ERROR));
        }

        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($body === false) {
            $this->fail('HTTP request failed: '.$error);
        }

        return [
            'status' => $status,
            'body' => json_decode((string) $body, true, 512, JSON_THROW_ON_ERROR),
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function buildProcessEnv(): array
    {
        $env = [];
        foreach ($_SERVER as $k => $v) {
            if (is_string($v)) {
                $env[$k] = $v;
            }
        }
        foreach ($_ENV as $k => $v) {
            if (is_string($v)) {
                $env[$k] = $v;
            }
        }

        $env['APP_ENV'] = 'testing';
        $env['DB_DATABASE'] = env('DB_DATABASE', 'koperasi_test');

        return $env;
    }

    private function workerScript(): string
    {
        $script = storage_path('app/sale_concurrency_worker.php');
        if (! is_dir(dirname($script))) {
            mkdir(dirname($script), 0777, true);
        }

        $code = <<<'PHP'
<?php
$baseUrl = $argv[1];
$token = $argv[2];
$payload = $argv[3];
$key = $argv[4] ?? '';
$startAt = isset($argv[5]) ? (float) $argv[5] : null;
if ($startAt !== null) {
    $delay = $startAt - microtime(true);
    if ($delay > 0) {
        usleep((int) ($delay * 1000000));
    }
}
$ch = curl_init($baseUrl.'/api/sales');
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => [
        'Accept: application/json',
        'Content-Type: application/json',
        'Authorization: Bearer '.$token,
        'X-Idempotency-Key: '.$key,
    ],
    CURLOPT_POSTFIELDS => $payload,
    CURLOPT_TIMEOUT => 30,
]);
$body = curl_exec($ch);
$status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$err = curl_error($ch);
curl_close($ch);
if ($body === false) {
    fwrite(STDERR, $err);
    exit(1);
}
echo json_encode(['status' => $status, 'body' => json_decode($body, true)]);
PHP;
        file_put_contents($script, $code);

        return $script;
    }
}
