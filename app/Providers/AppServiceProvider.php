<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        JsonResource::withoutWrapping();

        RateLimiter::for('api', function (Request $request): Limit {
            return Limit::perMinute(120)
                ->by($request->user()?->id ?: $request->ip())
                ->response($this->rateLimitResponse());
        });

        RateLimiter::for('login', function (Request $request): Limit {
            $identity = Str::transliterate(Str::lower((string) $request->input('email'))).'|'.$request->ip();

            return Limit::perMinute(5)->by($identity)->response($this->rateLimitResponse());
        });

        RateLimiter::for('sales', function (Request $request): Limit {
            return Limit::perMinute(60)
                ->by($request->user()?->id ?: $request->ip())
                ->response($this->rateLimitResponse());
        });
    }

    /**
     * @return callable(Request, array<int, string>): JsonResponse
     */
    private function rateLimitResponse(): callable
    {
        return function (Request $request, array $headers): JsonResponse {
            return response()->json([
                'success' => false,
                'message' => 'Terlalu banyak permintaan. Silakan coba lagi nanti.',
                'errors' => null,
            ], 429, $headers);
        };
    }
}
