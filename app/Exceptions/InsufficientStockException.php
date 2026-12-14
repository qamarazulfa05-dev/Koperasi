<?php

namespace App\Exceptions;

final class InsufficientStockException extends ApiException
{
    public function __construct(
        public string $productName,
        public int $availableStock,
        public int $requestedQuantity,
    ) {
        parent::__construct(
            sprintf(
                'Stok %s tidak mencukupi (tersedia %d, diminta %d).',
                $productName,
                $availableStock,
                $requestedQuantity,
            ),
            409,
            [
                'product_name' => $productName,
                'available_stock' => $availableStock,
                'requested_quantity' => $requestedQuantity,
            ],
        );
    }
}
