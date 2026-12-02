<?php

use Illuminate\Routing\Exceptions\MissingRateLimiterException;
use Illuminate\Support\Facades\Route;

// Legacy: PolicyThrottle (lines 99-130), BypassThrottle, GuestRateLimit (lines 38-75),
// AppServiceProvider otp limiter (lines 266-268). `login` and `sensitive` limiters are undefined in legacy.

beforeEach(function () {
    Route::middleware('throttle:otp')->get('/_throttle-bypass', fn () => 'ok');
    Route::middleware('throttle.failclosed:otp')->get('/_throttle-closed', fn () => 'ok');
    Route::middleware('throttle:login')->get('/_throttle-login', fn () => 'ok');
});

it('lets requests through the throttle alias while rate limiting is disabled (default)', function () {
    foreach (range(1, 6) as $i) {
        $this->get('/_throttle-bypass')->assertOk();
    }
});

it('enforces the otp limiter (3 per minute per IP) through the throttle alias when enabled', function () {
    config(['app.disable_rate_limiting' => false]);

    foreach (range(1, 3) as $i) {
        $this->get('/_throttle-bypass')->assertOk();
    }
    $this->get('/_throttle-bypass')->assertStatus(429);
});

it('enforces the fail-closed alias even while rate limiting is disabled, with the guest JSON body', function () {
    app()->setLocale('en');

    foreach (range(1, 3) as $i) {
        $this->getJson('/_throttle-closed')->assertOk();
    }

    $this->getJson('/_throttle-closed')
        ->assertStatus(429)
        ->assertJson([
            'status' => 429,
            'message' => 'Too many requests. Please wait a moment and try again.',
            'success' => false,
        ])
        ->assertJsonStructure(['retry_after'])
        ->assertHeader('Retry-After');
});

it('does not define the login limiter, as in legacy: harmless while disabled, a 500 when enabled', function () {
    $this->get('/_throttle-login')->assertOk();

    config(['app.disable_rate_limiting' => false]);

    $this->withoutExceptionHandling();
    $this->get('/_throttle-login');
})->throws(MissingRateLimiterException::class);
