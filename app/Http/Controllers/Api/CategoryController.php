<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Category\StoreCategoryRequest;
use App\Http\Requests\Category\UpdateCategoryRequest;
use App\Http\Resources\CategoryResource;
use App\Http\Traits\ApiResponseTrait;
use App\Models\Category;
use App\Services\CategoryService;
use Illuminate\Http\JsonResponse;

final class CategoryController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private readonly CategoryService $categoryService) {}

    public function index(): JsonResponse
    {
        return $this->success(
            CategoryResource::collection($this->categoryService->all())->resolve(),
            'Daftar kategori berhasil diambil.',
        );
    }

    public function show(Category $category): JsonResponse
    {
        return $this->success(
            (new CategoryResource($this->categoryService->find($category)))->resolve(),
            'Kategori berhasil diambil.',
        );
    }

    public function store(StoreCategoryRequest $request): JsonResponse
    {
        $category = $this->categoryService->create($request->validated());

        return $this->success(
            (new CategoryResource($category))->resolve(),
            'Kategori berhasil ditambahkan.',
            201,
        );
    }

    public function update(UpdateCategoryRequest $request, Category $category): JsonResponse
    {
        $category = $this->categoryService->update($category, $request->validated());

        return $this->success(
            (new CategoryResource($category))->resolve(),
            'Kategori berhasil diperbarui.',
        );
    }

    public function destroy(Category $category): JsonResponse
    {
        $this->categoryService->delete($category);

        return $this->success(null, 'Kategori berhasil dihapus.');
    }
}
