<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Product\IndexProductRequest;
use App\Http\Requests\Product\StoreProductRequest;
use App\Http\Requests\Product\UpdateProductRequest;
use App\Http\Resources\ProductResource;
use App\Http\Traits\ApiResponseTrait;
use App\Models\Product;
use App\Services\ProductService;
use Illuminate\Http\JsonResponse;

final class ProductController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private readonly ProductService $productService) {}

    public function index(IndexProductRequest $request): JsonResponse
    {
        $products = $this->productService->all($request->validated());

        return $this->success(
            ProductResource::collection($products)->resolve(),
            'Daftar barang berhasil diambil.',
        );
    }

    public function show(Product $product): JsonResponse
    {
        return $this->success(
            (new ProductResource($this->productService->find($product)))->resolve(),
            'Barang berhasil diambil.',
        );
    }

    public function store(StoreProductRequest $request): JsonResponse
    {
        $product = $this->productService->create($request->validated());

        return $this->success(
            (new ProductResource($product->load('category')))->resolve(),
            'Barang berhasil ditambahkan.',
            201,
        );
    }

    public function update(UpdateProductRequest $request, Product $product): JsonResponse
    {
        $product = $this->productService->update($product, $request->validated());

        return $this->success(
            (new ProductResource($product))->resolve(),
            'Barang berhasil diperbarui.',
        );
    }

    public function destroy(Product $product): JsonResponse
    {
        $deleted = $this->productService->delete($product);

        return $this->success(
            ['deleted' => $deleted],
            $deleted ? 'Barang berhasil dihapus.' : 'Barang dinonaktifkan karena memiliki riwayat.',
        );
    }

    public function toggleActive(Product $product): JsonResponse
    {
        $product = $this->productService->toggleActive($product);

        return $this->success(
            (new ProductResource($product->load('category')))->resolve(),
            'Status barang berhasil diubah.',
        );
    }
}
