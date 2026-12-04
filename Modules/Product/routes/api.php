<?php

use Illuminate\Support\Facades\Route;
use Modules\Product\Http\Controllers\General\ProductController as GeneralProductController;
use Modules\Product\Http\Controllers\ProductController;

/*
 * Parity port of legacy Rest/Routes.php lines 260-261 and 275 (bulk-delete is POST) (admin products),
 * inside the legacy admin group (auth:sanctum + throttle:admin + lang, line 137).
 * Order matters: `products/bulk-delete` and `products/all` precede the apiResource,
 * as in the legacy file. Import/export (262-274) is K6c; digital (278-296) is K6d/K6e.
 */
Route::prefix('v1')->middleware(['auth:sanctum', 'throttle:admin', 'lang'])->group(function () {
    Route::post('products/bulk-delete', [ProductController::class, 'destroyBulk'])->middleware('permission:delete-all-products|delete-product');
    Route::delete('products/all', [ProductController::class, 'destroyAll'])->middleware('permission:delete-all-products');
    Route::apiResource('products', ProductController::class)->middleware('permission:view-products|view-product|create-product|update-product|delete-product');
});

/*
 * Storefront product reads: legacy routes/api.php lines 102-103, inside the `v1/general` group
 * with the `api` + `throttle:public-api` middleware. Neither route is named in legacy.
 */
Route::prefix('v1/general')->middleware(['api', 'throttle:public-api'])->group(function () {
    Route::get('products', [GeneralProductController::class, 'index']);
    Route::get('products/{slug}', [GeneralProductController::class, 'getProductBySlug']);
});
