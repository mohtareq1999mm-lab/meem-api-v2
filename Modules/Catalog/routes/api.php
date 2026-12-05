<?php

use Illuminate\Support\Facades\Route;
use Modules\Catalog\Http\Controllers\AttributeController;
use Modules\Catalog\Http\Controllers\BrandController;
use Modules\Catalog\Http\Controllers\BrandExportController;
use Modules\Catalog\Http\Controllers\BrandImportController;
use Modules\Catalog\Http\Controllers\CategoryController;
use Modules\Catalog\Http\Controllers\CategoryExportController;
use Modules\Catalog\Http\Controllers\CategoryImportController;
use Modules\Catalog\Http\Controllers\General\BrandController as GeneralBrandController;
use Modules\Catalog\Http\Controllers\General\CategoryController as GeneralCategoryController;
use Modules\Catalog\Http\Controllers\General\TagController as GeneralTagController;
use Modules\Catalog\Http\Controllers\TagController;

/*
 * Parity port of legacy Rest/Routes.php lines 170-171 (brands), served under
 * /api/v1 inside the legacy admin group (auth:sanctum + throttle:admin + lang,
 * legacy line 137). Route names stay unprefixed (`brands.show`) because
 * BrandResource switches the name field shape on request()->routeIs('brands.show').
 *
 * Brands import/export (legacy lines 160-169) is K4; the import half (160-164) and the export half
 * (165-169) are both here.
 */
Route::prefix('v1')->middleware(['auth:sanctum', 'throttle:admin', 'lang'])->group(function () {
    // ======================== brands ========================/
    // Brands import (K4, import half): legacy Rest/Routes.php lines 160-164, before the export block
    // and the apiResource so `brands/import` is not swallowed by `brands/{brand}`. The legacy
    // controller constructor gated every method on import-brand; the routes carry it.
    Route::post('brands/import', [BrandImportController::class, 'import'])->name('admin.brands.import')->middleware('permission:import-brand');
    Route::get('brands/import/sample', [BrandImportController::class, 'downloadSample'])->name('admin.brands.import.sample')->middleware('permission:import-brand');
    Route::get('brands/import/{id}', [BrandImportController::class, 'status'])->whereNumber('id')->name('admin.brands.import.status')->middleware('permission:import-brand');
    Route::post('brands/import/{id}/cancel', [BrandImportController::class, 'cancel'])->whereNumber('id')->name('admin.brands.import.cancel')->middleware('permission:import-brand');
    Route::get('brands/import/{id}/download-errors', [BrandImportController::class, 'downloadErrors'])->whereNumber('id')->name('admin.brands.import.download-errors')->middleware('permission:import-brand');

    // Brands export (K4, export half): legacy Rest/Routes.php lines 165-169, before the
    // apiResource so `brands/export` is not swallowed by `brands/{brand}`. The legacy
    // controller constructor gated every method on export-brand; the routes carry it.
    Route::get('brands/export', [BrandExportController::class, 'export'])->name('admin.brands.export')->middleware('permission:export-brand');
    Route::post('brands/export', [BrandExportController::class, 'export'])->name('admin.brands.export.post')->middleware('permission:export-brand');
    Route::get('brands/export/{id}', [BrandExportController::class, 'status'])->whereNumber('id')->name('admin.brands.export.status')->middleware('permission:export-brand');
    Route::get('brands/export/{id}/download', [BrandExportController::class, 'download'])->whereNumber('id')->name('admin.brands.export.download')->middleware('permission:export-brand');
    Route::post('brands/export/{id}/cancel', [BrandExportController::class, 'cancel'])->whereNumber('id')->name('admin.brands.export.cancel')->middleware('permission:export-brand');

    // Order matters: `brands/reorder` must precede the apiResource
    // `PUT brands/{brand}` route, exactly as in the legacy file.
    Route::put('brands/reorder', [BrandController::class, 'reorder'])->middleware('permission:update-brand');
    Route::apiResource('brands', BrandController::class)->middleware('permission:view-brands|view-brand|create-brand|update-brand|delete-brand|import-brand|export-brand');

    // ======================== categories ========================/
    // Legacy order: the import/export routes (K5) and the bulk-delete trio come
    // before the apiResource, exactly as in the legacy file.
    Route::put('categories/feature', [CategoryController::class, 'addOrRemoveCategoryFromFeature'])->middleware('permission:update-category');

    // Custom import/export routes MUST precede apiResource('categories') so
    // single-segment GETs (e.g. /categories/export) are not captured by categories/{category}.
    // Legacy packages/marvel/src/Rest/Routes.php lines 172-176.
    Route::post('categories/import', [CategoryImportController::class, 'import'])->name('admin.categories.import')->middleware('permission:import-category');
    Route::get('categories/import/sample', [CategoryImportController::class, 'downloadSample'])->name('admin.categories.import.sample')->middleware('permission:import-category');
    Route::get('categories/import/{id}', [CategoryImportController::class, 'status'])->whereNumber('id')->name('admin.categories.import.status')->middleware('permission:import-category');
    Route::post('categories/import/{id}/cancel', [CategoryImportController::class, 'cancel'])->whereNumber('id')->name('admin.categories.import.cancel')->middleware('permission:import-category');
    Route::get('categories/import/{id}/download-errors', [CategoryImportController::class, 'downloadErrors'])->whereNumber('id')->name('admin.categories.import.download-errors')->middleware('permission:import-category');

    // Legacy packages/marvel/src/Rest/Routes.php lines 177-180. The legacy file has no
    // POST categories/export (unlike brands), so neither does this one.
    Route::get('categories/export', [CategoryExportController::class, 'export'])->name('admin.categories.export')->middleware('permission:export-category');
    Route::get('categories/export/{id}', [CategoryExportController::class, 'status'])->whereNumber('id')->name('admin.categories.export.status')->middleware('permission:export-category');
    Route::get('categories/export/{id}/download', [CategoryExportController::class, 'download'])->whereNumber('id')->name('admin.categories.export.download')->middleware('permission:export-category');
    Route::post('categories/export/{id}/cancel', [CategoryExportController::class, 'cancel'])->whereNumber('id')->name('admin.categories.export.cancel')->middleware('permission:export-category');
    Route::post('categories/bulk-delete', [CategoryController::class, 'bulkDelete'])->name('admin.categories.bulk-delete')->middleware('permission:delete-category');
    Route::get('categories/bulk-delete/{id}', [CategoryController::class, 'bulkDeleteStatus'])->name('admin.categories.bulk-delete.status')->middleware('permission:delete-category');
    Route::post('categories/bulk-delete/{id}/cancel', [CategoryController::class, 'cancelBulkDelete'])->name('admin.categories.bulk-delete.cancel')->middleware('permission:delete-category');
    Route::apiResource('categories', CategoryController::class)->middleware('permission:view-categories|view-category|create-category|update-category|delete-category');

    // ======================== attributes ========================/
    // The commented-out `attribute-values` resource in the legacy file (line 205)
    // stays out, exactly as it is out there.
    // ======================== tags (K8) ========================/
    // Legacy Rest/Routes.php line 347. Unprefixed names keep `tags.show` for TagResource.
    Route::apiResource('tags', TagController::class);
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
    // K8: legacy routes/api.php lines 84-85.
    Route::get('tags', [GeneralTagController::class, 'index']);
    Route::get('tags/{slug}', [GeneralTagController::class, 'show']);
});
