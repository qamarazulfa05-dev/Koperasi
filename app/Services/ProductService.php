<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

final class ProductService
{
    /**
     * @param  array{search?: string|null, category_id?: int|string|null, is_active?: bool|string|null}  $filters
     */
    public function all(array $filters = []): Collection
    {
        $query = Product::query()->with('category');

        $search = trim((string) ($filters['search'] ?? ''));

        if ($search !== '') {
            $escapedSearch = addcslashes($search, '%_\\');

            $query->where(function ($query) use ($escapedSearch): void {
                $query->where('name', 'like', "%{$escapedSearch}%")
                    ->orWhere('sku', 'like', "%{$escapedSearch}%");
            });
        }

        if (! empty($filters['category_id'])) {
            $query->where('category_id', $filters['category_id']);
        }

        if (array_key_exists('is_active', $filters) && $filters['is_active'] !== null && $filters['is_active'] !== '') {
            $query->where('is_active', filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN));
        }

        return $query->orderBy('id')->get();
    }

    public function find(Product $product): Product
    {
        return $product->load('category');
    }

    /**
     * @param  array{category_id: int, sku: string, name: string, price: numeric-string|float|int, stock: int, is_active?: bool}  $data
     */
    public function create(array $data): Product
    {
        return Product::create($data);
    }

    /**
     * @param  array{category_id?: int, sku?: string, name?: string, price?: numeric-string|float|int, stock?: int, is_active?: bool}  $data
     */
    public function update(Product $product, array $data): Product
    {
        if (array_key_exists('stock', $data)) {
            throw ValidationException::withMessages([
                'stock' => 'Stok tidak dapat diubah melalui edit barang. Gunakan koreksi stok.',
            ]);
        }

        $product->update($data);

        return $product->refresh()->load('category');
    }

    /**
     * Returns true when the product was deleted, false when it was only deactivated.
     */
    public function delete(Product $product): bool
    {
        if ($product->saleItems()->exists() || $product->stockMovements()->exists()) {
            $product->update(['is_active' => false]);

            return false;
        }

        $product->delete();

        return true;
    }

    public function toggleActive(Product $product): Product
    {
        $product->update(['is_active' => ! $product->is_active]);

        return $product->refresh();
    }
}
