<?php

use Illuminate\Support\Facades\Route;
use Modules\Users\Http\Controllers\AddressController;
use Modules\Users\Http\Controllers\UserController;

/*
 * Parity port of legacy Rest/Routes.php lines 137 (admin group), 149 (me), 391 (users apiResource).
 * Served under /api/v1 (legacy RestAPIServiceProvider lines 29-33). The module provider adds the /api prefix.
 * T3 (legacy 150-155, 388-389) adds the admin-users routes and block/unblock before the users resource.
 */
Route::prefix('v1')->middleware(['auth:sanctum', 'throttle:admin', 'lang'])->group(function () {
    Route::get('me', [UserController::class, 'me']);
    Route::post('admin-users/add', [UserController::class, 'adminAddUsers']);
    Route::put('admin-users/update-activation', [UserController::class, 'adminUpdateActivationUsers']);
    Route::delete('admin-users/delete/{id}', [UserController::class, 'adminDeleteUsers']);
    Route::put('admin-users/restore/{id}', [UserController::class, 'adminRestoreUser']);
    Route::get('admin-users/trashed', [UserController::class, 'adminTrashedUsers']);
    Route::delete('admin-users/delete-forever/{id}', [UserController::class, 'adminDeleteUsersForever']);
    // Custom PATCH user actions MUST precede apiResource('users') so single-segment PATCHs are not captured by users/{user}.
    Route::patch('users/block-user', [UserController::class, 'banUser']);
    Route::patch('users/unblock-user', [UserController::class, 'activeUser']);
    Route::apiResource('users', UserController::class)->except(['store', 'destroy']);
});

// T4 (legacy Routes.php 109, 114): addresses, auth:sanctum + lang, throttle:authenticated per resource.
Route::prefix('v1')->middleware(['auth:sanctum', 'lang'])->group(function () {
    Route::apiResource('address', AddressController::class)->middleware('throttle:authenticated');
});
