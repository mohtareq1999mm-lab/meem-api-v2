<?php

use Illuminate\Support\Facades\Route;
use Modules\Marketing\Http\Controllers\General\PromotionController as GeneralPromotionController;
use Modules\Marketing\Http\Controllers\PromotionController;

/*
 * MK1 promotions: parity port of legacy Rest/Routes.php line 344 (admin) and
 * routes/api.php lines 87-88 (storefront). Admin group is the legacy one
 * (auth:sanctum + throttle:admin + lang); permissions are enforced in the controller constructor.
 */
Route::prefix('v1')->middleware(['auth:sanctum', 'throttle:admin', 'lang'])->group(function () {
    Route::apiResource('promotions', PromotionController::class);
});

Route::prefix('v1/general')->middleware(['api', 'throttle:public-api'])->group(function () {
    Route::get('promotions', [GeneralPromotionController::class, 'index']);
    Route::get('promotions/{slug}', [GeneralPromotionController::class, 'getPromotionBySlug']);
});
