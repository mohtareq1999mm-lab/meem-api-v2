<?php

// B9c7: packing. Legacy app/Services/Fulfillment/PackingService.php (865 lines).

use App\Enums\ItemType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Order\Models\Order;
use Modules\Order\Models\OrderProduct;
use Modules\Product\Models\Product;
use Modules\Users\Models\User;
use Modules\Warehouse\Exceptions\WmsConflictException;
use Modules\Warehouse\Models\Fulfillment;
use Modules\Warehouse\Models\FulfillmentItem;
use Modules\Warehouse\Models\Location;
use Modules\Warehouse\Models\Package;
use Modules\Warehouse\Models\PackageItem;
use Modules\Warehouse\Models\PackingStation;
use Modules\Warehouse\Models\ProductLocation;
use Modules\Warehouse\Models\Warehouse;
use Modules\Warehouse\Services\PackingService;

uses(RefreshDatabase::class);

function pckWarehouse(): Warehouse
{
    static $n = 0;
    $n++;

    return Warehouse::create([
        'code' => "PCKW{$n}",
        'name' => "Packing warehouse {$n}",
        'is_default' => Warehouse::where('is_default', true)->doesntExist(),
    ]);
}

function pckProduct(): Product
{
    static $n = 0;
    $n++;

    return Product::create([
        'name' => ['en' => "Pck product {$n}", 'ar' => "منتج {$n}"],
        'slug' => "pck-product-{$n}",
        'description' => ['en' => 'd', 'ar' => 'و'],
        'price' => 100,
        'quantity' => 50,
        'status' => true,
        'product_type' => 'simple',
        'item_type' => ItemType::PHYSICAL,
        'sku' => "PCK-SKU-{$n}",
    ]);
}

function pckLocation(Warehouse $wh): Location
{
    static $n = 0;
    $n++;

    return Location::create([
        'warehouse_id' => $wh->id,
        'code' => "PCK-BIN-{$n}",
        'name' => "Bin {$n}",
        'barcode' => "PCK-LOC-BC-{$n}",
        'status' => 'active',
        'type' => 'storage',
        'priority' => 1,
    ]);
}

function pckPlacement(Warehouse $wh, Product $product, Location $location): ProductLocation
{
    return ProductLocation::create([
        'product_id' => $product->id,
        'location_id' => $location->id,
        'warehouse_id' => $wh->id,
        'quantity' => 20,
    ]);
}

function pckOrder(): Order
{
    static $n = 0;
    $n++;

    return Order::create([
        'user_id' => User::factory()->create(['type' => 'customer', 'email' => "pck{$n}@example.test"])->id,
        'name' => 'Mohammed',
        'user_phone' => '+201151410813',
        'status' => 'processing',
        'price' => 100,
        'total_price' => 100,
        'shipping_type' => 'local',
    ]);
}

function pckFulfillment(Warehouse $wh, string $status = 'picked', float $picked = 2): array
{
    static $n = 0;
    $n++;

    $product = pckProduct();
    $location = pckLocation($wh);
    $placement = pckPlacement($wh, $product, $location);
    $order = pckOrder();

    $fulfillment = Fulfillment::create([
        'order_id' => $order->id,
        'warehouse_id' => $wh->id,
        'warehouse_code' => $wh->code,
        'warehouse_name' => $wh->name,
        'fulfillment_number' => 'PCK-'.$n,
        'status' => $status,
        'priority' => 'normal',
    ]);

    $orderItem = OrderProduct::create([
        'order_id' => $order->id,
        'product_id' => $product->id,
        'product_name' => $product->name,
        'product_quantity' => (int) $picked,
        'product_price' => 100,
        'product_total_price' => 100 * $picked,
        'item_type' => ItemType::PHYSICAL,
    ]);

    $item = FulfillmentItem::create([
        'fulfillment_id' => $fulfillment->id,
        'order_item_id' => $orderItem->id,
        'product_id' => $product->id,
        'product_location_id' => $placement->id,
        'quantity' => $picked,
        'quantity_picked' => $picked,
        'status' => 'picked',
        'picked_at' => now(),
    ]);

    return [$fulfillment, $item];
}

function pckStation(Warehouse $wh, string $status = 'active'): PackingStation
{
    static $n = 0;
    $n++;

    return PackingStation::create([
        'warehouse_id' => $wh->id,
        'code' => "ST-{$n}",
        'name' => "Station {$n}",
        'status' => $status,
    ]);
}

function pckUser(): User
{
    static $n = 0;
    $n++;

    return User::factory()->create(['type' => 'admin', 'email' => "pckuser{$n}@example.test"]);
}

function pckService(): PackingService
{
    return app(PackingService::class);
}

it('creates one packing task per picked fulfillment and moves it to packing', function () {
    $wh = pckWarehouse();
    [$fulfillment] = pckFulfillment($wh);

    $task = pckService()->createPackingTaskFromFulfillment($fulfillment);

    expect($task->status)->toBe('pending')
        ->and($task->fulfillment_id)->toBe($fulfillment->id)
        ->and($fulfillment->fresh()->status)->toBe('packing');

    expect(fn () => pckService()->createPackingTaskFromFulfillment($fulfillment->fresh()))
        ->toThrow(WmsConflictException::class, __('wms.packing.open_exists', ['id' => $fulfillment->id]));
});

it('refuses a packing task for a fulfillment that is not picked or packing', function () {
    $wh = pckWarehouse();
    [$fulfillment] = pckFulfillment($wh, 'picking');

    expect(fn () => pckService()->createPackingTaskFromFulfillment($fulfillment))
        ->toThrow(Exception::class, __('wms.packing.create_status', ['status' => 'picking']));
});

it('assigns a task to an active station of the same warehouse', function () {
    $wh = pckWarehouse();
    $other = pckWarehouse();
    [$fulfillment] = pckFulfillment($wh);
    $task = pckService()->createPackingTaskFromFulfillment($fulfillment);
    $station = pckStation($wh);
    $user = pckUser();

    $assigned = pckService()->assignToStation($task, $station->id, $user->id);

    expect($assigned->status)->toBe('assigned')
        ->and($assigned->packing_station_id)->toBe($station->id)
        ->and((int) $assigned->assigned_to)->toBe($user->id)
        ->and($assigned->assigned_at)->not->toBeNull();

    expect(fn () => pckService()->assignToStation($assigned, $station->id, pckUser()->id))
        ->toThrow(WmsConflictException::class);

    $foreign = pckStation($other);
    [$otherFulfillment] = pckFulfillment($wh);
    $otherTask = pckService()->createPackingTaskFromFulfillment($otherFulfillment);

    expect(fn () => pckService()->assignToStation($otherTask, $foreign->id, $user->id))
        ->toThrow(RuntimeException::class, __('wms.packing.station_warehouse', ['station' => $foreign->id, 'fulfillment' => $otherFulfillment->id]));

    $inactive = pckStation($wh, 'inactive');

    expect(fn () => pckService()->assignToStation($otherTask->fresh(), $inactive->id, $user->id))
        ->toThrow(RuntimeException::class, __('wms.packing.station_inactive'));
});

it('starts packing only from assigned and only while the station is active', function () {
    $wh = pckWarehouse();
    [$fulfillment] = pckFulfillment($wh);
    $task = pckService()->createPackingTaskFromFulfillment($fulfillment);

    expect(fn () => pckService()->startPacking($task))
        ->toThrow(RuntimeException::class, __('wms.packing.start_status', ['status' => 'pending']));

    $station = pckStation($wh);
    $assigned = pckService()->assignToStation($task, $station->id, pckUser()->id);
    $station->update(['status' => 'inactive']);

    expect(fn () => pckService()->startPacking($assigned))
        ->toThrow(RuntimeException::class, __('wms.packing.start_station_inactive', ['id' => $assigned->id]));

    $station->update(['status' => 'active']);
    $started = pckService()->startPacking($assigned->fresh());

    expect($started->status)->toBe('packing')
        ->and($started->started_at)->not->toBeNull();
});

it('creates one open package per fulfillment and links it to the task', function () {
    $wh = pckWarehouse();
    [$fulfillment] = pckFulfillment($wh);
    $task = pckService()->createPackingTaskFromFulfillment($fulfillment);

    $package = pckService()->createPackage($fulfillment->fresh(), $task->id);

    expect($package->status)->toBe(Package::STATUS_OPEN)
        ->and($package->package_number)->toStartWith('PCK-')
        ->and($package->packing_task_id)->toBe($task->id)
        ->and($package->order_id)->toBe($fulfillment->order_id);

    expect(fn () => pckService()->createPackage($fulfillment->fresh()))
        ->toThrow(WmsConflictException::class, __('wms.packing.active_package', ['id' => $fulfillment->id]));

    [$second] = pckFulfillment($wh);

    expect(fn () => pckService()->createPackage($second, $task->id))
        ->toThrow(RuntimeException::class, __('wms.packing.task_fulfillment_mismatch', ['task' => $task->id, 'fulfillment' => $second->id]));
});

it('adds picked quantity to an open package and marks the item packed', function () {
    $wh = pckWarehouse();
    [$fulfillment, $item] = pckFulfillment($wh, 'picked', 3);
    $task = pckService()->createPackingTaskFromFulfillment($fulfillment);
    $package = pckService()->createPackage($fulfillment->fresh(), $task->id);

    $packageItem = pckService()->addItemToPackage($package, $item->id, 2);

    expect((float) $packageItem->quantity)->toBe(2.0)
        ->and($item->fresh()->status)->toBe('packing');

    $same = pckService()->addItemToPackage($package, $item->id, 1);

    expect((float) $same->fresh()->quantity)->toBe(3.0)
        ->and(PackageItem::where('package_id', $package->id)->count())->toBe(1)
        ->and($item->fresh()->status)->toBe('packed');

    expect(fn () => pckService()->addItemToPackage($package, $item->id, 1))
        ->toThrow(Exception::class);

    expect(fn () => pckService()->addItemToPackage($package, $item->id, 0))
        ->toThrow(Exception::class, __('wms.packing.package_qty_positive'));

    [$otherFulfillment, $otherItem] = pckFulfillment($wh);

    expect(fn () => pckService()->addItemToPackage($package, $otherItem->id, 1))
        ->toThrow(Exception::class, __('wms.packing.package_foreign_item'));
});

it('verifies packing only when every picked unit is inside a package', function () {
    $wh = pckWarehouse();
    [$fulfillment, $item] = pckFulfillment($wh, 'picked', 2);
    $task = pckService()->createPackingTaskFromFulfillment($fulfillment);
    $assigned = pckService()->assignToStation($task, pckStation($wh)->id, pckUser()->id);
    $packing = pckService()->startPacking($assigned);

    expect(fn () => pckService()->verifyPacking($packing))
        ->toThrow(RuntimeException::class, __('wms.packing.verify_no_packages'));

    $package = pckService()->createPackage($fulfillment->fresh(), $task->id);

    expect(fn () => pckService()->verifyPacking($packing->fresh()))
        ->toThrow(RuntimeException::class, __('wms.packing.verify_quantities', ['item' => $item->id, 'picked' => 2.0, 'packed' => 0.0]));

    pckService()->addItemToPackage($package, $item->id, 2);
    $verified = pckService()->verifyPacking($packing->fresh(), 'looks good');

    expect($verified->status)->toBe('verified')
        ->and($verified->verified_at)->not->toBeNull()
        ->and($verified->notes)->toBe('looks good');
});

it('completes packing with weight and dimensions only after verification', function () {
    $wh = pckWarehouse();
    [$fulfillment, $item] = pckFulfillment($wh, 'picked', 2);
    $task = pckService()->createPackingTaskFromFulfillment($fulfillment);
    $assigned = pckService()->assignToStation($task, pckStation($wh)->id, pckUser()->id);
    $packing = pckService()->startPacking($assigned);

    expect(fn () => pckService()->completePacking($packing, 1.5, ['l' => 10]))
        ->toThrow(RuntimeException::class, __('wms.packing.complete_unverified'));

    $package = pckService()->createPackage($fulfillment->fresh(), $task->id);
    pckService()->addItemToPackage($package, $item->id, 2);
    pckService()->verifyPacking($packing->fresh());

    $packed = pckService()->completePacking($packing->fresh(), 1.5, ['l' => 10, 'w' => 5], ['box'], 'fragile');

    expect((float) $packed->weight)->toBe(1.5)
        ->and($packed->dimensions)->toBe(['l' => 10, 'w' => 5])
        ->and($packed->package_materials)->toBe(['box'])
        ->and($packed->packed_at)->not->toBeNull()
        ->and($packed->notes)->toBe('fragile')
        ->and($item->fresh()->status)->toBe('packed');

    pckService()->sealPackage($package->fresh(), 1.5);

    expect(fn () => pckService()->completePacking($packed->fresh(), 2.0, ['l' => 11]))
        ->toThrow(RuntimeException::class, __('wms.packing.complete_sealed'));
});

it('seals a package and moves the fulfillment to ready to ship when all are sealed', function () {
    $wh = pckWarehouse();
    [$fulfillment, $item] = pckFulfillment($wh, 'picked', 2);
    $task = pckService()->createPackingTaskFromFulfillment($fulfillment);
    $assigned = pckService()->assignToStation($task, pckStation($wh)->id, pckUser()->id);
    $packing = pckService()->startPacking($assigned);
    $package = pckService()->createPackage($fulfillment->fresh(), $task->id);

    expect(fn () => pckService()->sealPackage($package))
        ->toThrow(Exception::class, __('wms.packing.seal_empty'));

    pckService()->addItemToPackage($package, $item->id, 2);

    expect(fn () => pckService()->sealPackage($package->fresh()))
        ->toThrow(RuntimeException::class, __('wms.packing.seal_unverified'));

    pckService()->verifyPacking($packing->fresh());

    expect(fn () => pckService()->sealPackage($package->fresh()))
        ->toThrow(RuntimeException::class, __('wms.packing.seal_unpacked'));

    pckService()->completePacking($packing->fresh(), 2.5, ['l' => 20]);
    $sealed = pckService()->sealPackage($package->fresh());

    expect($sealed->status)->toBe(Package::STATUS_SEALED)
        ->and($sealed->barcode)->toStartWith('PKG-')
        ->and((float) $sealed->weight)->toBe(2.5)
        ->and($sealed->sealed_at)->not->toBeNull()
        ->and($fulfillment->fresh()->status)->toBe('ready_to_ship');
});

it('voids an open package, restores the item and resets the verified task', function () {
    $wh = pckWarehouse();
    [$fulfillment, $item] = pckFulfillment($wh, 'picked', 2);
    $task = pckService()->createPackingTaskFromFulfillment($fulfillment);
    $assigned = pckService()->assignToStation($task, pckStation($wh)->id, pckUser()->id);
    $packing = pckService()->startPacking($assigned);
    $package = pckService()->createPackage($fulfillment->fresh(), $task->id);
    pckService()->addItemToPackage($package, $item->id, 2);
    pckService()->verifyPacking($packing->fresh());
    pckService()->completePacking($packing->fresh(), 1.0, ['l' => 5]);

    expect(fn () => pckService()->voidPackage($package->fresh(), '  '))
        ->toThrow(InvalidArgumentException::class, __('wms.packing.void_reason'));

    $voided = pckService()->voidPackage($package->fresh(), 'wrong items');

    expect($voided->status)->toBe(Package::STATUS_VOIDED)
        ->and($voided->notes)->toBe('wrong items')
        ->and($item->fresh()->status)->toBe('picked')
        ->and($task->fresh()->status)->toBe('packing')
        ->and($task->fresh()->verified_at)->toBeNull();

    expect(fn () => pckService()->voidPackage($voided, 'again'))
        ->toThrow(RuntimeException::class, __('wms.packing.package_voided', ['id' => $voided->id]));

    // A voided package never blocks a replacement, and only open ones are voided.
    $replacement = pckService()->createPackage($fulfillment->fresh());
    expect($replacement->status)->toBe(Package::STATUS_OPEN);

    // Sealed packages are physical custody: the void authority refuses anything not open.
    $replacement->update(['status' => Package::STATUS_SEALED]);

    expect(fn () => pckService()->voidPackage($replacement->fresh(), 'nope'))
        ->toThrow(RuntimeException::class, __('wms.packing.void_status', ['status' => Package::STATUS_SEALED]));
});

it('voids every open package of a cancelled fulfillment', function () {
    $wh = pckWarehouse();
    [$fulfillment] = pckFulfillment($wh, 'packing');
    $open = pckService()->createPackage($fulfillment);

    expect(pckService()->voidOpenPackagesForFulfillment($fulfillment, 'fulfillment cancelled'))->toBe(1)
        ->and($open->fresh()->status)->toBe(Package::STATUS_VOIDED);
});

it('reads station queues, available stations and daily statistics', function () {
    $wh = pckWarehouse();
    $station = pckStation($wh);
    pckStation($wh, 'inactive');
    [$fulfillment] = pckFulfillment($wh);
    $task = pckService()->createPackingTaskFromFulfillment($fulfillment);
    $assigned = pckService()->assignToStation($task, $station->id, pckUser()->id);

    expect(pckService()->getAvailableStations($wh->id))->toHaveCount(1)
        ->and(pckService()->getPendingTasksForStation($station->id))->toHaveCount(1);

    pckService()->startPacking($assigned);
    $stats = pckService()->getStationStatistics($station->id);

    expect($stats['total_tasks'])->toBe(1)
        ->and($stats['in_progress'])->toBe(1)
        ->and($stats['completed'])->toBe(0)
        ->and($stats['cancelled'])->toBe(0);
});

it('cancels a packing task with a reason and refuses terminal ones', function () {
    $wh = pckWarehouse();
    [$fulfillment] = pckFulfillment($wh);
    $task = pckService()->createPackingTaskFromFulfillment($fulfillment);

    expect(fn () => pckService()->cancelTask($task, null))
        ->toThrow(InvalidArgumentException::class, __('wms.batch.cancel_reason'));

    $cancelled = pckService()->cancelTask($task, 'damaged in transit');

    expect($cancelled->status)->toBe('cancelled')
        ->and($cancelled->notes)->toBe('damaged in transit');

    expect(fn () => pckService()->cancelTask($cancelled, 'again'))
        ->toThrow(RuntimeException::class, __('wms.packing.cancel_status', ['status' => 'cancelled']));
});

it('bulk creates packing tasks and reports per-fulfillment failures', function () {
    $wh = pckWarehouse();
    [$good] = pckFulfillment($wh);
    [$bad] = pckFulfillment($wh, 'picking');
    $station = pckStation($wh);
    $user = pckUser();

    $result = pckService()->bulkCreatePackingTasks([$good->id, $bad->id, 999999, $good->id], $station->id, $user->id);

    expect($result['summary'])->toBe(['total' => 3, 'success_count' => 1, 'failed_count' => 2])
        ->and($result['successful'][0]['fulfillment_id'])->toBe($good->id)
        ->and($result['successful'][0]['status'])->toBe('assigned')
        ->and($result['successful'][0]['packing_station_id'])->toBe($station->id)
        ->and($result['failed'][0]['fulfillment_id'])->toBe($bad->id)
        ->and($result['failed'][1]['reason'])->toContain('not found');
});
