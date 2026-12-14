<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class AuditCoverageGapTest extends TestCase
{
    use RefreshDatabase;

    public function test_mutating_admin_endpoints_return_404_for_missing_resources(): void
    {
        $admin = User::factory()->admin()->create();

        $requests = [
            ['PUT', '/api/categories/999999'],
            ['PATCH', '/api/categories/999999'],
            ['DELETE', '/api/categories/999999'],
            ['PUT', '/api/products/999999'],
            ['PATCH', '/api/products/999999'],
            ['DELETE', '/api/products/999999'],
            ['PATCH', '/api/products/999999/toggle-active'],
            ['POST', '/api/products/999999/stock-adjustment'],
        ];

        foreach ($requests as [$method, $uri]) {
            $this->actingAs($admin, 'sanctum')
                ->json($method, $uri, [])
                ->assertNotFound()
                ->assertJsonPath('success', false)
                ->assertJsonPath('message', 'Data tidak ditemukan.');
        }
    }

    public function test_admin_can_patch_a_product_without_changing_stock(): void
    {
        $admin = User::factory()->admin()->create();
        $category = Category::factory()->create();
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'name' => 'Nama Lama',
            'price' => 1000,
            'stock' => 9,
        ]);

        $this->actingAs($admin, 'sanctum')
            ->patchJson('/api/products/'.$product->id, [
                'name' => 'Nama Baru',
                'price' => 1500.25,
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Nama Baru')
            ->assertJsonPath('data.price', '1500.25')
            ->assertJsonPath('data.stock', 9);

        $this->assertSame(9, $product->fresh()->stock);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_stock_movement_report_applies_the_requested_date_range(): void
    {
        $admin = User::factory()->admin()->create();
        $product = Product::factory()->create();

        StockMovement::factory()->create([
            'product_id' => $product->id,
            'quantity_change' => 4,
            'stock_after' => 4,
            'created_at' => now(),
        ]);
        StockMovement::factory()->create([
            'product_id' => $product->id,
            'quantity_change' => -2,
            'stock_after' => 2,
            'created_at' => now()->subDays(3),
        ]);

        $today = now()->toDateString();

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/reports/stock-movements?from='.$today.'&to='.$today)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.quantity_change', 4);
    }

    public function test_all_report_endpoints_reject_malformed_date_filters(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/reports/sales?from=not-a-date')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('from');

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/reports/sales/daily?date=not-a-date')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('date');

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/reports/top-products?from=not-a-date')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('from');

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/reports/stock-movements?to=not-a-date')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('to');
    }

    public function test_product_search_treats_like_wildcards_as_literal_characters(): void
    {
        $admin = User::factory()->admin()->create();
        $category = Category::factory()->create();

        Product::factory()->create([
            'category_id' => $category->id,
            'sku' => 'DISC-10',
            'name' => 'Diskon 10%',
        ]);
        Product::factory()->create([
            'category_id' => $category->id,
            'sku' => 'BOOK-01',
            'name' => 'Buku Tulis',
        ]);

        $response = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/products?search=%25')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->assertSame('Diskon 10%', $response->json('data.0.name'));
    }
}
