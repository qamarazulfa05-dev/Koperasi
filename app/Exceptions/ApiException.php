<?php

namespace App\Exceptions;

use App\Http\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

abstract class ApiException extends Exception
{
    use ApiResponseTrait;

    /**
     * @param  array<string, mixed>|null  $errors
     */
    public function __construct(
        string $message,
        protected int $statusCode = 400,
        protected ?array $errors = null,
    ) {
        parent::__construct($message);
    }

    public function render(Request $request): JsonResponse
    {
        return $this->error($this->getMessage(), $this->statusCode, $this->errors);
    }
}
