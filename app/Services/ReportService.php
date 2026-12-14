<?php

namespace App\Services;

use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockMovement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

final class ReportService
{
    /**
     * @param  array{from?: string|null, to?: string|null}  $filters
     * @return array{summary: array{transaction_count: int, total_amount: string}, sales: Collection<int, Sale>}
     */
    public function sales(array $filters): array
    {
        $query = Sale::query()->with('kasir');

        $this->applyDateRange($query, $filters, 'sold_at');

        $sales = (clone $query)
            ->orderByDesc('sold_at')
            ->orderByDesc('id')
            ->get();

        return [
            'summary' => [
                'transaction_count' => $sales->count(),
                'total_amount' => $this->money((clone $query)->sum('total_amount')),
            ],
            'sales' => $sales,
        ];
    }

    /**
     * @return array{date: string, summary: array{transaction_count: int, total_amount: string}, sales: Collection<int, Sale>}
     */
    public function dailySales(string $date): array
    {
        return array_merge(['date' => $date], $this->sales([
            'from' => $date,
            'to' => $date,
        ]));
    }

    /**
     * @param  array{from?: string|null, to?: string|null, limit?: int}  $filters
     */
    public function topProducts(array $filters): Collection
    {
        $query = SaleItem::query()
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->selectRaw(
                'sale_items.product_id, '
                .'MAX(sale_items.product_name_snapshot) as product_name, '
                .'SUM(sale_items.quantity) as total_quantity, '
                .'SUM(sale_items.subtotal) as total_revenue',
            )
            ->groupBy('sale_items.product_id')
            ->orderByDesc('total_quantity')
            ->orderBy('sale_items.product_id')
            ->limit((int) ($filters['limit'] ?? 10));

        $this->applyDateRange($query, $filters, 'sales.sold_at');

        return $query->get();
    }

    /**
     * @param  array{from?: string|null, to?: string|null, product_id?: int|string|null}  $filters
     */
    public function stockMovements(array $filters): Collection
    {
        $query = StockMovement::query()
            ->with(['product:id,name,sku', 'sale:id,invoice_no']);

        $this->applyDateRange($query, $filters, 'stock_movements.created_at');

        if (! empty($filters['product_id'])) {
            $query->where('stock_movements.product_id', $filters['product_id']);
        }

        return $query
            ->orderByDesc('stock_movements.created_at')
            ->orderByDesc('stock_movements.id')
            ->get();
    }

    /**
     * @param  array{from?: string|null, to?: string|null}  $filters
     */
    private function applyDateRange(Builder $query, array $filters, string $column): void
    {
        if (! empty($filters['from'])) {
            $query->where($column, '>=', $filters['from'].' 00:00:00');
        }

        if (! empty($filters['to'])) {
            $query->where($column, '<=', $filters['to'].' 23:59:59');
        }
    }

    private function money(mixed $amount): string
    {
        return number_format((float) ($amount ?? 0), 2, '.', '');
    }
}
