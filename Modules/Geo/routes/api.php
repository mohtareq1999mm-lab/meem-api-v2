<?php

use App\Enums\Permission;
use Illuminate\Support\Facades\Route;
use Modules\Geo\Http\Controllers\CountryController;

/*
 * Parity port of legacy Rest/Routes.php lines 223-226 (countries), served under
 * /api/v1 inside the legacy admin group (auth:sanctum + throttle:admin + lang,
 * legacy line 137). Route names stay unprefixed (`countries.show`, ...) because
 * CountryResource/GovernorateResource/CityResource switch the name field shape on
 * request()->routeIs('countries.show') and friends.
 *
 * Governorate and city routes (legacy lines 228-235) land in G2 and G3.
 */
Route::prefix('v1')->middleware(['auth:sanctum', 'throttle:admin', 'lang'])->group(function () {
    // ======================== countries ========================/
    Route::apiResource('countries', CountryController::class)->middleware('permission:view-country|create-country|update-country|delete-country');
    Route::get('countries/{id}/governorates', [CountryController::class, 'governorates'])->middleware(['auth:sanctum', 'permission:view-country']);
    Route::post('countries/change-status', [CountryController::class, 'bulkStatus'])->middleware(['auth:sanctum', 'permission:'.Permission::UPDATE_COUNTRY]);
});
