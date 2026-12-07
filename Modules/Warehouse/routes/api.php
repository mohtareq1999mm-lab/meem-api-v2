<?php

use App\Enums\Permission;
use Illuminate\Support\Facades\Route;
use Modules\Warehouse\Http\Controllers\BarcodeScanController;
use Modules\Warehouse\Http\Controllers\BatchController;
use Modules\Warehouse\Http\Controllers\FulfillmentController;
use Modules\Warehouse\Http\Controllers\InventoryController;
use Modules\Warehouse\Http\Controllers\LocationController;
use Modules\Warehouse\Http\Controllers\PackageController;
use Modules\Warehouse\Http\Controllers\PackingController;
use Modules\Warehouse\Http\Controllers\PackingStationController;
use Modules\Warehouse\Http\Controllers\PickingController;
use Modules\Warehouse\Http\Controllers\ShipmentController;
use Modules\Warehouse\Http\Controllers\ShippingProviderOverrideController;
use Modules\Warehouse\Http\Controllers\WarehouseController;
use Modules\Warehouse\Http\Controllers\WarehouseWorkflowController;
use Modules\Warehouse\Http\Controllers\WarehouseWorkflowSwitchController;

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

/*
 * B9b locations: legacy packages/marvel/src/Rest/Routes.php lines 597-607 (verbatim URLs, gates and names).
 */
Route::prefix('v1/admin/locations')->middleware(['api', 'auth:sanctum', 'throttle:admin'])->group(function () {
    Route::get('/', [LocationController::class, 'index'])->middleware('permission:'.Permission::LOCATIONS_INDEX)->name('api.admin.locations.index');
    Route::post('/', [LocationController::class, 'store'])->middleware('permission:'.Permission::LOCATIONS_CREATE)->name('api.admin.locations.store');
    Route::post('check-occupancy', [LocationController::class, 'checkOccupancy'])->middleware('permission:'.Permission::LOCATIONS_CHECK_OCCUPANCY)->name('api.admin.locations.check-occupancy');
    Route::get('{id}', [LocationController::class, 'show'])->whereNumber('id')->middleware('permission:'.Permission::LOCATIONS_SHOW)->name('api.admin.locations.show');
    Route::put('{id}', [LocationController::class, 'update'])->whereNumber('id')->middleware('permission:'.Permission::LOCATIONS_UPDATE)->name('api.admin.locations.update');
    Route::post('{id}/activate', [LocationController::class, 'activate'])->whereNumber('id')->middleware('permission:'.Permission::LOCATIONS_ACTIVATE)->name('api.admin.locations.activate');
    Route::post('{id}/deactivate', [LocationController::class, 'deactivate'])->whereNumber('id')->middleware('permission:'.Permission::LOCATIONS_DEACTIVATE)->name('api.admin.locations.deactivate');
    Route::delete('{id}', [LocationController::class, 'destroy'])->whereNumber('id')->middleware('permission:'.Permission::LOCATIONS_DELETE)->name('api.admin.locations.destroy');
    Route::delete('{location}/products', [LocationController::class, 'emptyProducts'])->whereNumber('location')->middleware('permission:'.Permission::LOCATIONS_EMPTY_PRODUCTS)->name('api.admin.locations.products.destroy');
});

/*
 * B9b barcode scan: legacy Routes.php 609-613 (GET and POST, same gate and names).
 */
Route::prefix('v1/admin/barcode')->middleware(['api', 'auth:sanctum', 'throttle:admin'])->group(function () {
    Route::post('scan', [BarcodeScanController::class, 'scan'])->middleware('permission:'.Permission::BARCODE_SCAN)->name('api.admin.barcode.scan');
    Route::get('scan', [BarcodeScanController::class, 'scan'])->middleware('permission:'.Permission::BARCODE_SCAN)->name('api.admin.barcode.scan.get');
});

/*
 * B9b warehouse workflow: legacy Routes.php 614-623 (verbatim URLs, gates and names).
 */
Route::prefix('v1/admin/warehouse-workflow')->middleware(['api', 'auth:sanctum', 'throttle:admin'])->group(function () {
    Route::get('/', [WarehouseWorkflowController::class, 'show'])->middleware('permission:'.Permission::WAREHOUSE_WORKFLOW_SHOW)->name('api.admin.warehouse-workflow.show');
    Route::get('/history', [WarehouseWorkflowController::class, 'history'])->middleware('permission:'.Permission::WAREHOUSE_WORKFLOW_HISTORY)->name('api.admin.warehouse-workflow.history');
    Route::post('/publish', [WarehouseWorkflowController::class, 'publish'])->middleware('permission:'.Permission::WAREHOUSE_WORKFLOW_PUBLISH)->name('api.admin.warehouse-workflow.publish');
    Route::get('/status', [WarehouseWorkflowSwitchController::class, 'status'])->middleware('permission:'.Permission::VIEW_SETTINGS)->name('api.admin.warehouse-workflow.status');
    Route::put('/status', [WarehouseWorkflowSwitchController::class, 'update'])->middleware('permission:'.Permission::UPDATE_SETTINGS)->name('api.admin.warehouse-workflow.status.update');
});

/*
 * B9b inventory: legacy packages/marvel/src/Rest/Routes.php lines 726-742 (verbatim URLs, gates and names).
 * Stock receipt under admin/locations, transfers under admin, placements under admin/products,
 * overview + operations ledger under admin/inventory.
 */
Route::prefix('v1/admin/locations')->middleware(['api', 'auth:sanctum', 'throttle:admin'])->group(function () {
    Route::post('{location}/stock-receipts', [InventoryController::class, 'receive'])->whereNumber('location')->middleware('permission:'.Permission::INVENTORY_RECEIVE)->name('api.admin.locations.stock-receipts');
});
Route::prefix('v1/admin')->middleware(['api', 'auth:sanctum', 'throttle:admin'])->group(function () {
    Route::post('stock-transfers', [InventoryController::class, 'transfer'])->middleware('permission:'.Permission::INVENTORY_TRANSFER)->name('api.admin.stock-transfers');
});
Route::prefix('v1/admin/products')->middleware(['api', 'auth:sanctum', 'throttle:admin'])->group(function () {
    Route::get('{product}/placements', [InventoryController::class, 'productPlacements'])->whereNumber('product')->middleware('permission:'.Permission::INVENTORY_PRODUCT_PLACEMENTS)->name('api.admin.products.placements');
});
Route::prefix('v1/admin/inventory')->middleware(['api', 'auth:sanctum', 'throttle:admin'])->group(function () {
    Route::get('overview', [InventoryController::class, 'overview'])->middleware('permission:'.Permission::INVENTORY_OVERVIEW)->name('api.admin.inventory.overview');
    Route::get('operations', [InventoryController::class, 'operations'])->middleware('permission:'.Permission::INVENTORY_OPERATIONS_INDEX)->name('api.admin.inventory.operations.index');
    Route::get('operations/{key}', [InventoryController::class, 'operationStatus'])->middleware('permission:'.Permission::INVENTORY_OPERATIONS_SHOW)->name('api.admin.inventory.operations.show');
});

/*
 * B9c8b fulfillments: legacy packages/marvel/src/Rest/Routes.php lines 639-646 (verbatim URLs, gates and names).
 * `{id}/create-tasks` and `{id}/complete-picking` land in B9c9 with PickingController (lines 646-647),
 * as does `admin/fulfillment-items/{id}/assign-placement` (line 648-650).
 */
Route::prefix('v1/admin/fulfillments')->middleware(['api', 'auth:sanctum', 'throttle:admin'])->group(function () {
    Route::get('/', [FulfillmentController::class, 'index'])->middleware('permission:'.Permission::FULFILLMENTS_INDEX)->name('api.admin.fulfillments.index');
    Route::post('/release', [FulfillmentController::class, 'release'])->middleware('permission:'.Permission::FULFILLMENT_CREATE)->name('api.admin.fulfillments.release');
    Route::get('{id}', [FulfillmentController::class, 'show'])->whereNumber('id')->middleware('permission:'.Permission::FULFILLMENTS_SHOW)->name('api.admin.fulfillments.show');
    Route::post('{id}/cancel', [FulfillmentController::class, 'cancel'])->whereNumber('id')->middleware('permission:'.Permission::FULFILLMENT_CANCEL)->name('api.admin.fulfillments.cancel');
    Route::post('{id}/assign', [FulfillmentController::class, 'assign'])->whereNumber('id')->middleware('permission:'.Permission::FULFILLMENTS_ASSIGN)->name('api.admin.fulfillments.assign');
    Route::post('{id}/create-tasks', [PickingController::class, 'createTasks'])->whereNumber('id')->middleware('permission:'.Permission::FULFILLMENTS_CREATE_TASKS)->name('api.admin.fulfillments.create-tasks');
    Route::post('{id}/complete-picking', [PickingController::class, 'completePicking'])->whereNumber('id')->middleware('permission:'.Permission::FULFILLMENTS_COMPLETE_PICKING)->name('api.admin.fulfillments.complete-picking');
});

/*
 * B9c9 fulfillment items: legacy Routes.php 648-650 (placement hint on a single item).
 */
Route::prefix('v1/admin/fulfillment-items')->middleware(['api', 'auth:sanctum', 'throttle:admin'])->group(function () {
    Route::post('{id}/assign-placement', [PickingController::class, 'assignPlacement'])->whereNumber('id')->middleware('permission:'.Permission::FULFILLMENT_ITEMS_ASSIGN_PLACEMENT)->name('api.admin.fulfillment-items.assign-placement');
});

/*
 * B9c9 picking tasks: legacy packages/marvel/src/Rest/Routes.php lines 653-661 (verbatim URLs, gates and names).
 * P9-4.1 reads and P9-4.2 commands; every command resolves its warehouse through the task, never the request.
 */
Route::prefix('v1/admin/picking-tasks')->middleware(['api', 'auth:sanctum', 'throttle:admin'])->group(function () {
    Route::get('/', [PickingController::class, 'index'])->middleware('permission:'.Permission::PICKING_TASKS_INDEX)->name('api.admin.picking-tasks.index');
    Route::get('{id}', [PickingController::class, 'show'])->whereNumber('id')->middleware('permission:'.Permission::PICKING_TASKS_SHOW)->name('api.admin.picking-tasks.show');
    Route::post('{id}/claim', [PickingController::class, 'claim'])->whereNumber('id')->middleware('permission:'.Permission::PICKING_TASKS_CLAIM)->name('api.admin.picking-tasks.claim');
    Route::post('{id}/release', [PickingController::class, 'releaseClaim'])->whereNumber('id')->middleware('permission:'.Permission::PICKING_TASKS_RELEASE)->name('api.admin.picking-tasks.release');
    Route::post('{id}/confirm', [PickingController::class, 'confirm'])->whereNumber('id')->middleware('permission:'.Permission::PICKING_TASKS_CONFIRM)->name('api.admin.picking-tasks.confirm');
    Route::post('{id}/record-pick', [PickingController::class, 'recordPick'])->whereNumber('id')->middleware('permission:'.Permission::PICKING_TASKS_RECORD_PICK)->name('api.admin.picking-tasks.record-pick');
    Route::post('{id}/skip', [PickingController::class, 'skip'])->whereNumber('id')->middleware('permission:'.Permission::PICKING_TASKS_SKIP)->name('api.admin.picking-tasks.skip');
    Route::post('{id}/reallocate', [PickingController::class, 'reallocate'])->whereNumber('id')->middleware('permission:'.Permission::PICKING_TASKS_REALLOCATE)->name('api.admin.picking-tasks.reallocate');
});

/*
 * B9c10 batches: legacy packages/marvel/src/Rest/Routes.php lines 663-675 (verbatim URLs, gates and names).
 * `pending-fulfillments` is registered before `{id}` so the literal segment wins over the numeric wildcard.
 */
Route::prefix('v1/admin/batches')->middleware(['api', 'auth:sanctum', 'throttle:admin'])->group(function () {
    Route::get('/', [BatchController::class, 'index'])->middleware('permission:'.Permission::BATCH_INDEX)->name('api.admin.batches.index');
    Route::post('/', [BatchController::class, 'store'])->middleware('permission:'.Permission::BATCH_CREATE)->name('api.admin.batches.store');
    Route::get('pending-fulfillments', [BatchController::class, 'pendingFulfillments'])->middleware('permission:'.Permission::BATCH_PENDING_FULFILLMENTS)->name('api.admin.batches.pending-fulfillments');
    Route::get('{id}', [BatchController::class, 'show'])->whereNumber('id')->middleware('permission:'.Permission::BATCH_SHOW)->name('api.admin.batches.show');
    Route::get('{id}/next-task', [BatchController::class, 'nextTask'])->whereNumber('id')->middleware('permission:'.Permission::BATCH_NEXT_TASK)->name('api.admin.batches.next-task');
    Route::post('{id}/assign', [BatchController::class, 'assign'])->whereNumber('id')->middleware('permission:'.Permission::BATCH_ASSIGN)->name('api.admin.batches.assign');
    Route::post('{id}/start', [BatchController::class, 'start'])->whereNumber('id')->middleware('permission:'.Permission::BATCH_START)->name('api.admin.batches.start');
    Route::post('{id}/refresh-progress', [BatchController::class, 'refreshProgress'])->whereNumber('id')->middleware('permission:'.Permission::BATCH_REFRESH_PROGRESS)->name('api.admin.batches.refresh-progress');
    Route::post('{id}/complete', [BatchController::class, 'complete'])->whereNumber('id')->middleware('permission:'.Permission::BATCH_COMPLETE)->name('api.admin.batches.complete');
    Route::post('{id}/cancel', [BatchController::class, 'cancel'])->whereNumber('id')->middleware('permission:'.Permission::BATCH_CANCEL)->name('api.admin.batches.cancel');
    Route::post('{id}/retry', [BatchController::class, 'retry'])->whereNumber('id')->middleware('permission:'.Permission::BATCH_RETRY)->name('api.admin.batches.retry');
    Route::post('{id}/confirm-location', [BatchController::class, 'confirmLocation'])->whereNumber('id')->middleware('permission:'.Permission::BATCH_CONFIRM_LOCATION)->name('api.admin.batches.confirm-location');
});

/*
 * B9c11 packing: legacy packages/marvel/src/Rest/Routes.php lines 676-706 (verbatim URLs, gates and names).
 * `create-packing-tasks` is a literal segment on the fulfillments prefix, registered before the `{id}` routes.
 */
Route::prefix('v1/admin/fulfillments')->middleware(['api', 'auth:sanctum', 'throttle:admin'])->group(function () {
    Route::post('create-packing-tasks', [PackingController::class, 'bulkCreateTasks'])->middleware('permission:'.Permission::FULFILLMENTS_CREATE_PACKING_TASKS)->name('api.admin.fulfillments.create-packing-tasks');
    Route::post('{id}/create-packing-task', [PackingController::class, 'createTask'])->whereNumber('id')->middleware('permission:'.Permission::FULFILLMENTS_CREATE_PACKING_TASK)->name('api.admin.fulfillments.create-packing-task');
});
Route::prefix('v1/admin/packing-tasks')->middleware(['api', 'auth:sanctum', 'throttle:admin'])->group(function () {
    Route::get('/', [PackingController::class, 'index'])->middleware('permission:'.Permission::PACKING_TASKS_INDEX)->name('api.admin.packing-tasks.index');
    Route::get('{id}', [PackingController::class, 'show'])->whereNumber('id')->middleware('permission:'.Permission::PACKING_TASKS_SHOW)->name('api.admin.packing-tasks.show');
    Route::post('{id}/assign', [PackingController::class, 'assign'])->whereNumber('id')->middleware('permission:'.Permission::PACKING_TASKS_ASSIGN)->name('api.admin.packing-tasks.assign');
    Route::post('{id}/start', [PackingController::class, 'start'])->whereNumber('id')->middleware('permission:'.Permission::PACKING_TASKS_START)->name('api.admin.packing-tasks.start');
    Route::post('{id}/pack', [PackingController::class, 'pack'])->whereNumber('id')->middleware('permission:'.Permission::PACKING_TASKS_PACK)->name('api.admin.packing-tasks.pack');
    Route::post('{id}/verify', [PackingController::class, 'verify'])->whereNumber('id')->middleware('permission:'.Permission::PACKING_TASKS_VERIFY)->name('api.admin.packing-tasks.verify');
    Route::post('{id}/cancel', [PackingController::class, 'cancel'])->whereNumber('id')->middleware('permission:'.Permission::PACKING_TASKS_CANCEL)->name('api.admin.packing-tasks.cancel');
});
Route::prefix('v1/admin/packing-stations')->middleware(['api', 'auth:sanctum', 'throttle:admin'])->group(function () {
    Route::get('/', [PackingStationController::class, 'index'])->middleware('permission:'.Permission::PACKING_STATIONS_INDEX)->name('api.admin.packing-stations.index');
    Route::post('/', [PackingStationController::class, 'store'])->middleware('permission:'.Permission::PACKING_STATIONS_CREATE)->name('api.admin.packing-stations.store');
    Route::get('{id}', [PackingStationController::class, 'show'])->whereNumber('id')->middleware('permission:'.Permission::PACKING_STATIONS_SHOW)->name('api.admin.packing-stations.show');
    Route::put('{id}', [PackingStationController::class, 'update'])->whereNumber('id')->middleware('permission:'.Permission::PACKING_STATIONS_UPDATE)->name('api.admin.packing-stations.update');
    Route::delete('{id}', [PackingStationController::class, 'destroy'])->whereNumber('id')->middleware('permission:'.Permission::PACKING_STATIONS_DELETE)->name('api.admin.packing-stations.destroy');
});
Route::prefix('v1/admin/packages')->middleware(['api', 'auth:sanctum', 'throttle:admin'])->group(function () {
    Route::get('/', [PackageController::class, 'index'])->middleware('permission:'.Permission::PACKAGES_INDEX)->name('api.admin.packages.index');
    Route::post('/', [PackageController::class, 'store'])->middleware('permission:'.Permission::PACKAGES_CREATE)->name('api.admin.packages.store');
    Route::get('{id}', [PackageController::class, 'show'])->whereNumber('id')->middleware('permission:'.Permission::PACKAGES_SHOW)->name('api.admin.packages.show');
    Route::post('{id}/add-item', [PackageController::class, 'addItem'])->whereNumber('id')->middleware('permission:'.Permission::PACKAGES_ADD_ITEM)->name('api.admin.packages.add-item');
    Route::post('{id}/seal', [PackageController::class, 'seal'])->whereNumber('id')->middleware('permission:'.Permission::PACKAGES_SEAL)->name('api.admin.packages.seal');
    Route::post('{id}/void', [PackageController::class, 'void'])->whereNumber('id')->middleware('permission:'.Permission::PACKAGES_VOID)->name('api.admin.packages.void');
});

/*
 * B9c14: the fulfillment-scoped shipment surface, legacy packages/marvel/src/Rest/Routes.php lines 708-728
 * (verbatim URLs, gates and names). The legacy controller-constructor middleware is registered per route
 * here, the same effective gate.
 */
Route::prefix('v1/admin/fulfillments')->middleware(['api', 'auth:sanctum', 'throttle:admin'])->group(function () {
    Route::post('create-shipments', [ShipmentController::class, 'bulkCreateShipments'])->middleware('permission:'.Permission::WMS_SHIPMENTS_BULK_CREATE)->name('api.admin.fulfillments.create-shipments');
    Route::post('{id}/shipments', [ShipmentController::class, 'store'])->whereNumber('id')->middleware('permission:'.Permission::WMS_SHIPMENTS_CREATE)->name('api.admin.fulfillments.shipments.store');
});

Route::prefix('v1/admin/shipments')->middleware(['api', 'auth:sanctum', 'throttle:admin'])->group(function () {
    Route::get('/', [ShipmentController::class, 'index'])->middleware('permission:'.Permission::WMS_SHIPMENTS_INDEX)->name('api.admin.shipments.index');
    Route::get('{id}', [ShipmentController::class, 'show'])->whereNumber('id')->middleware('permission:'.Permission::WMS_SHIPMENTS_SHOW)->name('api.admin.shipments.show');
    // #148: audited provider override. Deliberately outside the read-only
    // admin/shipping/providers surface; an AWB cannot be reassigned in place.
    Route::post('{id}/provider-override', [ShippingProviderOverrideController::class, 'override'])->whereNumber('id')->middleware('permission:'.Permission::SHIPPING_PROVIDER_OVERRIDE)->name('api.admin.shipments.provider-override');
    Route::post('bulk-dispatch', [ShipmentController::class, 'bulkDispatch'])->middleware('permission:'.Permission::WMS_SHIPMENTS_BULK_DISPATCH)->name('api.admin.shipments.bulk-dispatch');
    Route::post('bulk-deliver', [ShipmentController::class, 'bulkDeliver'])->middleware('permission:'.Permission::WMS_SHIPMENTS_BULK_DELIVER)->name('api.admin.shipments.bulk-deliver');
    Route::post('{id}/dispatch', [ShipmentController::class, 'dispatchShipment'])->whereNumber('id')->middleware('permission:'.Permission::WMS_SHIPMENTS_DISPATCH)->name('api.admin.shipments.dispatch');
    Route::post('{id}/deliver', [ShipmentController::class, 'markDelivered'])->whereNumber('id')->middleware('permission:'.Permission::WMS_SHIPMENTS_DELIVER)->name('api.admin.shipments.deliver');
    Route::post('{id}/cancel', [ShipmentController::class, 'cancelShipment'])->whereNumber('id')->middleware('permission:'.Permission::WMS_SHIPMENTS_CANCEL)->name('api.admin.shipments.cancel');
    Route::post('{id}/manual-correction', [ShipmentController::class, 'manualCorrection'])->whereNumber('id')->middleware('permission:'.Permission::WMS_SHIPMENTS_MANUAL_CORRECT)->name('api.admin.shipments.manual-correction');
});
