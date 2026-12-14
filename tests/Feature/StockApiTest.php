<?php

namespace Tests\Feature;

use App\Enums\StockMovementType;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class StockApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_adjust_stock_and_movement_is_recorded(): void
    {
        $admin = User::factory()->admin()->create();
        $product = Product::factory()->create(['stock' => 10]);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/products/'.$product->id.'/stock-adjustment', [
                'quantity_change' => 5,
                'note' => 'Stok masuk dari gudang',
            ])
            ->assertCreated()
            ->assertJsonPath('data.type', StockMovementType::Adjustment->value)
            ->assertJsonPath('data.stock_after', 15);

        $this->assertSame(15, $product->fresh()->stock);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'sale_id' => null,
            'quantity_change' => 5,
            'stock_after' => 15,
            'note' => 'Stok masuk dari gudang',
        ]);
    }

    public function test_adjustment_resulting_in_negative_stock_is_rejected_without_write(): void
    {
        $admin = User::factory()->admin()->create();
        $product = Product::factory()->create(['stock' => 2]);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/products/'.$product->id.'/stock-adjustment', [
                'quantity_change' => -5,
                'note' => 'Koreksi salah',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('success', false);

        $this->assertSame(2, $product->fresh()->stock);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_kasir_cannot_adjust_stock(): void
    {
        $kasir = User::factory()->kasir()->create();
        $product = Product::factory()->create();

        $this->actingAs($kasir, 'sanctum')
            ->postJson('/api/products/'.$product->id.'/stock-adjustment', [
                'quantity_change' => 1,
                'note' => 'Tidak boleh',
            ])
            ->assertForbidden();
    }

    public function test_stock_history_returns_movements_for_one_product(): void
    {
        $admin = User::factory()->admin()->create();
        $kasir = User::factory()->kasir()->create();
        $product = Product::factory()->create(['stock' => 0]);
        $otherProduct = Product::factory()->create();

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/products/'.$product->id.'/stock-adjustment', [
                'quantity_change' => 3,
                'note' => 'Stok masuk awal',
            ])
            ->assertCreated();

        $this->actingAs($kasir, 'sanctum')
            ->getJson('/api/products/'.$otherProduct->id.'/stock-movements')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->actingAs($kasir, 'sanctum')
            ->getJson('/api/products/'.$product->id.'/stock-movements')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.stock_after', 3);
    }
}
