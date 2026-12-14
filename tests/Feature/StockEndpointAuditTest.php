<?php

namespace Tests\Feature;

use App\Enums\StockMovementType;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class StockEndpointAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_adjustment_rejects_zero_quantity_with_a_clear_message(): void
    {
        $admin = User::factory()->admin()->create();
        $product = Product::factory()->create(['stock' => 5]);

        $response = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/products/'.$product->id.'/stock-adjustment', [
                'quantity_change' => 0,
                'note' => 'Tidak ada perubahan',
            ]);

        $response->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors('quantity_change')
            ->assertJsonPath('errors.quantity_change.0', 'Jumlah koreksi tidak boleh nol.');

        $this->assertSame(5, $product->fresh()->stock);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_adjustment_requires_a_non_empty_note(): void
    {
        $admin = User::factory()->admin()->create();
        $product = Product::factory()->create(['stock' => 5]);

        $response = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/products/'.$product->id.'/stock-adjustment', [
                'quantity_change' => 2,
                'note' => '   ',
            ]);

        $response->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors('note')
            ->assertJsonPath('errors.note.0', 'Alasan koreksi wajib diisi.');

        $this->assertSame(5, $product->fresh()->stock);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_negative_adjustment_exactly_to_zero_is_allowed_and_recorded(): void
    {
        $admin = User::factory()->admin()->create();
        $product = Product::factory()->create(['stock' => 3]);

        $response = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/products/'.$product->id.'/stock-adjustment', [
                'quantity_change' => -3,
                'note' => 'Barang rusak',
            ]);

        $response->assertCreated()
            ->assertJsonPath('data.type', StockMovementType::Adjustment->value)
            ->assertJsonPath('data.quantity_change', -3)
            ->assertJsonPath('data.stock_after', 0)
            ->assertJsonPath('data.product.id', $product->id)
            ->assertJsonPath('data.note', 'Barang rusak');

        $this->assertSame(0, $product->fresh()->stock);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'sale_id' => null,
            'quantity_change' => -3,
            'stock_after' => 0,
            'note' => 'Barang rusak',
        ]);
    }

    public function test_adjustment_beyond_available_stock_is_atomic_and_logged_as_failure(): void
    {
        $admin = User::factory()->admin()->create();
        $product = Product::factory()->create(['stock' => 2]);

        $response = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/products/'.$product->id.'/stock-adjustment', [
                'quantity_change' => -1000000,
                'note' => 'Koreksi terlalu besar',
            ]);

        $response->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Koreksi stok ditolak karena menghasilkan stok negatif.');

        $this->assertSame(2, $product->fresh()->stock);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_stock_history_for_missing_product_returns_404(): void
    {
        $kasir = User::factory()->kasir()->create();

        $this->actingAs($kasir, 'sanctum')
            ->getJson('/api/products/999999/stock-movements')
            ->assertNotFound()
            ->assertJsonPath('success', false);
    }

    public function test_sale_movement_history_includes_the_invoice_reference(): void
    {
        $kasir = User::factory()->kasir()->create();
        $product = Product::factory()->create(['stock' => 8]);
        $sale = Sale::factory()->create([
            'kasir_id' => $kasir->id,
            'total_amount' => 2000,
            'paid_amount' => 2000,
            'change_amount' => 0,
        ]);
        StockMovement::factory()->create([
            'product_id' => $product->id,
            'sale_id' => $sale->id,
            'type' => StockMovementType::Sale,
            'quantity_change' => -2,
            'stock_after' => 6,
        ]);

        $this->actingAs($kasir, 'sanctum')
            ->getJson('/api/products/'.$product->id.'/stock-movements')
            ->assertOk()
            ->assertJsonPath('data.0.sale_invoice_no', $sale->invoice_no)
            ->assertJsonPath('data.0.product.id', $product->id);
    }

    public function test_stock_movement_report_shape_contains_stock_after_and_timestamps(): void
    {
        $admin = User::factory()->admin()->create();
        $product = Product::factory()->create(['stock' => 4]);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/products/'.$product->id.'/stock-adjustment', [
                'quantity_change' => 1,
                'note' => 'Stok masuk',
            ])->assertCreated();

        $response = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/products/'.$product->id.'/stock-movements')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $response->assertJsonPath('data.0.product.id', $product->id)
            ->assertJsonPath('data.0.type', StockMovementType::Adjustment->value)
            ->assertJsonPath('data.0.stock_after', 5)
            ->assertJsonStructure([
                'data' => [
                    '*' => ['id', 'product', 'sale_id', 'sale_invoice_no', 'type', 'quantity_change', 'stock_after', 'note', 'created_at'],
                ],
            ]);
    }
}
