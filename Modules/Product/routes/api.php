<?php

use Illuminate\Support\Facades\Route;
use Modules\Product\Http\Controllers\DigitalAssetController;
use Modules\Product\Http\Controllers\DigitalEntitlementController;
use Modules\Product\Http\Controllers\General\ProductController as GeneralProductController;
use Modules\Product\Http\Controllers\ProductController;
use Modules\Product\Http\Controllers\ProductExportController;
use Modules\Product\Http\Controllers\ProductImportController;
use Modules\Product\Http\Controllers\ProductTypeController;
use Modules\Product\Http\Controllers\ReviewController;

/*
 * Parity port of legacy Rest/Routes.php lines 260-261 and 275 (bulk-delete is POST) (admin products),
 * inside the legacy admin group (auth:sanctum + throttle:admin + lang, line 137).
 * Order matters: `products/bulk-delete` and `products/all` precede the apiResource,
 * as in the legacy file. Products export (263-267) is here; products import (268-274) is K6c2;
 * digital assets (277-289) are K6d; digital entitlements (291-296) are K6e.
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

    // Products import (K6c2): legacy Rest/Routes.php lines 262 and 268-274.
    // S35: the import-product gate lives on the routes instead of the legacy
    // controller constructor, the same v2 convention as the export block above;
    // the sample route is gated too because the legacy constructor applied the
    // permission to every method.
    Route::get('products/import/sample', [ProductImportController::class, 'downloadSample'])->name('admin.products.import.sample')->middleware('permission:import-product');
    Route::post('products/import', [ProductImportController::class, 'import'])->name('admin.products.import')->middleware('permission:import-product');
    Route::get('products/import/{id}', [ProductImportController::class, 'status'])->whereNumber('id')->name('admin.products.import.status')->middleware('permission:import-product');
    Route::post('products/import/{id}/cancel', [ProductImportController::class, 'cancel'])->whereNumber('id')->name('admin.products.import.cancel')->middleware('permission:import-product');
    Route::post('products/import/{id}/retry', [ProductImportController::class, 'retry'])->whereNumber('id')->name('admin.products.import.retry')->middleware('permission:import-product');
    Route::get('products/import/{id}/download-errors', [ProductImportController::class, 'downloadErrors'])->whereNumber('id')->name('admin.products.import.download-errors')->middleware('permission:import-product');

    Route::apiResource('products', ProductController::class)->middleware('permission:view-products|view-product|create-product|update-product|delete-product');

    // Digital assets (K6d): legacy Rest/Routes.php lines 277-289, verbatim gates,
    // names and whereUuid/whereNumber constraints. License provisioning is
    // governed solely by manage-digital-licenses, as in legacy.
    Route::get('products/{product}/digital-assets', [DigitalAssetController::class, 'index'])->whereNumber('product')->middleware('permission:view-products');
    Route::post('products/{product}/digital-assets', [DigitalAssetController::class, 'store'])->whereNumber('product')->name('admin.products.digital-assets.store')->middleware('permission:create-product');
    Route::get('digital-assets/{uuid}', [DigitalAssetController::class, 'show'])->whereUuid('uuid')->name('admin.digital-assets.show')->middleware('permission:view-products');
    Route::put('digital-assets/{uuid}', [DigitalAssetController::class, 'update'])->whereUuid('uuid')->name('admin.digital-assets.update')->middleware('permission:update-product');
    Route::delete('digital-assets/{uuid}', [DigitalAssetController::class, 'destroy'])->whereUuid('uuid')->name('admin.digital-assets.destroy')->middleware('permission:delete-product');
    Route::post('digital-assets/{uuid}/replace', [DigitalAssetController::class, 'replace'])->whereUuid('uuid')->name('admin.digital-assets.replace')->middleware('permission:update-product');
    Route::post('digital-assets/{uuid}/license-keys', [DigitalAssetController::class, 'storeLicenseKeys'])->whereUuid('uuid')->name('admin.digital-assets.license-keys.store')->middleware('permission:manage-digital-licenses');

    // Digital entitlements (K6e): legacy Rest/Routes.php lines 291-296, verbatim gates, names and
    // whereUuid constraints. All five are gated on manage-digital-access; the controller keeps the
    // legacy constructor middleware, so index/show also require view-orders.
    Route::get('digital-entitlements', [DigitalEntitlementController::class, 'index'])->name('admin.digital-entitlements.index')->middleware('permission:manage-digital-access');
    Route::get('digital-entitlements/{uuid}', [DigitalEntitlementController::class, 'show'])->whereUuid('uuid')->name('admin.digital-entitlements.show')->middleware('permission:manage-digital-access');
    Route::patch('digital-entitlements/{uuid}/limit', [DigitalEntitlementController::class, 'setLimit'])->whereUuid('uuid')->name('admin.digital-entitlements.limit')->middleware('permission:manage-digital-access');
    Route::post('digital-entitlements/{uuid}/revoke', [DigitalEntitlementController::class, 'revoke'])->whereUuid('uuid')->name('admin.digital-entitlements.revoke')->middleware('permission:manage-digital-access');
    Route::post('digital-entitlements/{uuid}/restore', [DigitalEntitlementController::class, 'restore'])->whereUuid('uuid')->name('admin.digital-entitlements.restore')->middleware('permission:manage-digital-access');

    // B4 reviews: legacy Rest/Routes.php lines 240-243.
    Route::patch('reviews/{id}/toggle-approve', [ReviewController::class, 'toggleApproveReview'])->middleware('permission:approve-reviews');
    Route::apiResource('reviews', ReviewController::class)->middleware('permission:view-contacts|update-contact|delete-contact|approve-reviews|delete-reviews')->except(['store', 'update']);

    // K9 product-type: legacy Rest/Routes.php lines 395-414, no extra permission gate.
    Route::get('product-type', ProductTypeController::class);
});

/*
 * Storefront product reads: legacy routes/api.php lines 102-103, inside the `v1/general` group
 * with the `api` + `throttle:public-api` middleware. Neither route is named in legacy.
 */
Route::prefix('v1/general')->middleware(['api', 'throttle:public-api'])->group(function () {
    Route::get('products', [GeneralProductController::class, 'index']);
    Route::get('products/{slug}', [GeneralProductController::class, 'getProductBySlug']);
});

/*
 * B4 storefront product reviews: legacy routes/api.php lines 325-326, in the authenticated customer group
 * (api + auth:sanctum + throttle:authenticated, line 267) under the v1/general prefix.
 */
Route::prefix('v1/general')->middleware(['api', 'auth:sanctum', 'throttle:authenticated'])->group(function () {
    Route::post('products/{id}/reviews', [GeneralProductController::class, 'addProductReview']);
    Route::put('products/reviews/{id}', [GeneralProductController::class, 'updateProductReview']);
});
