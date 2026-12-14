<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ReportApiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $kasir;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->kasir = User::factory()->kasir()->create();
        $this->product = Product::factory()->create(['name' => 'Barang A', 'price' => 50, 'stock' => 20]);
    }

    public function test_admin_can_view_period_sales_report(): void
    {
        $today = now()->toDateString();

        $currentSale = Sale::factory()->create([
            'kasir_id' => $this->kasir->id,
            'total_amount' => 100,
            'paid_amount' => 150,
            'change_amount' => 50,
            'sold_at' => now(),
        ]);
        SaleItem::factory()->create([
            'sale_id' => $currentSale->id,
            'product_id' => $this->product->id,
            'product_name_snapshot' => 'Barang A',
            'unit_price_snapshot' => 50,
            'quantity' => 2,
            'subtotal' => 100,
        ]);

        Sale::factory()->create([
            'kasir_id' => $this->kasir->id,
            'total_amount' => 500,
            'paid_amount' => 500,
            'change_amount' => 0,
            'sold_at' => now()->subMonth(),
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/reports/sales?from='.$today.'&to='.$today)
            ->assertOk()
            ->assertJsonPath('data.summary.transaction_count', 1)
            ->assertJsonPath('data.summary.total_amount', '100.00')
            ->assertJsonCount(1, 'data.sales');
    }

    public function test_admin_can_view_daily_sales_report(): void
    {
        $today = now()->toDateString();

        Sale::factory()->create([
            'kasir_id' => $this->kasir->id,
            'total_amount' => 75,
            'paid_amount' => 100,
            'change_amount' => 25,
            'sold_at' => now(),
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/reports/sales/daily?date='.$today)
            ->assertOk()
            ->assertJsonPath('data.date', $today)
            ->assertJsonPath('data.summary.transaction_count', 1)
            ->assertJsonPath('data.summary.total_amount', '75.00');
    }

    public function test_admin_can_view_top_products_report(): void
    {
        $firstSale = Sale::factory()->create(['kasir_id' => $this->kasir->id, 'sold_at' => now()]);
        $secondSale = Sale::factory()->create(['kasir_id' => $this->kasir->id, 'sold_at' => now()]);

        SaleItem::factory()->create([
            'sale_id' => $firstSale->id,
            'product_id' => $this->product->id,
            'product_name_snapshot' => 'Barang A',
            'unit_price_snapshot' => 50,
            'quantity' => 2,
            'subtotal' => 100,
        ]);
        SaleItem::factory()->create([
            'sale_id' => $secondSale->id,
            'product_id' => $this->product->id,
            'product_name_snapshot' => 'Barang A',
            'unit_price_snapshot' => 50,
            'quantity' => 3,
            'subtotal' => 150,
        ]);

        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/reports/top-products?limit=5')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->assertSame('Barang A', $response->json('data.0.product_name'));
        $this->assertSame(5, (int) $response->json('data.0.total_quantity'));
        $this->assertSame('250.00', number_format((float) $response->json('data.0.total_revenue'), 2, '.', ''));
    }

    public function test_admin_can_view_stock_movement_report_filtered_by_product(): void
    {
        $otherProduct = Product::factory()->create();

        StockMovement::factory()->create([
            'product_id' => $this->product->id,
            'quantity_change' => 5,
            'stock_after' => 25,
            'created_at' => now(),
        ]);
        StockMovement::factory()->create([
            'product_id' => $otherProduct->id,
            'quantity_change' => 2,
            'stock_after' => 2,
            'created_at' => now()->subMonth(),
        ]);

        $today = now()->toDateString();

        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/reports/stock-movements?from='.$today.'&to='.$today.'&product_id='.$this->product->id)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.quantity_change', 5);
    }

    public function test_kasir_cannot_access_all_report_endpoints(): void
    {
        $today = now()->toDateString();
        $endpoints = [
            '/api/reports/sales',
            '/api/reports/sales/daily?date='.$today,
            '/api/reports/top-products',
            '/api/reports/stock-movements',
        ];

        foreach ($endpoints as $endpoint) {
            $this->actingAs($this->kasir, 'sanctum')
                ->getJson($endpoint)
                ->assertForbidden()
                ->assertJsonPath('success', false);
        }
    }
}
