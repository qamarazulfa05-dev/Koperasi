<?php

use App\Http\Middleware\EnsureRole;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\QueryException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

$errorResponse = function (string $message, int $status, ?array $errors = null): JsonResponse {
    return response()->json([
        'success' => false,
        'message' => $message,
        'errors' => $errors,
    ], $status);
};

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => EnsureRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) use ($errorResponse): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (ValidationException $e, Request $request) use ($errorResponse) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            return $errorResponse('Validasi gagal.', 422, $e->validator->errors()->toArray());
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) use ($errorResponse) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            return $errorResponse('Autentikasi diperlukan atau token tidak valid.', 401);
        });

        // Named rate limiters throw an HttpResponseException that already carries
        // the JSON body produced by the limiter's response callback. Preserve it
        // instead of letting the generic Throwable renderer convert it to 500.
        $exceptions->render(function (HttpResponseException $e, Request $request) use ($errorResponse) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            $response = $e->getResponse();

            if ($response instanceof JsonResponse) {
                return $response;
            }

            return $errorResponse('Permintaan ditolak.', $response->getStatusCode());
        });

        $exceptions->render(function (HttpException $e, Request $request) use ($errorResponse) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            $messages = [
                403 => 'Akses ditolak untuk peran ini.',
                404 => 'Data tidak ditemukan.',
                405 => 'Metode HTTP tidak diizinkan.',
                429 => 'Terlalu banyak permintaan. Silakan coba lagi nanti.',
            ];

            return $errorResponse(
                $messages[$e->getStatusCode()] ?? ($e->getMessage() ?: 'Permintaan tidak dapat diproses.'),
                $e->getStatusCode(),
            );
        });

        $exceptions->render(function (QueryException $e, Request $request) use ($errorResponse) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            if (str_starts_with((string) $e->getCode(), '23')) {
                return $errorResponse('Data bertentangan dengan aturan database.', 409);
            }

            return null;
        });

        $exceptions->render(function (Throwable $e, Request $request) use ($errorResponse) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            return $errorResponse('Terjadi kesalahan pada server.', 500);
        });
    })->create();
