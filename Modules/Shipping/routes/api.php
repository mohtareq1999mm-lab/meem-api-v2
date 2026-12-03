<?php

use Illuminate\Support\Facades\Route;
use Modules\Shipping\Http\Controllers\ShippingPriceController;

/*
 * Parity port of legacy Rest/Routes.php line 238 (shipping prices), served under
 * /api/v1 inside the legacy admin group (auth:sanctum + throttle:admin + lang,
 * legacy line 137). Route names stay unprefixed (`shipping-prices.show`, ...).
 *
 * Fast shipping settings (legacy lines 145-146) land in S2.
 */
Route::prefix('v1')->middleware(['auth:sanctum', 'throttle:admin', 'lang'])->group(function () {
    // ======================== shipping prices ========================/
    Route::apiResource('shipping-prices', ShippingPriceController::class)->middleware('permission:manage-shipping-prices');
});
