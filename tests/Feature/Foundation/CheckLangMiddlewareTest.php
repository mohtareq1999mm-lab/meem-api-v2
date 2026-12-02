<?php

use Illuminate\Support\Facades\Route;

// Legacy: app/Http/Middleware/CheckLangMiddleware.php lines 29-52 (contract in its doc block).

beforeEach(function () {
    Route::middleware('lang')->get('/_lang-probe', fn () => response()->json(['locale' => app()->getLocale()]));
});

it('uses the lang header when it is ar or en', function (string $header) {
    $this->getJson('/_lang-probe', ['lang' => $header])->assertOk()->assertJson(['locale' => $header]);
})->with(['ar', 'en']);

it('accepts the header case-insensitively and trimmed', function () {
    $this->getJson('/_lang-probe', ['lang' => ' AR '])->assertJson(['locale' => 'ar']);
});

it('defaults to en when the header is missing', function () {
    $this->getJson('/_lang-probe')->assertJson(['locale' => 'en']);
});

it('falls back to the application locale (ar) for an unsupported value', function () {
    $this->getJson('/_lang-probe', ['lang' => 'fr'])->assertJson(['locale' => 'ar']);
});

it('has the app defaults of legacy config', function () {
    expect(config('app.locale'))->toBe('ar')
        ->and(config('app.supported_locales'))->toBe(['en', 'ar'])
        ->and(config('app.disable_rate_limiting'))->toBeTrue();
});
