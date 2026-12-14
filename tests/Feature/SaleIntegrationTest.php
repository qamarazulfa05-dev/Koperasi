<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class SaleIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_five_item_atomic_checkout_persists_sale_items_and_movements_together(): void
    {
        $kasir = User::factory()->kasir()->create();
        $category = Category::factory()->create();
        $products = collect([
            Product::factory()->create(['category_id' => $category->id, 'name' => 'Barang A', 'sku' => 'A1', 'price' => 1000, 'stock' => 10]),
            Product::factory()->create(['category_id' => $category->id, 'name' => 'Barang B', 'sku' => 'B1', 'price' => 2000, 'stock' => 10]),
            Product::factory()->create(['category_id' => $category->id, 'name' => 'Barang C', 'sku' => 'C1', 'price' => 3000, 'stock' => 10]),
            Product::factory()->create(['category_id' => $category->id, 'name' => 'Barang D', 'sku' => 'D1', 'price' => 4000, 'stock' => 10]),
            Product::factory()->create(['category_id' => $category->id, 'name' => 'Barang E', 'sku' => 'E1', 'price' => 5000, 'stock' => 10]),
        ]);

        $response = $this->actingAs($kasir, 'sanctum')->postJson('/api/sales', [
            'items' => [
                ['product_id' => $products[0]->id, 'quantity' => 2],
                ['product_id' => $products[1]->id, 'quantity' => 1],
                ['product_id' => $products[2]->id, 'quantity' => 3],
                ['product_id' => $products[3]->id, 'quantity' => 2],
                ['product_id' => $products[4]->id, 'quantity' => 1],
            ],
            'paid_amount' => 30000,
        ]);

        $response->assertCreated();

        $saleId = $response->json('data.id');
        $this->assertDatabaseHas('sales', ['id' => $saleId, 'kasir_id' => $kasir->id, 'total_amount' => 26000.00]);
        $this->assertSame(5, SaleItem::query()->where('sale_id', $saleId)->count());
        $this->assertSame(5, StockMovement::query()->where('sale_id', $saleId)->where('type', 'sale')->count());
        $this->assertSame(8, $products[0]->fresh()->stock);
        $this->assertSame(9, $products[1]->fresh()->stock);
        $this->assertSame(7, $products[2]->fresh()->stock);
        $this->assertSame(8, $products[3]->fresh()->stock);
        $this->assertSame(9, $products[4]->fresh()->stock);

        $sale = Sale::query()->with('items')->findOrFail($saleId);
        $this->assertCount(5, $sale->items);
    }

    public function test_detail_save_failure_rolls_back_entire_sale(): void
    {
        $kasir = User::factory()->kasir()->create();
        $category = Category::factory()->create();
        $products = collect([
            Product::factory()->create(['category_id' => $category->id, 'name' => 'Barang A', 'sku' => 'RA', 'price' => 1000, 'stock' => 5]),
            Product::factory()->create(['category_id' => $category->id, 'name' => 'Barang B', 'sku' => 'RB', 'price' => 2000, 'stock' => 5]),
        ]);

        SaleItem::creating(function (SaleItem $item): void {
            if ($item->product_name_snapshot === 'Barang B') {
                // Force a DB-level failure inside the same transaction.
                $item->quantity = 0;
            }
        });

        try {
            $response = $this->actingAs($kasir, 'sanctum')->postJson('/api/sales', [
                'items' => [
                    ['product_id' => $products[0]->id, 'quantity' => 1],
                    ['product_id' => $products[1]->id, 'quantity' => 1],
                ],
                'paid_amount' => 10000,
            ]);

            $this->assertTrue(in_array($response->status(), [409, 500], true), 'Unexpected status: '.$response->status());
        } finally {
            SaleItem::clearBootedModels();
        }

        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('sale_items', 0);
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertSame(5, $products[0]->fresh()->stock);
        $this->assertSame(5, $products[1]->fresh()->stock);
    }
}
