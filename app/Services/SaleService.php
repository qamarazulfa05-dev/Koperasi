<?php

namespace App\Services;

use App\Enums\StockMovementType;
use App\Exceptions\IdempotencyConflictException;
use App\Exceptions\InsufficientPaymentException;
use App\Exceptions\InsufficientStockException;
use App\Exceptions\ProductUnavailableException;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockMovement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

final class SaleService
{
    /**
     * @param  array{items: array<int, array{product_id: int, quantity: int}>, paid_amount: numeric-string|float|int, idempotency_key?: string|null}  $data
     * @return array{sale: Sale, replayed: bool}
     */
    public function create(array $data, int $kasirId, ?string $idempotencyKey = null): array
    {
        $idempotencyKey = $this->normalizeIdempotencyKey($idempotencyKey ?? ($data['idempotency_key'] ?? null));
        $aggregatedQuantities = $this->aggregateItems($data['items']);
        $expectedPayload = [
            'items' => $aggregatedQuantities,
            'paid_amount_cents' => $this->toCents((string) $data['paid_amount']),
        ];

        if ($idempotencyKey !== null) {
            $existing = $this->findIdempotentSale($kasirId, $idempotencyKey, $expectedPayload);
            if ($existing !== null) {
                return ['sale' => $existing, 'replayed' => true];
            }
        }

        $productIds = array_keys($aggregatedQuantities);
        sort($productIds, SORT_NUMERIC);

        $attempts = 0;

        while (true) {
            $attempts++;

            try {
                $sale = DB::transaction(function () use ($aggregatedQuantities, $productIds, $data, $kasirId, $idempotencyKey, $expectedPayload): Sale {
                    if ($idempotencyKey !== null) {
                        $existing = Sale::query()
                            ->where('kasir_id', $kasirId)
                            ->where('idempotency_key', $idempotencyKey)
                            ->lockForUpdate()
                            ->first();

                        if ($existing !== null) {
                            $this->assertIdempotentPayloadMatches($existing->load(['items', 'kasir']), $expectedPayload);

                            return $existing;
                        }
                    }

                    // Lock rows in ascending id order so concurrent sales cannot deadlock.
                    $lockedProducts = Product::query()
                        ->whereIn('id', $productIds)
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get()
                        ->keyBy('id');

                    $pricedItems = [];
                    $totalCents = 0;

                    foreach ($productIds as $productId) {
                        $product = $lockedProducts->get($productId);

                        if ($product === null) {
                            throw new ProductUnavailableException('#'.$productId, 'tidak ditemukan');
                        }

                        if (! $product->is_active) {
                            throw new ProductUnavailableException($product->name);
                        }

                        $quantity = $aggregatedQuantities[$productId];

                        if ($product->stock < $quantity) {
                            throw new InsufficientStockException($product->name, $product->stock, $quantity);
                        }

                        $unitPriceCents = $this->toCents((string) $product->price);
                        $subtotalCents = $unitPriceCents * $quantity;
                        $totalCents += $subtotalCents;

                        $pricedItems[] = [
                            'product' => $product,
                            'quantity' => $quantity,
                            'unit_price_cents' => $unitPriceCents,
                            'subtotal_cents' => $subtotalCents,
                        ];
                    }

                    $paidCents = $this->toCents((string) $data['paid_amount']);

                    if ($paidCents < $totalCents) {
                        throw new InsufficientPaymentException(
                            $this->fromCents($totalCents),
                            $this->fromCents($paidCents),
                        );
                    }

                    $sale = Sale::create([
                        'invoice_no' => $this->generateInvoiceNumber(),
                        'idempotency_key' => $idempotencyKey,
                        'kasir_id' => $kasirId,
                        'total_amount' => $this->fromCents($totalCents),
                        'paid_amount' => $this->fromCents($paidCents),
                        'change_amount' => $this->fromCents($paidCents - $totalCents),
                        'sold_at' => now(),
                    ]);

                    foreach ($pricedItems as $item) {
                        SaleItem::create([
                            'sale_id' => $sale->id,
                            'product_id' => $item['product']->id,
                            'product_name_snapshot' => $item['product']->name,
                            'unit_price_snapshot' => $this->fromCents($item['unit_price_cents']),
                            'quantity' => $item['quantity'],
                            'subtotal' => $this->fromCents($item['subtotal_cents']),
                        ]);
                    }

                    foreach ($pricedItems as $item) {
                        $product = $item['product'];
                        $newStock = $product->stock - $item['quantity'];

                        Product::query()->whereKey($product->id)->update(['stock' => $newStock]);

                        StockMovement::create([
                            'product_id' => $product->id,
                            'sale_id' => $sale->id,
                            'type' => StockMovementType::Sale,
                            'quantity_change' => -$item['quantity'],
                            'stock_after' => $newStock,
                            'note' => null,
                        ]);
                    }

                    return $sale->load(['items', 'kasir']);
                }, 3);

                $replayed = $idempotencyKey !== null
                    && $sale->wasRecentlyCreated === false
                    && $sale->idempotency_key === $idempotencyKey;

                return ['sale' => $sale, 'replayed' => $replayed];
            } catch (QueryException $exception) {
                if ($idempotencyKey !== null && $this->isIdempotencyConflict($exception)) {
                    $existing = $this->findIdempotentSale($kasirId, $idempotencyKey, $expectedPayload);
                    if ($existing !== null) {
                        return ['sale' => $existing, 'replayed' => true];
                    }
                }

                if (($this->isTransientDatabaseError($exception) || $this->isInvoiceNumberConflict($exception)) && $attempts < 3) {
                    Log::warning('Transient database error during sale, retrying', [
                        'attempt' => $attempts,
                        'reason' => $exception->getMessage(),
                    ]);
                    usleep(100000 * $attempts);

                    continue;
                }

                $this->logFailure($data['items'], $exception);

                throw $exception;
            } catch (Throwable $exception) {
                $this->logFailure($data['items'], $exception);

                throw $exception;
            }
        }
    }

    /**
     * @param  array{from?: string|null, to?: string|null}  $filters
     */
    public function index(array $filters = []): Collection
    {
        $query = Sale::query()->with('kasir');

        $this->applyDateRange($query, $filters, 'sold_at');

        return $query->orderByDesc('sold_at')->orderByDesc('id')->get();
    }

    public function show(Sale $sale): Sale
    {
        return $sale->load(['items', 'kasir']);
    }

    /**
     * @param  array<int, array{product_id: int, quantity: int}>  $items
     * @return array<int, int> product_id => aggregated quantity
     */
    private function aggregateItems(array $items): array
    {
        $aggregated = [];

        foreach ($items as $item) {
            $productId = (int) $item['product_id'];
            $aggregated[$productId] = ($aggregated[$productId] ?? 0) + (int) $item['quantity'];
        }

        return $aggregated;
    }

    private function generateInvoiceNumber(): string
    {
        return 'INV-'.now()->format('Ymd').'-'.Str::upper(Str::random(6));
    }

    private function toCents(string|int|float $amount): int
    {
        $value = trim((string) $amount);

        // Scientific notation is valid for `numeric` input; keep the fallback
        // for that rare case. Normal decimal strings are converted with string
        // arithmetic so no float rounding can shift a single cent.
        if ($value === '' || ! is_numeric($value)) {
            return 0;
        }

        if (stripos($value, 'e') !== false) {
            return (int) round(((float) $value) * 100);
        }

        $negative = str_starts_with($value, '-');
        $value = ltrim($value, '+-');

        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        $whole = $whole === '' ? '0' : $whole;
        $fraction = str_pad($fraction, 3, '0');

        $cents = ((int) $whole) * 100 + (int) substr($fraction, 0, 2);

        if ((int) $fraction[2] >= 5) {
            $cents++;
        }

        return $negative ? -$cents : $cents;
    }

    private function fromCents(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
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

    private function normalizeIdempotencyKey(mixed $key): ?string
    {
        if (! is_string($key)) {
            return null;
        }

        $key = trim($key);

        return $key === '' ? null : $key;
    }

    /**
     * @param  array{items: array<int, int>, paid_amount_cents: int}  $expectedPayload
     */
    private function findIdempotentSale(int $kasirId, string $idempotencyKey, array $expectedPayload): ?Sale
    {
        $existing = Sale::query()
            ->with(['items', 'kasir'])
            ->where('kasir_id', $kasirId)
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($existing !== null) {
            $this->assertIdempotentPayloadMatches($existing, $expectedPayload);
        }

        return $existing;
    }

    /**
     * A retry must be a replay of the same logical checkout, not a different
     * cart that merely reuses the key.
     *
     * @param  array{items: array<int, int>, paid_amount_cents: int}  $expectedPayload
     */
    private function assertIdempotentPayloadMatches(Sale $sale, array $expectedPayload): void
    {
        $actualItems = [];

        foreach ($sale->items as $item) {
            $actualItems[(int) $item->product_id] = (int) $item->quantity;
        }

        ksort($actualItems);
        $expectedItems = $expectedPayload['items'];
        ksort($expectedItems);

        if ($actualItems !== $expectedItems
            || $this->toCents((string) $sale->paid_amount) !== $expectedPayload['paid_amount_cents']) {
            throw new IdempotencyConflictException();
        }
    }

    private function isIdempotencyConflict(QueryException $exception): bool
    {
        $message = strtolower($exception->getMessage());

        return str_contains($message, 'sales_kasir_idempotency_unique');
    }

    private function isInvoiceNumberConflict(QueryException $exception): bool
    {
        return str_contains(strtolower($exception->getMessage()), 'sales_invoice_no_unique');
    }

    private function isTransientDatabaseError(QueryException $exception): bool
    {
        $sqlState = $exception->errorInfo[0] ?? $exception->getCode();
        $driverCode = (int) ($exception->errorInfo[1] ?? 0);

        return in_array($sqlState, ['40001', '40P01'], true)
            || in_array($driverCode, [1213, 1205], true);
    }

    /**
     * @param  array<int, array{product_id: int, quantity: int}>  $items
     */
    private function logFailure(array $items, Throwable $exception): void
    {
        Log::error('Transaksi penjualan gagal', [
            'items' => array_map(
                fn (array $item): array => [
                    'product_id' => (int) $item['product_id'],
                    'quantity' => (int) $item['quantity'],
                ],
                $items,
            ),
            'reason' => $exception->getMessage(),
        ]);
    }
}
