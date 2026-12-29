<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Registro: máximo 5 intentos por minuto y por IP.
        RateLimiter::for('register', function (Request $request) {
            return Limit::perMinute(5)
                ->by($request->ip())
                ->response(function (Request $request, array $headers) {
                    return response()->json([
                        'message' => __('auth.throttle', [
                            'seconds' => (int) ($headers['Retry-After'] ?? 60),
                        ]),
                    ], 429, $headers);
                });
        });

        // Agregar compañero por código: máximo 10 intentos por minuto y por usuario.
        RateLimiter::for('companions', function (Request $request) {
            return Limit::perMinute(10)
                ->by((string) ($request->user()?->id ?? $request->ip()))
                ->response(function (Request $request, array $headers) {
                    return response()->json([
                        'message' => __('auth.throttle', [
                            'seconds' => (int) ($headers['Retry-After'] ?? 60),
                        ]),
                    ], 429, $headers);
                });
        });
    }
}
