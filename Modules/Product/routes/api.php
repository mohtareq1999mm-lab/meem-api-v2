<?php

use Illuminate\Support\Facades\Route;
use Modules\Product\Http\Controllers\General\ProductController as GeneralProductController;
use Modules\Product\Http\Controllers\ProductController;
use Modules\Product\Http\Controllers\ProductExportController;

/*
 * Parity port of legacy Rest/Routes.php lines 260-261 and 275 (bulk-delete is POST) (admin products),
 * inside the legacy admin group (auth:sanctum + throttle:admin + lang, line 137).
 * Order matters: `products/bulk-delete` and `products/all` precede the apiResource,
 * as in the legacy file. Products export (263-267) is here; products import (268-274) is K6c2;
 * digital (278-296) is K6d/K6e.
 */
Route::prefix('v1')->middleware(['auth:sanctum', 'throttle:admin', 'lang'])->group(function () {
    Route::post('products/bulk-delete', [ProductController::class, 'destroyBulk'])->middleware('permission:delete-all-products|delete-product');
    Route::delete('products/all', [ProductController::class, 'destroyAll'])->middleware('permission:delete-all-products');
    // Products export (K6c): legacy Rest/Routes.php lines 263-267. The named
    // export routes precede the apiResource so products/{product} never
    // swallows them. Legacy gated all five methods on export-product from the
    // controller constructor (deviation S26: the gate lives on the routes).
    Route::get('products/export', [ProductExportController::class, 'export'])->name('admin.products.export')->middleware('permission:export-product');
    Route::post('products/export', [ProductExportController::class, 'export'])->name('admin.products.export.post')->middleware('permission:export-product');
    Route::get('products/export/{id}', [ProductExportController::class, 'status'])->whereNumber('id')->name('admin.products.export.status')->middleware('permission:export-product');
    Route::get('products/export/{id}/download', [ProductExportController::class, 'download'])->whereNumber('id')->name('admin.products.export.download')->middleware('permission:export-product');
    Route::post('products/export/{id}/cancel', [ProductExportController::class, 'cancel'])->whereNumber('id')->name('admin.products.export.cancel')->middleware('permission:export-product');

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
