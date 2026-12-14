<?php

namespace App\Exceptions;

final class InsufficientPaymentException extends ApiException
{
    public function __construct(public string $totalAmount, public string $paidAmount)
    {
        parent::__construct(
            'Pembayaran kurang dari total transaksi.',
            422,
            [
                'total_amount' => $totalAmount,
                'paid_amount' => $paidAmount,
            ],
        );
    }
}
