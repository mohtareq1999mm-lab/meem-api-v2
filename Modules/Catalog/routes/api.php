<?php

use Illuminate\Support\Facades\Route;
use Modules\Catalog\Http\Controllers\AttributeController;
use Modules\Catalog\Http\Controllers\BrandController;
use Modules\Catalog\Http\Controllers\CategoryController;
use Modules\Catalog\Http\Controllers\General\BrandController as GeneralBrandController;
use Modules\Catalog\Http\Controllers\General\CategoryController as GeneralCategoryController;

/*
 * Parity port of legacy Rest/Routes.php lines 170-171 (brands), served under
 * /api/v1 inside the legacy admin group (auth:sanctum + throttle:admin + lang,
 * legacy line 137). Route names stay unprefixed (`brands.show`) because
 * BrandResource switches the name field shape on request()->routeIs('brands.show').
 *
 * Brands import/export (legacy lines 160-169) is K4 and lands later, before the
 * apiResource as legacy orders it.
 */
Route::prefix('v1')->middleware(['auth:sanctum', 'throttle:admin', 'lang'])->group(function () {
    // ======================== brands ========================/
    // Order matters: `brands/reorder` must precede the apiResource
    // `PUT brands/{brand}` route, exactly as in the legacy file.
    Route::put('brands/reorder', [BrandController::class, 'reorder'])->middleware('permission:update-brand');
    Route::apiResource('brands', BrandController::class)->middleware('permission:view-brands|view-brand|create-brand|update-brand|delete-brand|import-brand|export-brand');

    // ======================== categories ========================/
    // Legacy order: the import/export routes (K5) and the bulk-delete trio come
    // before the apiResource, exactly as in the legacy file.
    Route::put('categories/feature', [CategoryController::class, 'addOrRemoveCategoryFromFeature'])->middleware('permission:update-category');
    Route::post('categories/bulk-delete', [CategoryController::class, 'bulkDelete'])->name('admin.categories.bulk-delete')->middleware('permission:delete-category');
    Route::get('categories/bulk-delete/{id}', [CategoryController::class, 'bulkDeleteStatus'])->name('admin.categories.bulk-delete.status')->middleware('permission:delete-category');
    Route::post('categories/bulk-delete/{id}/cancel', [CategoryController::class, 'cancelBulkDelete'])->name('admin.categories.bulk-delete.cancel')->middleware('permission:delete-category');
    Route::apiResource('categories', CategoryController::class)->middleware('permission:view-categories|view-category|create-category|update-category|delete-category');

    // ======================== attributes ========================/
    // The commented-out `attribute-values` resource in the legacy file (line 205)
    // stays out, exactly as it is out there.
    Route::apiResource('attributes', AttributeController::class)->middleware('permission:view-attributes|create-attribute|update-attribute|delete-attribute');
});

/*
 * Storefront brand reads: legacy routes/api.php lines 72-73, inside the
 * `v1/general` group with the `api` + `throttle:public-api` middleware.
 * Line 74 (`brands-products`, K1 S3) is restored by K6b.
 */
Route::prefix('v1/general')->middleware(['api', 'throttle:public-api'])->group(function () {
    Route::get('categories', [GeneralCategoryController::class, 'index']);
    Route::get('categories/{slug}', [GeneralCategoryController::class, 'getCategoryBySlug']);
    Route::get('brands', [GeneralBrandController::class, 'index']);
    Route::get('brands/{slug}', [GeneralBrandController::class, 'getBrandBySlug']);
    Route::get('brands-products', [GeneralBrandController::class, 'getBrandsProductsByQtySet']);
});
