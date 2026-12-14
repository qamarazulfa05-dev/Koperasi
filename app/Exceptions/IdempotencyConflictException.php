<?php

namespace App\Exceptions;

final class IdempotencyConflictException extends ApiException
{
    public function __construct()
    {
        parent::__construct(
            'Kunci idempotency sudah digunakan untuk transaksi dengan data berbeda.',
            409,
            ['idempotency_key' => 'Gunakan kunci baru untuk transaksi baru.'],
        );
    }
}
