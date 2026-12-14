<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Sale\SaleHistoryRequest;
use App\Http\Requests\Sale\StoreSaleRequest;
use App\Http\Resources\SaleResource;
use App\Http\Traits\ApiResponseTrait;
use App\Models\Sale;
use App\Models\User;
use App\Services\SaleService;
use Illuminate\Http\JsonResponse;

final class SaleController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private readonly SaleService $saleService) {}

    public function store(StoreSaleRequest $request): JsonResponse
    {
        /** @var User $kasir */
        $kasir = $request->user();

        $idempotencyKey = $request->validated('idempotency_key');

        $result = $this->saleService->create($request->validated(), $kasir->id, is_string($idempotencyKey) ? $idempotencyKey : null);

        return $this->success(
            (new SaleResource($result['sale']))->resolve(),
            $result['replayed'] ? 'Transaksi sudah diproses sebelumnya.' : 'Transaksi berhasil disimpan.',
            $result['replayed'] ? 200 : 201,
        );
    }

    public function index(SaleHistoryRequest $request): JsonResponse
    {
        return $this->success(
            SaleResource::collection($this->saleService->index($request->validated()))->resolve(),
            'Riwayat transaksi berhasil diambil.',
        );
    }

    public function show(Sale $sale): JsonResponse
    {
        return $this->success(
            (new SaleResource($this->saleService->show($sale)))->resolve(),
            'Detail transaksi berhasil diambil.',
        );
    }
}
