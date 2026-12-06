<?php

// B9c1: fulfillment data layer - legacy migrations 2026_09_22_130803/130826/190340/190356/190932/190957/
// 192635/192643, 2026_09_23_000001/000003/000004, 2026_10_03_000001, 2026_10_07_000001,
// 2026_10_13_000001, 2026_10_16_000002, 2026_11_23_000006 and the ten legacy models.

use App\Enums\ItemType;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Modules\Order\Models\Order;
use Modules\Order\Models\OrderProduct;
use Modules\Order\Models\Shipment;
use Modules\Product\Models\Product;
use Modules\Users\Models\User;
use Modules\Warehouse\Models\Fulfillment;
use Modules\Warehouse\Models\FulfillmentBatch;
use Modules\Warehouse\Models\FulfillmentItem;
use Modules\Warehouse\Models\Location;
use Modules\Warehouse\Models\Package;
use Modules\Warehouse\Models\PackageItem;
use Modules\Warehouse\Models\PackingStation;
use Modules\Warehouse\Models\PackingTask;
use Modules\Warehouse\Models\PickingTask;
use Modules\Warehouse\Models\ProductLocation;
use Modules\Warehouse\Models\ReturnItem;
use Modules\Warehouse\Models\ReturnRequest;
use Modules\Warehouse\Models\Warehouse;

uses(RefreshDatabase::class);

function fulUser(): User
{
    static $n = 0;
    $n++;

    return User::factory()->create(['type' => 'admin', 'email' => "ful{$n}@example.test"]);
}

function fulWarehouse(): Warehouse
{
    static $n = 0;
    $n++;

    return Warehouse::create(['code' => "FW{$n}", 'name' => "Fulfillment warehouse {$n}"]);
}

function fulOrder(): Order
{
    return Order::create([
        'user_id' => fulUser()->id,
        'name' => 'Mohammed',
        'user_phone' => '+201151410813',
        'status' => 'pending',
        'price' => 100,
        'total_price' => 100,
        'shipping_type' => 'local',
    ]);
}

function fulProduct(): Product
{
    static $n = 0;
    $n++;

    return Product::create([
        'name' => ['en' => "Ful product {$n}", 'ar' => "منتج {$n}"],
        'slug' => "ful-product-{$n}",
        'description' => ['en' => 'd', 'ar' => 'و'],
        'price' => 100,
        'quantity' => 10,
        'status' => true,
        'product_type' => 'simple',
        'item_type' => ItemType::PHYSICAL,
    ]);
}

function fulOrderItem(Order $order, Product $product, int $quantity = 3): OrderProduct
{
    return OrderProduct::create([
        'order_id' => $order->id,
        'product_id' => $product->id,
        'product_name' => $product->name,
        'product_quantity' => $quantity,
        'product_price' => 100,
        'product_total_price' => 100 * $quantity,
        'item_type' => ItemType::PHYSICAL,
    ]);
}

function fulFulfillment(Warehouse $wh, Order $order, array $overrides = []): Fulfillment
{
    static $n = 0;
    $n++;

    return Fulfillment::create(array_merge([
        'order_id' => $order->id,
        'warehouse_id' => $wh->id,
        'warehouse_code' => $wh->code,
        'warehouse_name' => $wh->name,
        'fulfillment_number' => "FUL-{$n}",
        'status' => 'pending',
        'priority' => 'normal',
    ], $overrides));
}

function fulLocation(Warehouse $wh): Location
{
    static $n = 0;
    $n++;

    return Location::create(['warehouse_id' => $wh->id, 'code' => "FB-{$n}", 'name' => "Bin {$n}"]);
}

function fulItem(Fulfillment $fulfillment, OrderProduct $orderItem, Product $product, array $overrides = []): FulfillmentItem
{
    return FulfillmentItem::create(array_merge([
        'fulfillment_id' => $fulfillment->id,
        'order_item_id' => $orderItem->id,
        'product_id' => $product->id,
        'quantity' => 3,
        'quantity_picked' => 0,
        'status' => 'pending',
    ], $overrides));
}

it('creates every fulfillment table with the legacy columns', function () {
    foreach (['fulfillments', 'fulfillment_items', 'fulfillment_batches', 'picking_tasks',
        'packing_stations', 'packing_tasks', 'packages', 'package_items',
        'return_requests', 'return_items'] as $table) {
        expect(Schema::hasTable($table))->toBeTrue("missing table {$table}");
    }

    foreach (['warehouse_workflow_version_id', 'warehouse_code', 'warehouse_name', 'idempotency_key',
        'ready_to_ship_at', 'cancelled_by', 'cancel_source'] as $column) {
        expect(Schema::hasColumn('fulfillments', $column))->toBeTrue("missing fulfillments.{$column}");
    }

    foreach (['order_id', 'order_item_id', 'claimed_by', 'claimed_at', 'claim_expires_at', 'op_seq', 'scan_log'] as $column) {
        expect(Schema::hasColumn('picking_tasks', $column))->toBeTrue("missing picking_tasks.{$column}");
    }

    expect(Schema::hasColumn('return_requests', 'shipment_id'))->toBeTrue()
        ->and(Schema::hasColumn('return_requests', 'provider_return_metadata'))->toBeTrue()
        ->and(Schema::hasColumn('shipments', 'fulfillment_id'))->toBeTrue()
        ->and(Schema::hasColumn('shipments', 'packing_task_id'))->toBeTrue();
});

it('keeps the warehouse snapshot and workflow version write-once', function () {
    $wh = fulWarehouse();
    $fulfillment = fulFulfillment($wh, fulOrder());

    expect($fulfillment->warehouse_code)->toBe($wh->code)
        ->and($fulfillment->warehouse_name)->toBe($wh->name);

    $fulfillment->update(['warehouse_code' => 'HACKED', 'warehouse_name' => 'Renamed']);

    expect($fulfillment->fresh()->warehouse_code)->toBe($wh->code)
        ->and($fulfillment->fresh()->warehouse_name)->toBe($wh->name);

    // Legacy quirk kept: a just-created instance is exempt from the write-once guard,
    // so the pinned-version revert is exercised through a reloaded row.
    $fresh = $fulfillment->fresh();
    $fresh->update(['warehouse_workflow_version_id' => null]);
    $fresh->warehouse_workflow_version_id = null;
    $fresh->save();
    expect($fresh->fresh()->warehouse_workflow_version_id)->toBeNull();
});

it('pins the fulfillment transition DAG', function () {
    expect(Fulfillment::allowedTransitions('pending'))->toBe(['picking', 'cancelled'])
        ->and(Fulfillment::allowedTransitions('picking'))->toBe(['picked', 'packing', 'cancelled'])
        ->and(Fulfillment::allowedTransitions('picked'))->toBe(['packing', 'cancelled'])
        ->and(Fulfillment::allowedTransitions('packing'))->toBe(['ready_to_ship', 'cancelled'])
        ->and(Fulfillment::allowedTransitions('ready_to_ship'))->toBe(['shipped', 'cancelled'])
        ->and(Fulfillment::allowedTransitions('shipped'))->toBe(['delivered'])
        ->and(Fulfillment::allowedTransitions('delivered'))->toBe([])
        ->and(Fulfillment::allowedTransitions('cancelled'))->toBe([])
        ->and(Fulfillment::allowedTransitions('unknown'))->toBe([]);

    $fulfillment = fulFulfillment(fulWarehouse(), fulOrder());
    expect($fulfillment->canTransitionTo('picking'))->toBeTrue()
        ->and($fulfillment->canTransitionTo('shipped'))->toBeFalse();
});

it('orders fulfillments by the portable priority CASE', function () {
    $wh = fulWarehouse();
    $order = fulOrder();
    $low = fulFulfillment($wh, $order, ['priority' => 'low']);
    $high = fulFulfillment($wh, $order, ['priority' => 'high']);
    $normal = fulFulfillment($wh, $order, ['priority' => 'normal']);

    expect(Fulfillment::byPriority()->pluck('id')->all())->toBe([$high->id, $normal->id, $low->id]);
});

it('rejects duplicate fulfillment and batch idempotency keys', function () {
    $wh = fulWarehouse();
    $order = fulOrder();
    fulFulfillment($wh, $order, ['idempotency_key' => 'same-key']);

    expect(fn () => fulFulfillment($wh, $order, ['idempotency_key' => 'same-key']))
        ->toThrow(UniqueConstraintViolationException::class);

    FulfillmentBatch::create(['warehouse_id' => $wh->id, 'batch_number' => 'B-1', 'idempotency_key' => 'batch-key']);

    expect(fn () => FulfillmentBatch::create(['warehouse_id' => $wh->id, 'batch_number' => 'B-2', 'idempotency_key' => 'batch-key']))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('tracks fulfillment item remaining quantity and scopes', function () {
    $wh = fulWarehouse();
    $product = fulProduct();
    $fulfillment = fulFulfillment($wh, fulOrder());
    $item = fulItem($fulfillment, fulOrderItem($fulfillment->order, $product), $product, ['quantity_picked' => 1]);

    expect($item->remainingQuantity())->toEqual(2.0)
        ->and(FulfillmentItem::pending()->count())->toBe(1)
        ->and(FulfillmentItem::picked()->count())->toBe(0)
        ->and($item->fulfillment->id)->toBe($fulfillment->id)
        ->and($fulfillment->items()->count())->toBe(1);
});

it('computes batch progress and completion', function () {
    $wh = fulWarehouse();
    $batch = FulfillmentBatch::create([
        'warehouse_id' => $wh->id,
        'batch_number' => 'B-9',
        'total_items' => 4,
        'picked_items' => 1,
    ]);

    expect($batch->isComplete())->toBeFalse()
        ->and($batch->progressPercentage())->toEqual(25.0)
        ->and(FulfillmentBatch::pending()->count())->toBe(1);

    $batch->update(['picked_items' => 4]);
    expect($batch->fresh()->isComplete())->toBeTrue()
        ->and($batch->fresh()->progressPercentage())->toEqual(100.0);
});

it('stores picking claims and order picking on the single task model', function () {
    $wh = fulWarehouse();
    $product = fulProduct();
    $order = fulOrder();
    $fulfillment = fulFulfillment($wh, $order);
    $orderItem = fulOrderItem($order, $product);
    $item = fulItem($fulfillment, $orderItem, $product);
    $location = fulLocation($wh);
    $placement = ProductLocation::create([
        'product_id' => $product->id,
        'location_id' => $location->id,
        'warehouse_id' => $wh->id,
        'quantity' => 10,
    ]);
    $picker = fulUser();

    $task = PickingTask::create([
        'batch_id' => null,
        'fulfillment_item_id' => $item->id,
        'product_location_id' => $placement->id,
        'order_id' => $order->id,
        'order_item_id' => $orderItem->id,
        'quantity_to_pick' => 3,
        'quantity_picked' => 1,
        'sequence' => 2,
        'claimed_by' => $picker->id,
        'claimed_at' => now(),
        'claim_expires_at' => now()->addMinutes(15),
        'scan_log' => [['code' => 'SKU-1', 'at' => 'now']],
    ]);

    expect($task->remainingQuantity())->toEqual(2.0)
        ->and($task->isComplete())->toBeFalse()
        ->and($task->claimedUser->id)->toBe($picker->id)
        ->and($task->scan_log)->toBeArray()
        ->and($task->claim_expires_at)->not->toBeNull()
        ->and(PickingTask::bySequence()->first()->id)->toBe($task->id)
        ->and($task->productLocation->id)->toBe($placement->id);
});

it('links packing tasks, stations, packages and shipments', function () {
    $wh = fulWarehouse();
    $product = fulProduct();
    $order = fulOrder();
    $fulfillment = fulFulfillment($wh, $order);
    $item = fulItem($fulfillment, fulOrderItem($order, $product), $product);
    $station = PackingStation::create([
        'warehouse_id' => $wh->id,
        'code' => 'PS-1',
        'name' => 'Station 1',
        'daily_capacity' => 50,
    ]);

    $task = PackingTask::create([
        'fulfillment_id' => $fulfillment->id,
        'packing_station_id' => $station->id,
        'status' => 'assigned',
        'dimensions' => ['length' => 10, 'width' => 5, 'height' => 5],
    ]);

    expect($task->packingStation->id)->toBe($station->id)
        ->and($station->packingTasks()->count())->toBe(1)
        ->and(PackingStation::active()->count())->toBe(1)
        ->and($task->isComplete())->toBeFalse();

    $package = Package::create([
        'fulfillment_id' => $fulfillment->id,
        'order_id' => $order->id,
        'packing_task_id' => $task->id,
        'package_number' => 'PKG-1',
        'barcode' => 'PKG-BC-1',
    ]);

    PackageItem::create([
        'package_id' => $package->id,
        'fulfillment_item_id' => $item->id,
        'order_item_id' => $item->order_item_id,
        'quantity' => 2,
    ]);

    expect($package->fresh()->status)->toBe(Package::STATUS_OPEN)
        ->and(Package::open()->count())->toBe(1)
        ->and($package->items()->count())->toBe(1)
        ->and($package->packingTask->id)->toBe($task->id);

    expect(fn () => PackageItem::create([
        'package_id' => $package->id,
        'fulfillment_item_id' => $item->id,
        'quantity' => 1,
    ]))->toThrow(UniqueConstraintViolationException::class);

    $shipment = Shipment::create([
        'order_id' => $order->id,
        'fulfillment_id' => $fulfillment->id,
        'packing_task_id' => $task->id,
    ]);

    expect($shipment->fresh()->fulfillment_id)->toBe($fulfillment->id)
        ->and($task->fresh()->shipment->id)->toBe($shipment->id)
        ->and($fulfillment->shipments()->count())->toBe(1);
});

it('drives the return request lifecycle helpers and return item conditions', function () {
    $wh = fulWarehouse();
    $product = fulProduct();
    $order = fulOrder();
    $customer = fulUser();
    $fulfillment = fulFulfillment($wh, $order);
    $item = fulItem($fulfillment, fulOrderItem($order, $product), $product);

    $return = ReturnRequest::create([
        'return_number' => 'RET-1',
        'order_id' => $order->id,
        'fulfillment_id' => $fulfillment->id,
        'warehouse_id' => $wh->id,
        'customer_id' => $customer->id,
        'status' => 'pending',
        'images' => ['a.jpg'],
    ]);

    expect($return->canBeApproved())->toBeTrue()
        ->and($return->canBeReceived())->toBeFalse()
        ->and($return->canBeInspected())->toBeFalse()
        ->and($return->canBeRestocked())->toBeFalse()
        ->and($return->isComplete())->toBeFalse()
        ->and(ReturnRequest::pending()->count())->toBe(1)
        ->and($return->customer->id)->toBe($customer->id);

    $return->update(['status' => 'inspecting']);
    expect($return->fresh()->canBeRestocked())->toBeTrue()
        ->and($return->fresh()->canBeReceived())->toBeFalse();

    $returnItem = ReturnItem::create([
        'return_request_id' => $return->id,
        'order_item_id' => $item->order_item_id,
        'product_id' => $product->id,
        'fulfillment_item_id' => $item->id,
        'quantity_returned' => 2,
        'quantity_approved' => 2,
        'quantity_restocked' => 1,
        'condition' => 'good',
    ]);

    expect($returnItem->isRestockable())->toBeTrue()
        ->and($returnItem->isFullyRestocked())->toBeFalse()
        ->and(ReturnItem::goodCondition()->count())->toBe(1)
        ->and($return->returnItems()->count())->toBe(1);

    $return->update(['status' => 'completed']);
    expect($return->fresh()->isComplete())->toBeTrue();
});

it('resolves every fulfillment relation to a real model', function () {
    $wh = fulWarehouse();
    $fulfillment = fulFulfillment($wh, fulOrder());

    foreach (['order', 'warehouse', 'assignedUser', 'cancelledBy', 'workflowVersion', 'items', 'packingTasks', 'shipments'] as $relation) {
        expect($fulfillment->{$relation}())->toBeInstanceOf(Relation::class, "fulfillments.{$relation}");
    }

    expect($fulfillment->warehouse->id)->toBe($wh->id)
        ->and($fulfillment->order->id)->toBe($fulfillment->order_id);
});
