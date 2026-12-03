<?php

use Illuminate\Support\Facades\Route;
use Modules\Auth\Http\Controllers\AuthController;
use Modules\Auth\Http\Controllers\SocialController;

/*
 * Parity port of legacy Rest/Routes.php:
 * - lines 74 (register), 75 (token) and 76 (admin-login) inside the legacy `throttle:login` + `lang` group
 *   (line 73);
 * - lines 77-80 (social redirect, exchange, {provider}, {provider}/callback) inside the same `throttle:login` +
 *   `lang` group (line 73);
 * - line 83 (logout) with `auth:sanctum` + `lang` (logout is not rate limited, as in legacy);
 * - lines 93-95 (forget-password, verify-forget-password-token, reset-password) inside the legacy
 *   `throttle:sensitive` + `lang` group (line 92);
 * - line 110 (change-password) and line 113 (update-contact) with `auth:sanctum` + `lang` plus the per-route
 *   `throttle:sensitive`;
 * - lines 105-106 (send-otp-code, otp-login) inside the legacy fail-closed `throttle.failclosed:otp` + `lang`
 *   group (line 104).
 * Served under /api/v1; the module provider adds the /api prefix.
 */
Route::prefix('v1')->middleware(['throttle:login', 'lang'])->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/token', [AuthController::class, 'token']);
    Route::post('/admin-login', [AuthController::class, 'adminToken']);
    Route::get('/social/redirect', [SocialController::class, 'redirectFromQuery']);
    Route::post('/social/exchange', [SocialController::class, 'exchange']);
    Route::get('/social/{provider}', [SocialController::class, 'redirect']);
    Route::get('/social/{provider}/callback', [SocialController::class, 'callback']);
});

// Logout is not rate limited - users should always be able to log out.
Route::prefix('v1')->middleware(['auth:sanctum', 'lang'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::post('/change-password', [AuthController::class, 'changePassword'])->middleware('throttle:sensitive');
    Route::post('/update-contact', [AuthController::class, 'updateContact'])->middleware('throttle:sensitive');
});

// OTP: unauthenticated, FAIL-CLOSED rate limiting (enforced even when global throttling is disabled).
Route::prefix('v1')->middleware(['throttle.failclosed:otp', 'lang'])->group(function () {
    Route::post('/send-otp-code', [AuthController::class, 'sendUserOtp']);
    Route::post('/otp-login', [AuthController::class, 'otpLogin']);
});

// Password reset: unauthenticated, rate limited to protect against email bombing and account takeover.
Route::prefix('v1')->middleware(['throttle:sensitive', 'lang'])->group(function () {
    Route::post('/forget-password', [AuthController::class, 'forgetPassword']);
    Route::post('/verify-forget-password-token', [AuthController::class, 'verifyForgetPasswordToken']);
    Route::post('/reset-password', [AuthController::class, 'resetPassword']);
});
