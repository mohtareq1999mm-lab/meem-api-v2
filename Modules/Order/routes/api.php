<?php

use Illuminate\Support\Facades\Route;
use Modules\Order\Http\Controllers\CartController;

/*
 * B8a cart: legacy packages/marvel/src/Rest/Routes.php lines 418-427 (verbatim URLs, middleware and verbs).
 * The legacy `throttle:cart` limiter (20/min per user or IP) is registered in AppServiceProvider with the
 * same parameters; `lang` is the shared locale middleware.
 */
Route::prefix('v1')->middleware(['auth:sanctum', 'throttle:cart', 'lang'])->group(function () {
    Route::get('cart', [CartController::class, 'index']);
    Route::post('cart', [CartController::class, 'store']);
    Route::get('cart/{id}', [CartController::class, 'show'])->whereNumber('id');
    Route::post('cart/bulk-items', [CartController::class, 'pluckItemsToCart']);
    Route::put('cart/update-item', [CartController::class, 'update']);
    Route::delete('cart/delete-item/{itemId}', [CartController::class, 'deleteItemFromCart']);
    Route::delete('cart/delete-items', [CartController::class, 'destroy']);
});
