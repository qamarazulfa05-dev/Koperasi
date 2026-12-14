<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Report\SalesReportRequest;
use App\Http\Requests\Report\StockMovementReportRequest;
use App\Http\Requests\Report\TopProductsRequest;
use App\Http\Resources\SaleResource;
use App\Http\Resources\StockMovementResource;
use App\Http\Traits\ApiResponseTrait;
use App\Services\ReportService;
use Illuminate\Http\JsonResponse;

final class ReportController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private readonly ReportService $reportService) {}

    public function sales(SalesReportRequest $request): JsonResponse
    {
        $report = $this->reportService->sales($request->validated());

        return $this->success([
            'summary' => $report['summary'],
            'sales' => SaleResource::collection($report['sales'])->resolve(),
        ], 'Laporan penjualan berhasil diambil.');
    }

    public function dailySales(SalesReportRequest $request): JsonResponse
    {
        $date = (string) $request->validated('date', now()->toDateString());
        $report = $this->reportService->dailySales($date);

        return $this->success([
            'date' => $report['date'],
            'summary' => $report['summary'],
            'sales' => SaleResource::collection($report['sales'])->resolve(),
        ], 'Laporan penjualan harian berhasil diambil.');
    }

    public function topProducts(TopProductsRequest $request): JsonResponse
    {
        return $this->success(
            $this->reportService->topProducts($request->validated())->all(),
            'Laporan barang terlaris berhasil diambil.',
        );
    }

    public function stockMovements(StockMovementReportRequest $request): JsonResponse
    {
        return $this->success(
            StockMovementResource::collection(
                $this->reportService->stockMovements($request->validated()),
            )->resolve(),
            'Laporan mutasi stok berhasil diambil.',
        );
    }
}
