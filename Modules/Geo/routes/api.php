<?php

use App\Enums\Permission;
use Illuminate\Support\Facades\Route;
use Modules\Geo\Http\Controllers\CityController;
use Modules\Geo\Http\Controllers\CountryController;
use Modules\Geo\Http\Controllers\GeneralCityController;
use Modules\Geo\Http\Controllers\GeneralCountryController;
use Modules\Geo\Http\Controllers\GeneralGovernorateController;
use Modules\Geo\Http\Controllers\GovernorateController;

/*
 * Parity port of legacy Rest/Routes.php lines 223-226 (countries), served under
 * /api/v1 inside the legacy admin group (auth:sanctum + throttle:admin + lang,
 * legacy line 137). Route names stay unprefixed (`countries.show`, ...) because
 * CountryResource/GovernorateResource/CityResource switch the name field shape on
 * request()->routeIs('countries.show') and friends.
 *
 * Governorates: legacy lines 228-232 (G2). Cities: legacy lines 234-235 (G3).
 */
Route::prefix('v1')->middleware(['auth:sanctum', 'throttle:admin', 'lang'])->group(function () {
    // ======================== countries ========================/
    Route::apiResource('countries', CountryController::class)->middleware('permission:view-country|create-country|update-country|delete-country');
    Route::get('countries/{id}/governorates', [CountryController::class, 'governorates'])->middleware(['auth:sanctum', 'permission:view-country']);
    Route::post('countries/change-status', [CountryController::class, 'bulkStatus'])->middleware(['auth:sanctum', 'permission:'.Permission::UPDATE_COUNTRY]);

    // ======================== governorates ========================/
    // Order matters: `governorates/change-status` must precede the apiResource
    // `PUT governorates/{governorate}` route, exactly as in the legacy file.
    Route::put('governorates/change-status', [GovernorateController::class, 'bulkStatus'])->middleware(['auth:sanctum', 'permission:'.Permission::UPDATE_GOVERNORATE]);
    Route::put('governorates/{id}/fast-shipping', [GovernorateController::class, 'toggleFastShipping'])->middleware(['auth:sanctum', 'permission:'.Permission::UPDATE_GOVERNORATE]);
    Route::get('governorates/{id}/cities', [GovernorateController::class, 'cities'])->middleware(['auth:sanctum', 'permission:'.Permission::VIEW_GOVERNORATE]);
    Route::apiResource('governorates', GovernorateController::class)->middleware('permission:view-governorate|create-governorate|update-governorate|delete-governorate');

    // ======================== cities ========================/
    Route::apiResource('cities', CityController::class)->middleware('permission:view-city|create-city|update-city|delete-city');
});

/*
 * Storefront geo reads: legacy routes/api.php lines 115-122, inside the `v1/general`
 * group with the `api` + `throttle:public-api` middleware, no auth. The admin CRUD
 * above stays authenticated and permission-gated.
 */
Route::prefix('v1/general')->middleware(['api', 'throttle:public-api'])->group(function () {
    Route::get('governorates', [GeneralGovernorateController::class, 'index']);
    Route::get('governorates/{id}', [GeneralGovernorateController::class, 'show'])->whereNumber('id');
    Route::get('countries', [GeneralCountryController::class, 'index']);
    Route::get('countries/{id}', [GeneralCountryController::class, 'show'])->whereNumber('id');
    Route::get('cities', [GeneralCityController::class, 'index']);
    Route::get('cities/{id}', [GeneralCityController::class, 'show'])->whereNumber('id');
});
