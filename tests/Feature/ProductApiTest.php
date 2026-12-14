<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ProductApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_product_with_decimal_price(): void
    {
        $admin = User::factory()->admin()->create();
        $category = Category::factory()->create();

        $response = $this->actingAs($admin, 'sanctum')->postJson('/api/products', [
            'category_id' => $category->id,
            'sku' => 'PROD-001',
            'name' => 'Buku Tulis',
            'price' => 12.50,
            'stock' => 10,
        ]);

        $response->assertCreated()->assertJsonPath('data.price', '12.50');
        $this->assertDatabaseHas('products', ['sku' => 'PROD-001', 'price' => 12.50, 'stock' => 10]);
    }

    public function test_duplicate_sku_returns_422(): void
    {
        $admin = User::factory()->admin()->create();
        $product = Product::factory()->create(['sku' => 'SAME-001']);

        $this->actingAs($admin, 'sanctum')->postJson('/api/products', [
            'category_id' => $product->category_id,
            'sku' => 'SAME-001',
            'name' => 'Barang Duplikat',
            'price' => 1000,
            'stock' => 1,
        ])->assertUnprocessable()->assertJsonValidationErrors('sku');
    }

    public function test_negative_price_and_stock_are_rejected(): void
    {
        $admin = User::factory()->admin()->create();
        $category = Category::factory()->create();

        $payload = [
            'category_id' => $category->id,
            'sku' => 'NEG-001',
            'name' => 'Barang Negatif',
            'price' => -1,
            'stock' => -5,
        ];

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/products', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['price', 'stock']);
    }

    public function test_search_by_name_or_sku_and_filter_by_category(): void
    {
        $kasir = User::factory()->kasir()->create();
        $categoryA = Category::factory()->create();
        $categoryB = Category::factory()->create();

        Product::factory()->create([
            'category_id' => $categoryA->id,
            'sku' => 'UNIK-77',
            'name' => 'Kopi Susu',
        ]);
        Product::factory()->create([
            'category_id' => $categoryB->id,
            'sku' => 'LAIN-88',
            'name' => 'Teh Hangat',
        ]);

        $this->actingAs($kasir, 'sanctum')
            ->getJson('/api/products?search=UNIK-77')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.sku', 'UNIK-77');

        $this->actingAs($kasir, 'sanctum')
            ->getJson('/api/products?search=Teh')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.sku', 'LAIN-88');

        $this->actingAs($kasir, 'sanctum')
            ->getJson('/api/products?category_id='.$categoryA->id)
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_stock_status_is_exposed(): void
    {
        $kasir = User::factory()->kasir()->create();

        Product::factory()->create(['sku' => 'HABIS-1', 'stock' => 0]);
        Product::factory()->create(['sku' => 'TIPIS-1', 'stock' => 3]);
        Product::factory()->create(['sku' => 'AMAN-1', 'stock' => 20]);

        $response = $this->actingAs($kasir, 'sanctum')->getJson('/api/products');

        $response->assertOk()
            ->assertJsonPath('data.0.stock_status', 'habis')
            ->assertJsonPath('data.1.stock_status', 'menipis')
            ->assertJsonPath('data.2.stock_status', 'tersedia');
    }

    public function test_kasir_cannot_create_product(): void
    {
        $kasir = User::factory()->kasir()->create();

        $this->actingAs($kasir, 'sanctum')
            ->postJson('/api/products', [])
            ->assertForbidden();
    }

    public function test_product_with_history_is_deactivated_instead_of_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $product = Product::factory()->create();
        StockMovement::factory()->create(['product_id' => $product->id]);

        $this->actingAs($admin, 'sanctum')
            ->deleteJson('/api/products/'.$product->id)
            ->assertOk()
            ->assertJsonPath('data.deleted', false);

        $this->assertDatabaseHas('products', ['id' => $product->id, 'is_active' => false]);
    }

    public function test_product_without_history_can_be_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $product = Product::factory()->create();

        $this->actingAs($admin, 'sanctum')
            ->deleteJson('/api/products/'.$product->id)
            ->assertOk()
            ->assertJsonPath('data.deleted', true);

        $this->assertDatabaseMissing('products', ['id' => $product->id]);
    }
}
