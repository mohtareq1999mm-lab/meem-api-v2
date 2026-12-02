<?php

use Illuminate\Support\Facades\Route;
use Modules\Users\Http\Controllers\UserController;

/*
 * Parity port of legacy Rest/Routes.php lines 137 (admin group), 149 (me), 391 (users apiResource).
 * Served under /api/v1 (legacy RestAPIServiceProvider lines 29-33). The module provider adds the /api prefix.
 * T3 adds block-user and unblock-user BEFORE the users resource so users/{user} does not capture them.
 */
Route::prefix('v1')->middleware(['auth:sanctum', 'throttle:admin', 'lang'])->group(function () {
    Route::get('me', [UserController::class, 'me']);
    Route::apiResource('users', UserController::class)->except(['store', 'destroy']);
});
