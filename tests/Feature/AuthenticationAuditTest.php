<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class AuthenticationAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_protected_api_routes_return_401_without_a_token(): void
    {
        $requests = [
            ['GET', '/api/auth/me'],
            ['POST', '/api/auth/logout'],
            ['GET', '/api/categories'],
            ['GET', '/api/categories/1'],
            ['POST', '/api/categories'],
            ['PUT', '/api/categories/1'],
            ['PATCH', '/api/categories/1'],
            ['DELETE', '/api/categories/1'],
            ['GET', '/api/products'],
            ['GET', '/api/products/1'],
            ['GET', '/api/products/1/stock-movements'],
            ['POST', '/api/products'],
            ['PUT', '/api/products/1'],
            ['PATCH', '/api/products/1'],
            ['DELETE', '/api/products/1'],
            ['POST', '/api/products/1/stock-adjustment'],
            ['PATCH', '/api/products/1/toggle-active'],
            ['GET', '/api/sales'],
            ['GET', '/api/sales/1'],
            ['POST', '/api/sales'],
            ['GET', '/api/reports/sales'],
            ['GET', '/api/reports/sales/daily'],
            ['GET', '/api/reports/top-products'],
            ['GET', '/api/reports/stock-movements'],
        ];

        foreach ($requests as [$method, $uri]) {
            $this->json($method, $uri)
                ->assertUnauthorized()
                ->assertJsonPath('success', false);
        }
    }

    public function test_login_returns_422_for_invalid_payload(): void
    {
        $response = $this->postJson('/api/auth/login', [
            'email' => 'not-an-email',
            'password' => '',
        ]);

        $response->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors(['email', 'password'])
            ->assertJsonPath('errors.email.0', 'Format email tidak valid.')
            ->assertJsonPath('errors.password.0', 'Kata sandi wajib diisi.');
    }

    public function test_login_returns_401_for_unknown_user_with_consistent_error_shape(): void
    {
        $response = $this->postJson('/api/auth/login', [
            'email' => 'missing@example.com',
            'password' => 'password',
        ]);

        $response->assertUnauthorized()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Kredensial tidak valid.')
            ->assertJsonStructure(['success', 'message', 'errors']);
    }

    public function test_login_is_rate_limited_after_five_failures(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/auth/login', [
                'email' => 'throttle@example.com',
                'password' => 'wrong-password',
            ])->assertUnauthorized();
        }

        $this->postJson('/api/auth/login', [
            'email' => 'throttle@example.com',
            'password' => 'wrong-password',
        ])->assertStatus(429)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Terlalu banyak permintaan. Silakan coba lagi nanti.');
    }

    public function test_me_returns_the_authenticated_users_role(): void
    {
        $kasir = User::factory()->kasir()->create(['name' => 'Kasir Audit']);

        $this->actingAs($kasir, 'sanctum')
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id', $kasir->id)
            ->assertJsonPath('data.name', 'Kasir Audit')
            ->assertJsonPath('data.role', UserRole::Kasir->value);
    }

    public function test_kasir_is_forbidden_from_every_admin_only_endpoint(): void
    {
        $kasir = User::factory()->kasir()->create();
        $category = Category::factory()->create();
        $product = Product::factory()->create(['category_id' => $category->id]);

        $requests = [
            ['POST', '/api/categories'],
            ['PUT', '/api/categories/'.$category->id],
            ['PATCH', '/api/categories/'.$category->id],
            ['DELETE', '/api/categories/'.$category->id],
            ['POST', '/api/products'],
            ['PUT', '/api/products/'.$product->id],
            ['PATCH', '/api/products/'.$product->id],
            ['DELETE', '/api/products/'.$product->id],
            ['PATCH', '/api/products/'.$product->id.'/toggle-active'],
            ['POST', '/api/products/'.$product->id.'/stock-adjustment'],
            ['GET', '/api/reports/sales'],
            ['GET', '/api/reports/sales/daily'],
            ['GET', '/api/reports/top-products'],
            ['GET', '/api/reports/stock-movements'],
        ];

        foreach ($requests as [$method, $uri]) {
            $this->actingAs($kasir, 'sanctum')
                ->json($method, $uri, [])
                ->assertForbidden()
                ->assertJsonPath('success', false)
                ->assertJsonPath('message', 'Akses ditolak untuk peran ini.');
        }
    }

    public function test_admin_can_create_a_sale_while_kasir_and_admin_can_read_sales(): void
    {
        $admin = User::factory()->admin()->create();
        $kasir = User::factory()->kasir()->create();
        $category = Category::factory()->create();
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'price' => 5000,
            'stock' => 4,
        ]);

        $sale = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/sales', [
                'items' => [['product_id' => $product->id, 'quantity' => 2]],
                'paid_amount' => 10000,
            ])
            ->assertCreated()
            ->assertJsonPath('data.total_amount', '10000.00')
            ->assertJsonPath('data.change_amount', '0.00');

        $this->assertSame(2, $product->fresh()->stock);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/sales')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.0.id', $sale->json('data.id'));

        $this->actingAs($kasir, 'sanctum')
            ->getJson('/api/sales')
            ->assertOk()
            ->assertJsonPath('data.0.id', $sale->json('data.id'));
    }
}
