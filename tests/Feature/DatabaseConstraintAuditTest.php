<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class DatabaseConstraintAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_rejects_negative_product_price_and_stock(): void
    {
        $category = Category::factory()->create();

        $this->assertDatabaseRejects(function () use ($category): void {
            DB::table('products')->insert([
                'category_id' => $category->id,
                'sku' => 'DB-NEG-PRICE',
                'name' => 'Harga Negatif',
                'price' => -1,
                'stock' => 1,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $this->assertDatabaseRejects(function () use ($category): void {
            DB::table('products')->insert([
                'category_id' => $category->id,
                'sku' => 'DB-NEG-STOCK',
                'name' => 'Stok Negatif',
                'price' => 1,
                'stock' => -1,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $this->assertDatabaseCount('products', 0);
    }

    public function test_database_rejects_product_with_unknown_category(): void
    {
        $this->assertDatabaseRejects(function (): void {
            DB::table('products')->insert([
                'category_id' => 999999,
                'sku' => 'DB-BAD-CATEGORY',
                'name' => 'Kategori Hilang',
                'price' => 1000,
                'stock' => 1,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $this->assertDatabaseCount('products', 0);
    }

    public function test_database_rejects_duplicate_product_sku_and_category_name(): void
    {
        $category = Category::factory()->create(['name' => 'Unik']);
        Product::factory()->create(['category_id' => $category->id, 'sku' => 'DB-UNIQUE']);

        $this->assertDatabaseRejects(function () use ($category): void {
            DB::table('products')->insert([
                'category_id' => $category->id,
                'sku' => 'DB-UNIQUE',
                'name' => 'Duplikat SKU',
                'price' => 1000,
                'stock' => 1,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $this->assertDatabaseRejects(function (): void {
            DB::table('categories')->insert([
                'name' => 'Unik',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $this->assertDatabaseCount('products', 1);
        $this->assertDatabaseCount('categories', 1);
    }

    public function test_database_rejects_inconsistent_sale_amounts(): void
    {
        $kasir = User::factory()->kasir()->create();

        $this->assertDatabaseRejects(function () use ($kasir): void {
            DB::table('sales')->insert([
                'invoice_no' => 'INV-DB-001',
                'kasir_id' => $kasir->id,
                'total_amount' => 100,
                'paid_amount' => 50,
                'change_amount' => 50,
                'sold_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $this->assertDatabaseRejects(function () use ($kasir): void {
            DB::table('sales')->insert([
                'invoice_no' => 'INV-DB-002',
                'kasir_id' => $kasir->id,
                'total_amount' => 100,
                'paid_amount' => 100,
                'change_amount' => -1,
                'sold_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $this->assertDatabaseCount('sales', 0);
    }

    public function test_database_rejects_sale_item_subtotal_that_does_not_match_price_times_quantity(): void
    {
        $kasir = User::factory()->kasir()->create();
        $product = Product::factory()->create();
        $sale = Sale::factory()->create([
            'kasir_id' => $kasir->id,
            'total_amount' => 100,
            'paid_amount' => 100,
            'change_amount' => 0,
        ]);

        $this->assertDatabaseRejects(function () use ($sale, $product): void {
            DB::table('sale_items')->insert([
                'sale_id' => $sale->id,
                'product_id' => $product->id,
                'product_name_snapshot' => $product->name,
                'unit_price_snapshot' => 10,
                'quantity' => 2,
                'subtotal' => 999,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $this->assertDatabaseCount('sale_items', 0);
    }

    public function test_database_rejects_adjustment_movement_without_note(): void
    {
        $product = Product::factory()->create();

        $this->assertDatabaseRejects(function () use ($product): void {
            DB::table('stock_movements')->insert([
                'product_id' => $product->id,
                'sale_id' => null,
                'type' => 'adjustment',
                'quantity_change' => 1,
                'stock_after' => 1,
                'note' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $this->assertDatabaseCount('stock_movements', 0);
    }

    private function assertDatabaseRejects(callable $operation): void
    {
        try {
            $operation();
        } catch (QueryException) {
            return;
        }

        $this->fail('Database constraint did not reject the invalid write.');
    }
}
