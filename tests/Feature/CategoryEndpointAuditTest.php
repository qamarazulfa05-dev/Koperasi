<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class CategoryEndpointAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_show_update_and_patch_a_category(): void
    {
        $admin = User::factory()->admin()->create();
        $category = Category::factory()->create(['name' => 'Makanan']);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/categories/'.$category->id)
            ->assertOk()
            ->assertJsonPath('data.id', $category->id)
            ->assertJsonPath('data.name', 'Makanan');

        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/categories/'.$category->id, ['name' => 'Makanan Ringan'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Makanan Ringan');

        $this->actingAs($admin, 'sanctum')
            ->patchJson('/api/categories/'.$category->id, ['name' => 'Snack'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Snack');

        $this->assertDatabaseHas('categories', ['id' => $category->id, 'name' => 'Snack']);
    }

    public function test_updating_a_category_to_its_own_name_is_allowed(): void
    {
        $admin = User::factory()->admin()->create();
        $category = Category::factory()->create(['name' => 'Minuman']);

        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/categories/'.$category->id, ['name' => 'Minuman'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Minuman');
    }

    public function test_category_validation_rejects_empty_long_and_duplicate_names(): void
    {
        $admin = User::factory()->admin()->create();
        $existing = Category::factory()->create(['name' => 'Snack']);
        $longName = str_repeat('a', 101);

        foreach (['', '   '] as $invalidName) {
            $this->actingAs($admin, 'sanctum')
                ->postJson('/api/categories', ['name' => $invalidName])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('name')
                ->assertJsonPath('success', false);
        }

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/categories', ['name' => $longName])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/categories', ['name' => 'Snack'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');

        $this->assertDatabaseCount('categories', 1);
        $this->assertSame('Snack', $existing->fresh()->name);
    }

    public function test_show_and_update_missing_category_return_404(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/categories/999999')
            ->assertNotFound()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Data tidak ditemukan.');

        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/categories/999999', ['name' => 'Tidak Ada'])
            ->assertNotFound();
    }

    public function test_kasir_can_read_but_cannot_mutate_categories(): void
    {
        $kasir = User::factory()->kasir()->create();
        $category = Category::factory()->create(['name' => 'Snack']);

        $this->actingAs($kasir, 'sanctum')
            ->getJson('/api/categories/'.$category->id)
            ->assertOk()
            ->assertJsonPath('data.name', 'Snack');

        $this->actingAs($kasir, 'sanctum')
            ->putJson('/api/categories/'.$category->id, ['name' => 'Diubah Kasir'])
            ->assertForbidden();

        $this->assertSame('Snack', $category->fresh()->name);
    }

    public function test_delete_rejects_category_still_referenced_by_a_product(): void
    {
        $admin = User::factory()->admin()->create();
        $product = Product::factory()->create();

        $response = $this->actingAs($admin, 'sanctum')
            ->deleteJson('/api/categories/'.$product->category_id);

        $response->assertConflict()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Kategori masih digunakan oleh barang dan tidak dapat dihapus.');

        $this->assertModelExists($product->category);
    }
}
