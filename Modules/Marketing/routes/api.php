<?php

use Illuminate\Support\Facades\Route;
use Modules\Marketing\Http\Controllers\CouponController;
use Modules\Marketing\Http\Controllers\FlashSaleController;
use Modules\Marketing\Http\Controllers\General\FlashSaleController as GeneralFlashSaleController;
use Modules\Marketing\Http\Controllers\General\PromotionController as GeneralPromotionController;
use Modules\Marketing\Http\Controllers\PromotionController;

/*
 * MK1 promotions: parity port of legacy Rest/Routes.php line 344 (admin) and
 * routes/api.php lines 87-88 (storefront). Admin group is the legacy one
 * (auth:sanctum + throttle:admin + lang); permissions are enforced in the controller constructor.
 */
Route::prefix('v1')->middleware(['auth:sanctum', 'throttle:admin', 'lang'])->group(function () {
    Route::apiResource('promotions', PromotionController::class);

    // B2a coupons: legacy Rest/Routes.php line 320 (apiResource; sub-routes land in B2b/B2c).
    Route::apiResource('coupons', CouponController::class);

    // B1 flash sale: legacy Rest/Routes.php lines 298-302.
    Route::put('flash-sale/reorder', [FlashSaleController::class, 'reorder'])->middleware('permission:update-flash-sale');
    Route::apiResource('flash-sale', FlashSaleController::class)->middleware('permission:view-flash-sale|create-flash-sale|update-flash-sale|delete-flash-sale');
    Route::get('product-flash-sale-info', [FlashSaleController::class, 'getFlashSaleInfoByProductID'])->middleware('permission:view-flash-sale|view-products');
});

Route::prefix('v1/general')->middleware(['api', 'throttle:public-api'])->group(function () {
    Route::get('promotions', [GeneralPromotionController::class, 'index']);
    Route::get('promotions/{slug}', [GeneralPromotionController::class, 'getPromotionBySlug']);

    // B1 flash sale: legacy routes/api.php lines 104-109.
    Route::get('flash-sales', [GeneralFlashSaleController::class, 'index']);
    Route::get('flash-sales/{slug}', [GeneralFlashSaleController::class, 'getFlashSaleBySlug']);
    Route::get('flash-sale-products', [GeneralFlashSaleController::class, 'getFlashSalesAndHereProductsByQtySet']);
    Route::get('flash-sale-products-ending-this-week', [GeneralFlashSaleController::class, 'getFlashSaleProductsEndingThisWeek']);
    Route::get('flash-sale-products-ending-today', [GeneralFlashSaleController::class, 'getFlashSaleProductsEndingToday']);
});
