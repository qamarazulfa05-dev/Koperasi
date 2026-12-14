<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Seeder;

final class CatalogSeeder extends Seeder
{
    public function run(): void
    {
        $makanan = Category::firstOrCreate(['name' => 'Makanan']);
        $minuman = Category::firstOrCreate(['name' => 'Minuman']);
        $alatTulis = Category::firstOrCreate(['name' => 'Alat Tulis']);

        $products = [
            ['category_id' => $alatTulis->id, 'sku' => 'AT-001', 'name' => 'Buku Tulis', 'price' => 5000, 'stock' => 10],
            ['category_id' => $alatTulis->id, 'sku' => 'AT-002', 'name' => 'Pensil', 'price' => 2000, 'stock' => 5],
            ['category_id' => $makanan->id, 'sku' => 'MK-001', 'name' => 'Mie Instan', 'price' => 3000, 'stock' => 7],
            ['category_id' => $minuman->id, 'sku' => 'MN-001', 'name' => 'Air Mineral', 'price' => 4000, 'stock' => 0],
            ['category_id' => $minuman->id, 'sku' => 'MN-002', 'name' => 'Kopi Sachet', 'price' => 6000, 'stock' => 4],
        ];

        foreach ($products as $product) {
            Product::firstOrCreate(['sku' => $product['sku']], $product);
        }
    }
}
