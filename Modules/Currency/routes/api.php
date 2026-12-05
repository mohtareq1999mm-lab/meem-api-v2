<?php

use App\Enums\Permission;
use Illuminate\Support\Facades\Route;
use Modules\Currency\Http\Controllers\CurrencyController;
use Modules\Currency\Http\Controllers\CurrencyRateController;
use Modules\Currency\Http\Controllers\GeneralCurrencyController;

/*
 * Parity port of legacy Rest/Routes.php lines 250-254 (currencies), served under
 * /api/v1 inside the legacy admin group (auth:sanctum + throttle:admin + lang,
 * legacy line 137).
 *
 * Order matters: the three explicit actions precede the apiResource so that
 * `POST currencies/{id}/set-base` and friends are not shadowed, exactly as in
 * the legacy file. Route names stay unprefixed (`currencies.show`, ...) because
 * CurrencyResource switches the name field shape on the route name.
 *
 * Currency rates are the parity port of legacy lines 256-257.
 */
Route::prefix('v1')->middleware(['auth:sanctum', 'throttle:admin', 'lang'])->group(function () {
    // ======================== currencies ========================/
    Route::post('currencies/{id}/set-base', [CurrencyController::class, 'setBase'])->whereNumber('id')->middleware('permission:set-base-currency');
    Route::post('currencies/{id}/set-catalog', [CurrencyController::class, 'setCatalog'])->whereNumber('id')->middleware('permission:set-catalog-currency');
    Route::patch('currencies/{id}/rate-mode', [CurrencyController::class, 'setRateMode'])->whereNumber('id')->middleware('permission:'.Permission::UPDATE_CURRENCY);
    Route::apiResource('currencies', CurrencyController::class)->whereNumber('currency')->middleware('permission:view-currencies|create-currency|update-currency|delete-currency');

    // ======================== currency rates ========================/
    Route::apiResource('currency-rates', CurrencyRateController::class)->whereNumber('currency_rate')->middleware('permission:view-exchange-rates|create-exchange-rate|update-exchange-rate|delete-exchange-rate');
});

/*
 * Storefront currency selection: legacy routes/api.php line 132, inside the
 * `v1/general` group with the `api` + `throttle:public-api` middleware, no auth.
 * A signed-in caller stores the choice; a guest only gets the currency back.
 * The adjacent storefront read (`GET general/currencies`, legacy line 131) is not
 * part of this ticket and stays unported (see docs/specs/PARITY-REVIEW.md).
 */
Route::prefix('v1/general')->middleware(['api', 'throttle:public-api'])->group(function () {
    Route::post('currencies/select', [GeneralCurrencyController::class, 'select']);
});
