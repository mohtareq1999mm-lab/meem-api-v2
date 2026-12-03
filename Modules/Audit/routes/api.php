<?php

use Illuminate\Support\Facades\Route;
use Modules\Audit\Http\Controllers\ActivityLogController;

/*
 * Parity port of legacy Rest/Routes.php line 143: GET logs/activity inside the admin group
 * (`auth:sanctum`, `throttle:admin`, `lang`, line 137) with `permission:view-activity-log`.
 * Served under /api/v1; the module provider adds the /api prefix.
 */
Route::prefix('v1')->middleware(['auth:sanctum', 'throttle:admin', 'lang'])->group(function () {
    Route::get('logs/activity', [ActivityLogController::class, 'index'])
        ->name('admin.activity-log.index')
        ->middleware('permission:view-activity-log');
});
