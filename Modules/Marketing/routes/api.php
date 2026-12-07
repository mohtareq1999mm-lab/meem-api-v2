<?php

use App\Enums\Permission as P;
use Illuminate\Support\Facades\Route;
use Modules\Marketing\Http\Controllers\Admin\GoogleAdsController;
use Modules\Marketing\Http\Controllers\CouponAssignmentController;
use Modules\Marketing\Http\Controllers\CouponConfigurationController;
use Modules\Marketing\Http\Controllers\CouponController;
use Modules\Marketing\Http\Controllers\CouponRulesController;
use Modules\Marketing\Http\Controllers\CouponTargetingController;
use Modules\Marketing\Http\Controllers\FlashSaleController;
use Modules\Marketing\Http\Controllers\General\CouponController as GeneralCouponController;
use Modules\Marketing\Http\Controllers\General\FlashSaleController as GeneralFlashSaleController;
use Modules\Marketing\Http\Controllers\General\PromotionController as GeneralPromotionController;
use Modules\Marketing\Http\Controllers\PromotionController;
use Modules\Marketing\Http\Controllers\WishlistController;

/*
 * MK1 promotions: parity port of legacy Rest/Routes.php line 344 (admin) and
 * routes/api.php lines 87-88 (storefront). Admin group is the legacy one
 * (auth:sanctum + throttle:admin + lang); permissions are enforced in the controller constructor.
 */
Route::prefix('v1')->middleware(['auth:sanctum', 'throttle:admin', 'lang'])->group(function () {
    Route::apiResource('promotions', PromotionController::class);

    // B2a/B2b coupons: legacy Rest/Routes.php lines 307-333.
    Route::prefix('coupons/{coupon}')->group(function () {
        Route::get('assignments', [CouponAssignmentController::class, 'index'])->middleware('permission:view-coupon-assignments');
        Route::post('assignments', [CouponAssignmentController::class, 'store'])->middleware('permission:create-coupon-assignment');
        Route::get('assignments/{assignment}', [CouponAssignmentController::class, 'show'])->middleware('permission:view-coupon-assignments');
        Route::put('assignments/{assignment}', [CouponAssignmentController::class, 'update'])->middleware('permission:update-coupon-assignment');
        Route::delete('assignments/{assignment}', [CouponAssignmentController::class, 'destroy'])->middleware('permission:delete-coupon-assignment');
    });
    // Static rule-catalog route MUST precede apiResource('coupons') so GET coupons/rules is not
    // captured by coupons/{coupon} (show).
    Route::get('coupons/rules', [CouponRulesController::class, 'show'])->name('api.admin.coupons.rules');
    Route::apiResource('coupons', CouponController::class);
    Route::prefix('coupons')->group(function () {
        Route::post('validate-configuration', [CouponConfigurationController::class, 'validateConfiguration'])->name('api.admin.coupons.validate-config')->middleware('permission:'.P::COUPONS_VALIDATE_CONFIG);
        Route::get('{id}/usage-info', [CouponConfigurationController::class, 'getUsageInfo'])->whereNumber('id')->name('api.admin.coupons.usage-info')->middleware('permission:'.P::COUPONS_USAGE_INFO);
        Route::post('{id}/suggest-fix', [CouponConfigurationController::class, 'suggestFix'])->whereNumber('id')->name('api.admin.coupons.suggest-fix')->middleware('permission:'.P::COUPONS_SUGGEST_FIX);
        Route::get('{id}/targeting', [CouponTargetingController::class, 'show'])->whereNumber('id')->name('api.admin.coupons.targeting.show')->middleware('permission:'.P::COUPONS_TARGETING_SHOW);
        Route::put('{id}/targeting', [CouponTargetingController::class, 'upsert'])->whereNumber('id')->name('api.admin.coupons.targeting.upsert')->middleware('permission:'.P::COUPONS_TARGETING_UPDATE);
        Route::delete('{id}/targeting', [CouponTargetingController::class, 'destroy'])->whereNumber('id')->name('api.admin.coupons.targeting.destroy')->middleware('permission:'.P::COUPONS_TARGETING_DELETE);
    });

    // B3 wishlists: legacy Rest/Routes.php lines 334-342 (DELETE wishlists/{id} is the owner-scoped removal by product id).
    Route::patch('wishlists/toggle', [WishlistController::class, 'toggle']);
    Route::apiResource('wishlists', WishlistController::class)->only(['index', 'store']);
    Route::get('wishlists/in_wishlist/{product_id}', [WishlistController::class, 'in_wishlist']);
    Route::delete('wishlists/{id}', [WishlistController::class, 'destroy']);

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

    // B2c storefront coupons: legacy routes/api.php line 90 (public listing).
    Route::get('coupons', [GeneralCouponController::class, 'index']);
});

/*
 * B2c storefront coupons (customer side): legacy routes/api.php lines 269-272,
 * inside the v1/general authenticated group (api + auth:sanctum +
 * throttle:authenticated, legacy line 267).
 */
Route::prefix('v1/general')->middleware(['api', 'auth:sanctum', 'throttle:authenticated'])->group(function () {
    Route::get('coupons/mine', [GeneralCouponController::class, 'myCoupons']);
    Route::get('coupons/available', [GeneralCouponController::class, 'available']);
    Route::post('coupons/apply', [GeneralCouponController::class, 'applyCoupon']);
    Route::post('coupons/{id}/claim', [GeneralCouponController::class, 'claim'])->whereNumber('id');
});

/*
 * B5 product google-ads: legacy routes/api.php lines 393-403 (its own
 * api + auth:sanctum + throttle:admin group, no permission middleware and no
 * lang middleware, exactly as legacy wrote it).
 */
Route::prefix('v1')->middleware(['api', 'auth:sanctum', 'throttle:admin'])->group(function () {
    Route::get('products/{product}/google-ads', [GoogleAdsController::class, 'index'])
        ->whereNumber('product')
        ->name('api.admin.products.google-ads.index');
    Route::post('products/{product}/google-ads', [GoogleAdsController::class, 'store'])
        ->whereNumber('product')
        ->name('api.admin.products.google-ads.store');
    Route::patch('google-ads/{adCampaign}/toggle', [GoogleAdsController::class, 'toggleStatus'])
        ->whereNumber('adCampaign')
        ->name('api.admin.google-ads.toggle');
});
