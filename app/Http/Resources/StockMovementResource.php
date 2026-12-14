<?php

namespace App\Http\Resources;

use App\Enums\StockMovementType;
use App\Models\StockMovement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin StockMovement */
final class StockMovementResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'product' => [
                'id' => $this->whenLoaded('product', fn (): mixed => $this->product?->id),
                'name' => $this->whenLoaded('product', fn (): mixed => $this->product?->name),
                'sku' => $this->whenLoaded('product', fn (): mixed => $this->product?->sku),
            ],
            'sale_id' => $this->sale_id,
            'sale_invoice_no' => $this->whenLoaded('sale', fn (): mixed => $this->sale?->invoice_no),
            'type' => $this->type instanceof StockMovementType ? $this->type->value : $this->type,
            'quantity_change' => $this->quantity_change,
            'stock_after' => $this->stock_after,
            'note' => $this->note,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
