<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ProductEndpointAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_show_and_update_product_without_touching_stock(): void
    {
        $admin = User::factory()->admin()->create();
        $category = Category::factory()->create(['name' => 'Kertas']);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'sku' => 'AUD-001',
            'name' => 'Buku',
            'price' => 1000,
            'stock' => 12,
        ]);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/products/'.$product->id)
            ->assertOk()
            ->assertJsonPath('data.category.name', 'Kertas')
            ->assertJsonPath('data.sku', 'AUD-001');

        $response = $this->actingAs($admin, 'sanctum')
            ->putJson('/api/products/'.$product->id, [
                'category_id' => $category->id,
                'sku' => 'AUD-002',
                'name' => 'Buku Tulis',
                'price' => 1250.50,
                'is_active' => false,
            ]);

        $response->assertOk()
            ->assertJsonPath('data.sku', 'AUD-002')
            ->assertJsonPath('data.price', '1250.50')
            ->assertJsonPath('data.is_active', false)
            ->assertJsonPath('data.stock', 12);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'sku' => 'AUD-002',
            'name' => 'Buku Tulis',
            'stock' => 12,
            'is_active' => false,
        ]);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_stock_is_prohibited_in_product_update_to_preserve_audit_trail(): void
    {
        $admin = User::factory()->admin()->create();
        $product = Product::factory()->create(['stock' => 10]);

        $response = $this->actingAs($admin, 'sanctum')
            ->putJson('/api/products/'.$product->id, [
                'name' => 'Nama Baru',
                'stock' => 999,
            ]);

        $response->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors('stock')
            ->assertJsonPath('errors.stock.0', 'Stok tidak dapat diubah melalui edit barang. Gunakan koreksi stok.');

        $this->assertSame(10, $product->fresh()->stock);
        $this->assertNotSame('Nama Baru', $product->fresh()->name);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_product_validation_rejects_unknown_category_duplicate_sku_and_bad_filters(): void
    {
        $admin = User::factory()->admin()->create();
        $category = Category::factory()->create();
        $existing = Product::factory()->create(['sku' => 'DUP-001']);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/products', [
                'category_id' => 999999,
                'sku' => 'NEW-001',
                'name' => 'Barang',
                'price' => 10,
                'stock' => 1,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('category_id');

        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/products/'.$existing->id, ['sku' => 'DUP-001'])
            ->assertOk();

        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/products/'.$existing->id, ['sku' => 'SKU-OTHER'])
            ->assertOk();

        $other = Product::factory()->create(['sku' => 'DUP-002']);
        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/products/'.$existing->id, ['sku' => 'DUP-002'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('sku');

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/products?category_id=999999')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('category_id');

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/products?is_active=mungkin')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('is_active');

        $this->assertSame('SKU-OTHER', $existing->fresh()->sku);
        $this->assertSame('DUP-002', $other->fresh()->sku);
    }

    public function test_toggle_active_changes_only_status_and_is_admin_only(): void
    {
        $admin = User::factory()->admin()->create();
        $kasir = User::factory()->kasir()->create();
        $product = Product::factory()->create(['stock' => 7, 'is_active' => true]);

        $response = $this->actingAs($admin, 'sanctum')
            ->patchJson('/api/products/'.$product->id.'/toggle-active')
            ->assertOk()
            ->assertJsonPath('data.is_active', false)
            ->assertJsonPath('data.stock', 7);

        $this->assertFalse((bool) $product->fresh()->is_active);

        $this->actingAs($kasir, 'sanctum')
            ->patchJson('/api/products/'.$product->id.'/toggle-active')
            ->assertForbidden();

        $this->assertFalse((bool) $product->fresh()->is_active);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_show_missing_product_returns_404(): void
    {
        $kasir = User::factory()->kasir()->create();

        $this->actingAs($kasir, 'sanctum')
            ->getJson('/api/products/999999')
            ->assertNotFound()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Data tidak ditemukan.');
    }

    public function test_product_with_stock_movement_is_deactivated_not_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $product = Product::factory()->create(['is_active' => true]);
        StockMovement::factory()->create(['product_id' => $product->id]);

        $response = $this->actingAs($admin, 'sanctum')
            ->deleteJson('/api/products/'.$product->id);

        $response->assertOk()
            ->assertJsonPath('data.deleted', false)
            ->assertJsonPath('message', 'Barang dinonaktifkan karena memiliki riwayat.');

        $this->assertModelExists($product);
        $this->assertFalse((bool) $product->fresh()->is_active);
    }
}
