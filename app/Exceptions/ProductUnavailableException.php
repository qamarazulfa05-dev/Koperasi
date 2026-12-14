<?php

namespace App\Exceptions;

final class ProductUnavailableException extends ApiException
{
    public function __construct(public string $productName, public string $reason = 'tidak aktif')
    {
        parent::__construct(
            sprintf('Barang %s tidak dapat digunakan dalam transaksi (%s).', $productName, $reason),
            409,
            [
                'product_name' => $productName,
                'reason' => $reason,
            ],
        );
    }
}
