<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class CategoryApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_and_list_categories(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/categories', ['name' => 'Minuman'])
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.name', 'Minuman');

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/categories')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Minuman');
    }

    public function test_duplicate_category_name_returns_422(): void
    {
        $admin = User::factory()->admin()->create();
        Category::factory()->create(['name' => 'Makanan']);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/categories', ['name' => 'Makanan'])
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors('name');
    }

    public function test_kasir_cannot_create_category(): void
    {
        $kasir = User::factory()->kasir()->create();

        $this->actingAs($kasir, 'sanctum')
            ->postJson('/api/categories', ['name' => 'Minuman'])
            ->assertForbidden();
    }

    public function test_category_used_by_product_cannot_be_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $product = Product::factory()->create();

        $this->actingAs($admin, 'sanctum')
            ->deleteJson('/api/categories/'.$product->category_id)
            ->assertConflict()
            ->assertJsonPath('success', false);

        $this->assertDatabaseHas('categories', ['id' => $product->category_id]);
    }

    public function test_unused_category_can_be_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $category = Category::factory()->create();

        $this->actingAs($admin, 'sanctum')
            ->deleteJson('/api/categories/'.$category->id)
            ->assertOk();

        $this->assertDatabaseMissing('categories', ['id' => $category->id]);
    }

    public function test_kasir_can_read_categories(): void
    {
        $kasir = User::factory()->kasir()->create();
        Category::factory()->create(['name' => 'Snack']);

        $this->actingAs($kasir, 'sanctum')
            ->getJson('/api/categories')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Snack');
    }
}
