<?php

namespace App\Exceptions;

final class ResourceInUseException extends ApiException
{
    public function __construct(string $message = 'Data masih digunakan dan tidak dapat dihapus.')
    {
        parent::__construct($message, 409);
    }
}
