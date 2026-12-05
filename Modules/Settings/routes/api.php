<?php

use Illuminate\Support\Facades\Route;
use Modules\Settings\Http\Controllers\General\SettingController as GeneralSettingController;
use Modules\Settings\Http\Controllers\SettingsController;

/*
 * ST1 settings: parity port of legacy Rest/Routes.php lines 139-140 (admin, inside the legacy group
 * auth:sanctum + throttle:admin + lang) and routes/api.php line 111 (storefront, named `settings.front`
 * because SettingResource switches to localized output on that route name).
 */
Route::prefix('v1')->middleware(['auth:sanctum', 'throttle:admin', 'lang'])->group(function () {
    Route::get('settings', [SettingsController::class, 'index'])->middleware('permission:view-settings|update-settings');
    Route::put('settings', [SettingsController::class, 'update'])->middleware('permission:update-settings');
});

Route::prefix('v1/general')->middleware(['api', 'throttle:public-api'])->group(function () {
    Route::get('settings', [GeneralSettingController::class, 'index'])->name('settings.front');
});
