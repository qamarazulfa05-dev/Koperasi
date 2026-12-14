<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Stock\AdjustStockRequest;
use App\Http\Resources\StockMovementResource;
use App\Http\Traits\ApiResponseTrait;
use App\Models\Product;
use App\Services\StockService;
use Illuminate\Http\JsonResponse;

final class StockController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private readonly StockService $stockService) {}

    public function adjust(AdjustStockRequest $request, Product $product): JsonResponse
    {
        $movement = $this->stockService->adjust($product, $request->validated());

        return $this->success(
            (new StockMovementResource($movement))->resolve(),
            'Koreksi stok berhasil dicatat.',
            201,
        );
    }

    public function history(Product $product): JsonResponse
    {
        return $this->success(
            StockMovementResource::collection($this->stockService->history($product))->resolve(),
            'Riwayat mutasi stok berhasil diambil.',
        );
    }
}
