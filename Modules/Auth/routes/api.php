<?php

use Illuminate\Support\Facades\Route;
use Modules\Auth\Http\Controllers\AuthController;

/*
 * Parity port of legacy Rest/Routes.php:
 * - lines 74 (register), 75 (token) and 76 (admin-login) inside the legacy `throttle:login` + `lang` group
 *   (line 73);
 * - line 83 (logout) with `auth:sanctum` + `lang` (logout is not rate limited, as in legacy);
 * - lines 93-95 (forget-password, verify-forget-password-token, reset-password) inside the legacy
 *   `throttle:sensitive` + `lang` group (line 92);
 * - line 110 (change-password) with `auth:sanctum` + `lang` plus the per-route `throttle:sensitive`.
 * Served under /api/v1; the module provider adds the /api prefix.
 */
Route::prefix('v1')->middleware(['throttle:login', 'lang'])->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/token', [AuthController::class, 'token']);
    Route::post('/admin-login', [AuthController::class, 'adminToken']);
});

// Logout is not rate limited - users should always be able to log out.
Route::prefix('v1')->middleware(['auth:sanctum', 'lang'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::post('/change-password', [AuthController::class, 'changePassword'])->middleware('throttle:sensitive');
});

// Password reset: unauthenticated, rate limited to protect against email bombing and account takeover.
Route::prefix('v1')->middleware(['throttle:sensitive', 'lang'])->group(function () {
    Route::post('/forget-password', [AuthController::class, 'forgetPassword']);
    Route::post('/verify-forget-password-token', [AuthController::class, 'verifyForgetPasswordToken']);
    Route::post('/reset-password', [AuthController::class, 'resetPassword']);
});
