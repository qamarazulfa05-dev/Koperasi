<?php

namespace App\Http\Resources;

use App\Models\Sale;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Sale */
final class SaleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'invoice_no' => $this->invoice_no,
            'kasir' => [
                'id' => $this->whenLoaded('kasir', fn (): mixed => $this->kasir?->id),
                'name' => $this->whenLoaded('kasir', fn (): mixed => $this->kasir?->name),
            ],
            'total_amount' => $this->total_amount,
            'paid_amount' => $this->paid_amount,
            'change_amount' => $this->change_amount,
            'sold_at' => $this->sold_at?->toISOString(),
            'items' => SaleItemResource::collection($this->whenLoaded('items')),
        ];
    }
}
