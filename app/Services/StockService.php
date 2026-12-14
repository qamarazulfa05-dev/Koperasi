<?php

namespace App\Services;

use App\Enums\StockMovementType;
use App\Exceptions\InvalidStockAdjustmentException;
use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

final class StockService
{
    /**
     * @param  array{quantity_change: int, note: string}  $data
     */
    public function adjust(Product $product, array $data): StockMovement
    {
        $quantityChange = (int) $data['quantity_change'];

        DB::beginTransaction();

        try {
            // The lock is taken before the stock is read or written.
            $lockedProduct = Product::query()
                ->whereKey($product->id)
                ->lockForUpdate()
                ->firstOrFail();

            $newStock = $lockedProduct->stock + $quantityChange;

            if ($newStock < 0) {
                throw new InvalidStockAdjustmentException($newStock);
            }

            $lockedProduct->update(['stock' => $newStock]);

            $movement = StockMovement::create([
                'product_id' => $lockedProduct->id,
                'sale_id' => null,
                'type' => StockMovementType::Adjustment,
                'quantity_change' => $quantityChange,
                'stock_after' => $newStock,
                'note' => $data['note'],
            ]);

            // Load the relation before committing: a post-commit exception must
            // never report failure for data that was already persisted.
            $movement->setRelation('product', $lockedProduct);

            DB::commit();

            return $movement;
        } catch (Throwable $exception) {
            $this->rollBackSafely($product->id, $quantityChange, $exception);

            throw $exception;
        }
    }

    public function history(Product $product): Collection
    {
        return StockMovement::query()
            ->with(['product:id,name,sku', 'sale:id,invoice_no'])
            ->where('product_id', $product->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();
    }

    private function rollBackSafely(int $productId, int $quantityChange, Throwable $exception): void
    {
        try {
            DB::rollBack();
        } catch (Throwable $rollBackException) {
            Log::critical('Gagal melakukan rollback koreksi stok', [
                'product_id' => $productId,
                'quantity_change' => $quantityChange,
                'rollback_error' => $rollBackException->getMessage(),
            ]);
        }

        Log::error('Koreksi stok gagal', [
            'product_id' => $productId,
            'quantity_change' => $quantityChange,
            'reason' => $exception->getMessage(),
        ]);
    }
}
