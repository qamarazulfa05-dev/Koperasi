<?php

namespace App\Services;

use App\Exceptions\ResourceInUseException;
use App\Models\Category;
use Illuminate\Database\Eloquent\Collection;

final class CategoryService
{
    public function all(): Collection
    {
        return Category::query()->orderBy('name')->get();
    }

    public function find(Category $category): Category
    {
        return $category;
    }

    /**
     * @param  array{name: string}  $data
     */
    public function create(array $data): Category
    {
        return Category::create($data);
    }

    /**
     * @param  array{name?: string}  $data
     */
    public function update(Category $category, array $data): Category
    {
        $category->update($data);

        return $category->refresh();
    }

    public function delete(Category $category): void
    {
        if ($category->products()->exists()) {
            throw new ResourceInUseException('Kategori masih digunakan oleh barang dan tidak dapat dihapus.');
        }

        $category->delete();
    }
}
