<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

final class SaleApiTest extends TestCase
{
    use RefreshDatabase;

    private User $kasir;

    private Collection $products;

    protected function setUp(): void
    {
        parent::setUp();

        $this->kasir = User::factory()->kasir()->create();
        $category = Category::factory()->create();

        $this->products = collect([
            Product::factory()->create(['category_id' => $category->id, 'sku' => 'ITEM-1', 'name' => 'Barang 1', 'price' => 5000, 'stock' => 10]),
            Product::factory()->create(['category_id' => $category->id, 'sku' => 'ITEM-2', 'name' => 'Barang 2', 'price' => 2000, 'stock' => 5]),
            Product::factory()->create(['category_id' => $category->id, 'sku' => 'ITEM-3', 'name' => 'Barang 3', 'price' => 3000, 'stock' => 7]),
            Product::factory()->create(['category_id' => $category->id, 'sku' => 'ITEM-4', 'name' => 'Barang 4', 'price' => 4000, 'stock' => 0]),
            Product::factory()->create(['category_id' => $category->id, 'sku' => 'ITEM-5', 'name' => 'Barang 5', 'price' => 6000, 'stock' => 4]),
        ]);
    }

    public function test_five_item_scenario_with_item_four_out_of_stock_rolls_back_everything(): void
    {
        $response = $this->actingAs($this->kasir, 'sanctum')->postJson('/api/sales', [
            'items' => [
                ['product_id' => $this->products[0]->id, 'quantity' => 2],
                ['product_id' => $this->products[1]->id, 'quantity' => 1],
                ['product_id' => $this->products[2]->id, 'quantity' => 3],
                ['product_id' => $this->products[3]->id, 'quantity' => 1],
                ['product_id' => $this->products[4]->id, 'quantity' => 2],
            ],
            'paid_amount' => 40000,
        ]);

        $response->assertConflict()->assertJsonPath('success', false);
        $this->assertStringContainsString('Barang 4', $response->json('message'));

        $this->assertSame(10, $this->products[0]->fresh()->stock);
        $this->assertSame(5, $this->products[1]->fresh()->stock);
        $this->assertSame(7, $this->products[2]->fresh()->stock);
        $this->assertSame(0, $this->products[3]->fresh()->stock);
        $this->assertSame(4, $this->products[4]->fresh()->stock);

        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('sale_items', 0);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_successful_five_item_sale_calculates_totals_snapshots_and_movements(): void
    {
        $this->products[3]->update(['stock' => 1]);

        $response = $this->actingAs($this->kasir, 'sanctum')->postJson('/api/sales', [
            'items' => [
                ['product_id' => $this->products[0]->id, 'quantity' => 2],
                ['product_id' => $this->products[1]->id, 'quantity' => 1],
                ['product_id' => $this->products[2]->id, 'quantity' => 3],
                ['product_id' => $this->products[3]->id, 'quantity' => 1],
                ['product_id' => $this->products[4]->id, 'quantity' => 2],
            ],
            'paid_amount' => 40000,
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.total_amount', '37000.00')
            ->assertJsonPath('data.paid_amount', '40000.00')
            ->assertJsonPath('data.change_amount', '3000.00');

        $this->assertDatabaseCount('sales', 1);
        $this->assertDatabaseCount('sale_items', 5);
        $this->assertDatabaseCount('stock_movements', 5);

        $this->assertSame(8, $this->products[0]->fresh()->stock);
        $this->assertSame(4, $this->products[1]->fresh()->stock);
        $this->assertSame(4, $this->products[2]->fresh()->stock);
        $this->assertSame(0, $this->products[3]->fresh()->stock);
        $this->assertSame(2, $this->products[4]->fresh()->stock);

        $saleId = $response->json('data.id');
        $this->products[0]->update(['name' => 'Barang 1 Baru', 'price' => 99999]);

        $this->actingAs($this->kasir, 'sanctum')
            ->getJson('/api/sales/'.$saleId)
            ->assertOk()
            ->assertJsonPath('data.items.0.product_name_snapshot', 'Barang 1')
            ->assertJsonPath('data.items.0.unit_price_snapshot', '5000.00');
    }

    public function test_price_from_frontend_is_ignored(): void
    {
        $response = $this->actingAs($this->kasir, 'sanctum')->postJson('/api/sales', [
            'items' => [
                [
                    'product_id' => $this->products[0]->id,
                    'quantity' => 1,
                    'unit_price_snapshot' => 1,
                    'price' => 1,
                ],
            ],
            'paid_amount' => 10000,
            'total_amount' => 1,
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.total_amount', '5000.00')
            ->assertJsonPath('data.items.0.unit_price_snapshot', '5000.00');
    }

    public function test_duplicate_product_quantities_are_aggregated(): void
    {
        $response = $this->actingAs($this->kasir, 'sanctum')->postJson('/api/sales', [
            'items' => [
                ['product_id' => $this->products[0]->id, 'quantity' => 2],
                ['product_id' => $this->products[0]->id, 'quantity' => 3],
            ],
            'paid_amount' => 25000,
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.total_amount', '25000.00');

        $this->assertDatabaseCount('sale_items', 1);
        $this->assertDatabaseHas('sale_items', [
            'product_id' => $this->products[0]->id,
            'quantity' => 5,
            'subtotal' => 25000,
        ]);
        $this->assertSame(5, $this->products[0]->fresh()->stock);
    }

    public function test_insufficient_payment_is_rejected_without_any_write(): void
    {
        $this->actingAs($this->kasir, 'sanctum')->postJson('/api/sales', [
            'items' => [
                ['product_id' => $this->products[0]->id, 'quantity' => 1],
            ],
            'paid_amount' => 100,
        ])->assertUnprocessable()->assertJsonPath('success', false);

        $this->assertDatabaseCount('sales', 0);
        $this->assertSame(10, $this->products[0]->fresh()->stock);
    }

    public function test_inactive_product_cannot_be_sold(): void
    {
        $this->products[0]->update(['is_active' => false]);

        $this->actingAs($this->kasir, 'sanctum')->postJson('/api/sales', [
            'items' => [
                ['product_id' => $this->products[0]->id, 'quantity' => 1],
            ],
            'paid_amount' => 5000,
        ])->assertConflict()->assertJsonPath('success', false);

        $this->assertDatabaseCount('sales', 0);
        $this->assertSame(10, $this->products[0]->fresh()->stock);
    }

    public function test_kasir_can_view_sale_history_and_detail(): void
    {
        $response = $this->actingAs($this->kasir, 'sanctum')->postJson('/api/sales', [
            'items' => [
                ['product_id' => $this->products[0]->id, 'quantity' => 1],
            ],
            'paid_amount' => 5000,
        ])->assertCreated();

        $invoiceNo = $response->json('data.invoice_no');

        $this->actingAs($this->kasir, 'sanctum')
            ->getJson('/api/sales')
            ->assertOk()
            ->assertJsonPath('data.0.invoice_no', $invoiceNo);

        $this->actingAs($this->kasir, 'sanctum')
            ->getJson('/api/sales/'.$response->json('data.id'))
            ->assertOk()
            ->assertJsonPath('data.invoice_no', $invoiceNo)
            ->assertJsonCount(1, 'data.items');
    }

    public function test_empty_cart_is_rejected(): void
    {
        $this->actingAs($this->kasir, 'sanctum')
            ->postJson('/api/sales', ['items' => [], 'paid_amount' => 0])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items');
    }

    public function test_idempotency_key_returns_same_sale_without_double_deduction(): void
    {
        $this->products[3]->update(['stock' => 2]);

        $payload = [
            'items' => [
                ['product_id' => $this->products[0]->id, 'quantity' => 1],
            ],
            'paid_amount' => 5000,
            'idempotency_key' => 'checkout-123',
        ];

        $first = $this->actingAs($this->kasir, 'sanctum')
            ->withHeader('X-Idempotency-Key', 'checkout-123')
            ->postJson('/api/sales', $payload)
            ->assertCreated();

        $second = $this->actingAs($this->kasir, 'sanctum')
            ->withHeader('X-Idempotency-Key', 'checkout-123')
            ->postJson('/api/sales', $payload)
            ->assertOk();

        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertDatabaseCount('sales', 1);
        $this->assertDatabaseCount('sale_items', 1);
        $this->assertDatabaseCount('stock_movements', 1);
        $this->assertSame(9, $this->products[0]->fresh()->stock);
    }

    public function test_quantity_exceeding_stock_is_rejected_and_no_data_written(): void
    {
        $this->products[0]->update(['stock' => 1]);

        $response = $this->actingAs($this->kasir, 'sanctum')->postJson('/api/sales', [
            'items' => [
                ['product_id' => $this->products[0]->id, 'quantity' => 2],
            ],
            'paid_amount' => 20000,
        ]);

        $response->assertStatus(409)->assertJsonPath('success', false);
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('sale_items', 0);
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertSame(1, $this->products[0]->fresh()->stock);
    }
}
