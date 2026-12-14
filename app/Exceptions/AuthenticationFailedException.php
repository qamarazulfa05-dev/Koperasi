<?php

namespace App\Exceptions;

final class AuthenticationFailedException extends ApiException
{
    public function __construct()
    {
        parent::__construct('Kredensial tidak valid.', 401);
    }
}
