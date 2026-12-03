<?php

use Illuminate\Support\Facades\Route;
use Modules\Catalog\Http\Controllers\BrandController;
use Modules\Catalog\Http\Controllers\General\BrandController as GeneralBrandController;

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
});

/*
 * Storefront brand reads: legacy routes/api.php lines 72-73, inside the
 * `v1/general` group with the `api` + `throttle:public-api` middleware.
 * Line 74 (`brands-products`) is products-only and lands with K6 (deviation S3
 * in docs/specs/catalog/tickets/K1-brands.md).
 */
Route::prefix('v1/general')->middleware(['api', 'throttle:public-api'])->group(function () {
    Route::get('brands', [GeneralBrandController::class, 'index']);
    Route::get('brands/{slug}', [GeneralBrandController::class, 'getBrandBySlug']);
});
