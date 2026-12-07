<?php

use Illuminate\Support\Facades\Route;
use Modules\Finance\Http\Controllers\Admin\Finance\CodSettlementController;

/*
 * B10 finance: COD settlement evidence reads and audited writes.
 * Legacy packages/marvel/src/Rest/Routes.php lines 747-761. No route here
 * moves money: import stores private evidence, manual match and closure write
 * settlement rows only, and acceptance is a review state.
 */
Route::prefix('v1/admin/cod-settlements')->middleware(['api', 'auth:sanctum', 'throttle:admin'])->group(function () {
    Route::get('statements', [CodSettlementController::class, 'index'])
        ->middleware('permission:cod-settlement.view')
        ->name('api.admin.cod-settlements.statements.index');
    Route::get('statements/{id}', [CodSettlementController::class, 'show'])
        ->whereNumber('id')
        ->middleware('permission:cod-settlement.view')
        ->name('api.admin.cod-settlements.statements.show');
    Route::post('statements/import', [CodSettlementController::class, 'import'])
        ->middleware('permission:cod-settlement.match')
        ->name('api.admin.cod-settlements.statements.import');
    Route::post('statements/{id}/lines/{lineId}/match', [CodSettlementController::class, 'manualMatch'])
        ->whereNumber(['id', 'lineId'])
        ->middleware('permission:cod-settlement.match')
        ->name('api.admin.cod-settlements.statements.lines.match');
    Route::post('statements/{id}/close', [CodSettlementController::class, 'close'])
        ->whereNumber('id')
        ->middleware('permission:cod-settlement.close')
        ->name('api.admin.cod-settlements.statements.close');
    Route::post('statements/{id}/accept', [CodSettlementController::class, 'accept'])
        ->whereNumber('id')
        ->middleware('permission:cod-settlement.accept')
        ->name('api.admin.cod-settlements.statements.accept');
    Route::post('statements/{id}/reject', [CodSettlementController::class, 'reject'])
        ->whereNumber('id')
        ->middleware('permission:cod-settlement.accept')
        ->name('api.admin.cod-settlements.statements.reject');
});
