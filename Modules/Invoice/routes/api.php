<?php

declare(strict_types=1);

use App\Enums\Permission;
use Illuminate\Support\Facades\Route;
use Modules\Invoice\Http\Controllers\AdminInvoiceController;
use Modules\Invoice\Http\Controllers\CustomerInvoiceController;

/*
 * Invoice HTTP surface — parity port of legacy packages/marvel/src/Rest/Routes.php lines 501-513 (mounted at
 * api/v1, so the admin reads live at api/v1/invoices, not under /admin) and routes/api.php lines 332-348
 * (customer list/verify under api/v1/general and the two temporary-signed PDF routes).
 *
 * Verb, URL, param constraints and throttles are unchanged. The legacy constructor ->middleware() gates moved
 * to the route definitions.
 */
Route::prefix('v1/invoices')->middleware(['auth:sanctum', 'lang'])->group(function () {
    Route::get('/', [AdminInvoiceController::class, 'index'])
        ->middleware('permission:'.Permission::VIEW_INVOICES)
        ->name('api.invoices.index');
    Route::get('{uuid}/download', [CustomerInvoiceController::class, 'download'])
        ->whereUuid('uuid')
        ->middleware('throttle:30,1')
        ->name('api.invoices.download');
    Route::get('{uuid}/view', [CustomerInvoiceController::class, 'view'])
        ->whereUuid('uuid')
        ->middleware('throttle:30,1')
        ->name('api.invoices.view');
    Route::get('{id}', [AdminInvoiceController::class, 'show'])
        ->whereNumber('id')
        ->middleware('permission:'.Permission::VIEW_INVOICE)
        ->name('api.invoices.show');
    Route::get('verify/{uuid}', [CustomerInvoiceController::class, 'verify'])
        ->middleware('throttle:5,1')
        ->name('api.invoices.verify');
    Route::post('{id}/regenerate', [AdminInvoiceController::class, 'regenerate'])
        ->whereNumber('id')
        ->middleware('permission:'.Permission::REGENERATE_INVOICE)
        ->name('api.invoices.regenerate');
    Route::post('{id}/correct', [AdminInvoiceController::class, 'correct'])
        ->whereNumber('id')
        ->middleware('permission:'.Permission::CORRECT_INVOICE)
        ->name('api.invoices.correct');
    Route::post('{id}/cancel', [AdminInvoiceController::class, 'cancel'])
        ->whereNumber('id')
        ->middleware('permission:'.Permission::CANCEL_INVOICE)
        ->name('api.invoices.cancel');
    Route::post('{id}/debit-note', [AdminInvoiceController::class, 'issueDebitNote'])
        ->whereNumber('id')
        ->middleware('permission:'.Permission::ISSUE_DEBIT_NOTE)
        ->name('api.invoices.debit-note');
    Route::get('uuid/{uuid}', [AdminInvoiceController::class, 'showByUuid'])
        ->whereUuid('uuid')
        ->middleware('permission:'.Permission::VIEW_INVOICE)
        ->name('api.invoices.show-by-uuid');
});

Route::prefix('v1/general')->middleware(['api', 'auth:sanctum', 'throttle:authenticated'])->group(function () {
    Route::prefix('invoices')->group(function () {
        Route::get('my-invoices', [CustomerInvoiceController::class, 'myInvoices'])
            ->name('api.general.invoices.my');
        Route::get('verify/{uuid}', [CustomerInvoiceController::class, 'verify'])
            ->middleware('throttle:5,1')
            ->name('api.general.invoices.verify');
    });
});

// Customer invoice PDF VIEW/DOWNLOAD via temporary signed URLs (no Sanctum). Ownership is enforced when the
// URLs are generated; the signature is the authorization.
Route::prefix('v1/general/invoices')->middleware(['signed', 'throttle:30,1'])->group(function () {
    Route::get('view/{uuid}', [CustomerInvoiceController::class, 'viewByUuidSigned'])
        ->whereUuid('uuid')
        ->name('general.invoices.view');
    Route::get('download/{uuid}', [CustomerInvoiceController::class, 'downloadByUuidSigned'])
        ->whereUuid('uuid')
        ->name('general.invoices.download');
});
