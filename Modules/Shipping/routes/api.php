<?php

use Illuminate\Support\Facades\Route;
use Modules\Shipping\Http\Controllers\FastShippingController;
use Modules\Shipping\Http\Controllers\GeneralFastShippingController;
use Modules\Shipping\Http\Controllers\ShippingPriceController;

/*
 * Parity port of legacy Rest/Routes.php line 238 (shipping prices), served under
 * /api/v1 inside the legacy admin group (auth:sanctum + throttle:admin + lang,
 * legacy line 137). Route names stay unprefixed (`shipping-prices.show`, ...).
 *
 * Fast shipping settings: legacy lines 145-146, no route-level middleware (the
 * controller gates each method on its own permission, as legacy does).
 */
Route::prefix('v1')->middleware(['auth:sanctum', 'throttle:admin', 'lang'])->group(function () {
    // ======================== shipping prices ========================/
    Route::apiResource('shipping-prices', ShippingPriceController::class)->middleware('permission:manage-shipping-prices');

    // ======================== fast shipping settings ========================/
    Route::get('fast-shipping/settings', [FastShippingController::class, 'getSettings']);
    Route::put('fast-shipping/settings', [FastShippingController::class, 'updateSettings']);
});

/*
 * Storefront fast-shipping availability probe: legacy routes/api.php line 127, inside
 * the `v1/general` group with the `api` + `throttle:public-api` middleware, no auth.
 * `POST general/fast-shipping/checkout` (legacy line 285) is not part of this ticket:
 * it needs cart, orders and the payment checkout handler.
 */
Route::prefix('v1/general')->middleware(['api', 'throttle:public-api'])->group(function () {
    Route::get('fast-shipping/status', [GeneralFastShippingController::class, 'status']);
});
