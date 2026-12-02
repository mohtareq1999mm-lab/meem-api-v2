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
        // Legacy loads packages/marvel/config/constants.php through ShopServiceProvider (line 230).
        require_once __DIR__.'/../Support/constants.php';
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Parity: legacy AppServiceProvider lines 266-268. `login`, `sensitive`, `authenticated` and
        // `admin` limiters are commented out in legacy, so they are intentionally NOT defined here.
        // An undefined named limiter lets the request through, exactly as in legacy.
        RateLimiter::for('otp', function (Request $request) {
            return Limit::perMinute(3)->by((string) $request->ip());
        });
    }
}
