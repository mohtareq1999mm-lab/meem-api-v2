<?php

use Illuminate\Support\Facades\Route;
use Modules\Cms\Http\Controllers\BannerController;
use Modules\Cms\Http\Controllers\General\BannerController as GeneralBannerController;

/*
 * M1 banners: parity port of legacy Rest/Routes.php lines 219-221 (admin) and
 * routes/api.php lines 76-77 (storefront). The admin group is the legacy one
 * (auth:sanctum + throttle:admin + lang). The two custom routes precede the
 * apiResource, exactly as in the legacy file.
 */
Route::prefix('v1')->middleware(['auth:sanctum', 'throttle:admin', 'lang'])->group(function () {
    // ==================================== banner ========================/
    Route::put('banner/change-status', [BannerController::class, 'changeStatus'])->middleware('permission:update-banners');
    Route::post('banner/reorder', [BannerController::class, 'reorder'])->middleware('permission:update-banners');
    Route::apiResource('banners', BannerController::class)->middleware('permission:view-banners|create-banners|update-banners|delete-banners');
});

/*
 * Storefront banner reads: legacy routes/api.php lines 76-77, inside the
 * `v1/general` group (`api` + `throttle:public-api`, no auth).
 */
Route::prefix('v1/general')->middleware(['api', 'throttle:public-api'])->group(function () {
    Route::get('banners', [GeneralBannerController::class, 'index']);
    Route::get('banners/{slug}', [GeneralBannerController::class, 'getBannerBySlug']);
});
