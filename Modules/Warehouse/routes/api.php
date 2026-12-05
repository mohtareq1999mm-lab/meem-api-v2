<?php

use App\Enums\Permission;
use Illuminate\Support\Facades\Route;
use Modules\Warehouse\Http\Controllers\WarehouseController;

/*
 * B9a warehouses: legacy packages/marvel/src/Rest/Routes.php lines 578-596 (verbatim URLs, gates and names).
 * `permissions`, `dashboard` and `{id}/dashboard` are ported in B9b with the dashboard service.
 */
Route::prefix('v1/admin/warehouses')->middleware(['api', 'auth:sanctum', 'throttle:admin'])->group(function () {
    Route::get('/', [WarehouseController::class, 'index'])->middleware('permission:'.Permission::WAREHOUSES_INDEX)->name('api.admin.warehouses.index');
    Route::post('/', [WarehouseController::class, 'store'])->middleware('permission:'.Permission::WAREHOUSES_CREATE)->name('api.admin.warehouses.store');
    Route::get('{id}', [WarehouseController::class, 'show'])->whereNumber('id')->middleware('permission:'.Permission::WAREHOUSES_SHOW)->name('api.admin.warehouses.show');
    Route::put('{id}', [WarehouseController::class, 'update'])->whereNumber('id')->middleware('permission:'.Permission::WAREHOUSES_UPDATE)->name('api.admin.warehouses.update');
    Route::post('{id}/set-default', [WarehouseController::class, 'setDefault'])->whereNumber('id')->middleware('permission:'.Permission::WAREHOUSES_SET_DEFAULT)->name('api.admin.warehouses.set-default');
    Route::post('{id}/activate', [WarehouseController::class, 'activate'])->whereNumber('id')->middleware('permission:'.Permission::WAREHOUSES_ACTIVATE)->name('api.admin.warehouses.activate');
    Route::post('{id}/deactivate', [WarehouseController::class, 'deactivate'])->whereNumber('id')->middleware('permission:'.Permission::WAREHOUSES_DEACTIVATE)->name('api.admin.warehouses.deactivate');
    Route::delete('{id}', [WarehouseController::class, 'destroy'])->whereNumber('id')->middleware('permission:'.Permission::WAREHOUSES_DELETE)->name('api.admin.warehouses.destroy');
    Route::get('{id}/users', [WarehouseController::class, 'users'])->whereNumber('id')->middleware('permission:'.Permission::WAREHOUSES_USERS_VIEW)->name('api.admin.warehouses.users.index');
    Route::post('{id}/users', [WarehouseController::class, 'assignUsers'])->whereNumber('id')->middleware('permission:'.Permission::WAREHOUSES_USERS_ASSIGN)->name('api.admin.warehouses.users.assign');
    Route::delete('{id}/users', [WarehouseController::class, 'removeUsers'])->whereNumber('id')->middleware('permission:'.Permission::WAREHOUSES_USERS_REMOVE_BULK)->name('api.admin.warehouses.users.remove-bulk');
    Route::delete('{id}/users/{userId}', [WarehouseController::class, 'removeUser'])->whereNumber(['id', 'userId'])->middleware('permission:'.Permission::WAREHOUSES_USERS_REMOVE)->name('api.admin.warehouses.users.remove');
});
