<?php

use Illuminate\Support\Facades\Route;
use Modules\Auth\Http\Controllers\AuthController;

/*
 * Parity port of legacy Rest/Routes.php:
 * - line 74 (register) and line 75 (token) inside the legacy `throttle:login` + `lang` group (line 73);
 * - line 83 (logout) with `auth:sanctum` + `lang` (logout is not rate limited, as in legacy).
 * Served under /api/v1; the module provider adds the /api prefix.
 */
Route::prefix('v1')->middleware(['throttle:login', 'lang'])->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/token', [AuthController::class, 'token']);
});

// Logout is not rate limited - users should always be able to log out.
Route::prefix('v1')->middleware(['auth:sanctum', 'lang'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
});
