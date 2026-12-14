<?php

namespace App\Exceptions;

final class InvalidStockAdjustmentException extends ApiException
{
    public function __construct(public int $resultingStock)
    {
        parent::__construct(
            'Koreksi stok ditolak karena menghasilkan stok negatif.',
            422,
            ['resulting_stock' => $resultingStock],
        );
    }
}
