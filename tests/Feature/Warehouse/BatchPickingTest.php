<?php

// B9c6: batch (wave) picking. Legacy app/Services/Fulfillment/BatchPickingService.php (1223 lines).

use App\Enums\ItemType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Modules\Order\Models\Order;
use Modules\Order\Models\OrderProduct;
use Modules\Product\Models\Product;
use Modules\Users\Models\User;
use Modules\Warehouse\Exceptions\WmsConflictException;
use Modules\Warehouse\Models\Fulfillment;
use Modules\Warehouse\Models\FulfillmentBatch;
use Modules\Warehouse\Models\FulfillmentItem;
use Modules\Warehouse\Models\Location;
use Modules\Warehouse\Models\PickingTask;
use Modules\Warehouse\Models\ProductLocation;
use Modules\Warehouse\Models\Warehouse;
use Modules\Warehouse\Services\BatchPickingService;

uses(RefreshDatabase::class);

function bpsWarehouse(): Warehouse
{
    static $n = 0;
    $n++;

    // The first warehouse in a test is the ACTIVE default the service resolves
    // when no warehouse id is passed (legacy behaviour).
    return Warehouse::create([
        'code' => "BPSW{$n}",
        'name' => "Batch warehouse {$n}",
        'is_default' => Warehouse::where('is_default', true)->doesntExist(),
    ]);
}

function bpsProduct(): Product
{
    static $n = 0;
    $n++;

    return Product::create([
        'name' => ['en' => "Bps product {$n}", 'ar' => "منتج {$n}"],
        'slug' => "bps-product-{$n}",
        'description' => ['en' => 'd', 'ar' => 'و'],
        'price' => 100,
        'quantity' => 50,
        'status' => true,
        'product_type' => 'simple',
        'item_type' => ItemType::PHYSICAL,
        'sku' => "BPS-SKU-{$n}",
    ]);
}

function bpsLocation(Warehouse $wh, array $overrides = []): Location
{
    static $n = 0;
    $n++;

    return Location::create(array_merge([
        'warehouse_id' => $wh->id,
        'code' => "BPS-BIN-{$n}",
        'name' => "Bin {$n}",
        'barcode' => "BPS-LOC-BC-{$n}",
        'status' => 'active',
        'type' => 'storage',
        'priority' => 1,
    ], $overrides));
}

function bpsPlacement(Warehouse $wh, Product $product, Location $location, int $quantity = 20): ProductLocation
{
    return ProductLocation::create([
        'product_id' => $product->id,
        'location_id' => $location->id,
        'warehouse_id' => $wh->id,
        'quantity' => $quantity,
    ]);
}

function bpsOrder(string $status = 'processing'): Order
{
    static $n = 0;
    $n++;

    return Order::create([
        'user_id' => User::factory()->create(['type' => 'customer', 'email' => "bps{$n}@example.test"])->id,
        'name' => 'Mohammed',
        'user_phone' => '+201151410813',
        'status' => $status,
        'price' => 100,
        'total_price' => 100,
        'shipping_type' => 'local',
    ]);
}

function bpsFulfillment(Order $order, Warehouse $wh, string $status = 'pending'): Fulfillment
{
    static $n = 0;
    $n++;

    return Fulfillment::create([
        'order_id' => $order->id,
        'warehouse_id' => $wh->id,
        'warehouse_code' => $wh->code,
        'warehouse_name' => $wh->name,
        'fulfillment_number' => 'BPS-'.$n,
        'status' => $status,
        'priority' => 'normal',
    ]);
}

function bpsItem(Fulfillment $fulfillment, Product $product, ?ProductLocation $placement, float $quantity = 2, float $picked = 0): FulfillmentItem
{
    static $n = 0;
    $n++;

    $order = $fulfillment->order;
    $orderItem = OrderProduct::create([
        'order_id' => $order->id,
        'product_id' => $product->id,
        'product_name' => $product->name,
        'product_quantity' => (int) $quantity,
        'product_price' => 100,
        'product_total_price' => 100 * $quantity,
        'item_type' => ItemType::PHYSICAL,
    ]);

    return FulfillmentItem::create([
        'fulfillment_id' => $fulfillment->id,
        'order_item_id' => $orderItem->id,
        'product_id' => $product->id,
        'product_location_id' => $placement?->id,
        'quantity' => $quantity,
        'quantity_picked' => $picked,
        'status' => $picked >= $quantity ? 'picked' : 'pending',
    ]);
}

function bpsUser(?int $warehouseId = null): User
{
    static $n = 0;
    $n++;

    return User::factory()->create([
        'type' => 'admin',
        'email' => "bpspicker{$n}@example.test",
        'warehouse_id' => $warehouseId,
    ]);
}

function bpsService(): BatchPickingService
{
    return app(BatchPickingService::class);
}

it('creates a batch with one task per pickable item and moves the fulfillments to picking', function () {
    $wh = bpsWarehouse();
    $product = bpsProduct();
    $location = bpsLocation($wh);
    $placement = bpsPlacement($wh, $product, $location);
    $order = bpsOrder();
    $first = bpsFulfillment($order, $wh);
    $second = bpsFulfillment($order, $wh);
    $firstItem = bpsItem($first, $product, $placement, 2);
    $secondItem = bpsItem($second, $product, $placement, 3);

    $batch = bpsService()->createBatchFromFulfillments(new Collection([$first, $second]));

    expect($batch->status)->toBe('pending')
        ->and((int) $batch->total_items)->toBe(2)
        ->and($batch->warehouse_id)->toBe($wh->id)
        ->and($batch->batch_number)->toStartWith('BATCH-')
        ->and($batch->pickingTasks)->toHaveCount(2)
        ->and($batch->pickingTasks->pluck('sequence')->all())->toBe([1, 2])
        ->and($batch->pickingTasks->pluck('fulfillment_item_id')->sort()->values()->all())
        ->toBe(collect([$firstItem->id, $secondItem->id])->sort()->values()->all())
        ->and($first->fresh()->status)->toBe('picking')
        ->and($second->fresh()->status)->toBe('picking');
});

it('carries only the remaining quantity into the task and skips finished items', function () {
    $wh = bpsWarehouse();
    $product = bpsProduct();
    $location = bpsLocation($wh);
    $placement = bpsPlacement($wh, $product, $location);
    $order = bpsOrder();
    $fulfillment = bpsFulfillment($order, $wh);
    $partial = bpsItem($fulfillment, $product, $placement, 5, 2);

    $batch = bpsService()->createBatchFromFulfillments(new Collection([$fulfillment]));

    expect($batch->pickingTasks)->toHaveCount(1)
        ->and((float) $batch->pickingTasks->first()->quantity_to_pick)->toBe(3.0)
        ->and($batch->pickingTasks->first()->fulfillment_item_id)->toBe($partial->id);
});

it('assigns a placement to an item that has none, and refuses a batch with nothing pickable', function () {
    $wh = bpsWarehouse();
    $product = bpsProduct();
    $location = bpsLocation($wh);
    $placement = bpsPlacement($wh, $product, $location, 30);
    $order = bpsOrder();
    $fulfillment = bpsFulfillment($order, $wh);
    $item = bpsItem($fulfillment, $product, null, 4);

    $batch = bpsService()->createBatchFromFulfillments(new Collection([$fulfillment]));

    expect($item->fresh()->product_location_id)->toBe($placement->id)
        ->and((float) $batch->pickingTasks->first()->quantity_to_pick)->toBe(4.0);

    $done = bpsFulfillment(bpsOrder(), $wh);
    bpsItem($done, $product, $placement, 2, 2);

    expect(fn () => bpsService()->createBatchFromFulfillments(new Collection([$done])))
        ->toThrow(InvalidArgumentException::class, __('wms.batch.zero_pickable'));
});

it('replays an idempotency key and refuses a key bound to another warehouse', function () {
    $wh = bpsWarehouse();
    $other = bpsWarehouse();
    $product = bpsProduct();
    $location = bpsLocation($wh);
    $placement = bpsPlacement($wh, $product, $location);
    $fulfillment = bpsFulfillment(bpsOrder(), $wh);
    bpsItem($fulfillment, $product, $placement, 2);

    $first = bpsService()->createBatchFromFulfillments(new Collection([$fulfillment]), $wh->id, 'wave', 'bps-key-1');
    $replay = bpsService()->createBatchFromFulfillments(new Collection([$fulfillment->fresh()]), $wh->id, 'wave', 'bps-key-1');

    expect($replay->id)->toBe($first->id)
        ->and(FulfillmentBatch::count())->toBe(1);

    expect(fn () => bpsService()->createBatchFromFulfillments(new Collection([$fulfillment->fresh()]), $other->id, 'wave', 'bps-key-1'))
        ->toThrow(RuntimeException::class, __('wms.batch.key_warehouse', ['warehouse' => $wh->id, 'expected' => $other->id]));
});

it('refuses mixed scope and non-pending fulfillments', function () {
    $wh = bpsWarehouse();
    $product = bpsProduct();
    $location = bpsLocation($wh);
    $placement = bpsPlacement($wh, $product, $location);

    $first = bpsFulfillment(bpsOrder('processing'), $wh);
    bpsItem($first, $product, $placement, 2);
    $otherStage = bpsFulfillment(bpsOrder('confirmed'), $wh);
    bpsItem($otherStage, $product, $placement, 2);

    expect(fn () => bpsService()->createBatchFromFulfillments(new Collection([$first, $otherStage])))
        ->toThrow(RuntimeException::class);

    $alreadyPicking = bpsFulfillment(bpsOrder('processing'), $wh, 'picking');
    bpsItem($alreadyPicking, $product, $placement, 2);

    expect(fn () => bpsService()->createBatchFromFulfillments(new Collection([$alreadyPicking])))
        ->toThrow(RuntimeException::class, __('wms.batch.scope_status', ['id' => $alreadyPicking->id, 'status' => 'picking']));
});

it('refuses an item that already has an open task', function () {
    $wh = bpsWarehouse();
    $product = bpsProduct();
    $location = bpsLocation($wh);
    $placement = bpsPlacement($wh, $product, $location);
    $fulfillment = bpsFulfillment(bpsOrder(), $wh);
    $item = bpsItem($fulfillment, $product, $placement, 2);

    PickingTask::create([
        'batch_id' => null,
        'fulfillment_item_id' => $item->id,
        'product_location_id' => $placement->id,
        'quantity_to_pick' => 2,
        'quantity_picked' => 0,
        'status' => 'pending',
        'sequence' => 1,
    ]);

    expect(fn () => bpsService()->createBatchFromFulfillments(new Collection([$fulfillment])))
        ->toThrow(RuntimeException::class);
});

it('assigns, reassigns and refuses a second worker without the override', function () {
    $wh = bpsWarehouse();
    $product = bpsProduct();
    $location = bpsLocation($wh);
    $placement = bpsPlacement($wh, $product, $location);
    $fulfillment = bpsFulfillment(bpsOrder(), $wh);
    bpsItem($fulfillment, $product, $placement, 2);
    $batch = bpsService()->createBatchFromFulfillments(new Collection([$fulfillment]));

    $first = bpsUser();
    $second = bpsUser();

    $assigned = bpsService()->assignBatch($batch, $first->id);
    expect($assigned->status)->toBe('assigned')
        ->and((int) $assigned->assigned_to)->toBe($first->id);

    expect(bpsService()->assignBatch($assigned, $first->id)->assigned_to)->toBe($first->id);

    expect(fn () => bpsService()->assignBatch($assigned, $second->id))
        ->toThrow(WmsConflictException::class);

    $reassigned = bpsService()->assignBatch($assigned, $second->id, true);
    expect((int) $reassigned->assigned_to)->toBe($second->id);
});

it('refuses a worker homed in another warehouse', function () {
    $wh = bpsWarehouse();
    $other = bpsWarehouse();
    $product = bpsProduct();
    $location = bpsLocation($wh);
    $placement = bpsPlacement($wh, $product, $location);
    $fulfillment = bpsFulfillment(bpsOrder(), $wh);
    bpsItem($fulfillment, $product, $placement, 2);
    $batch = bpsService()->createBatchFromFulfillments(new Collection([$fulfillment]));

    $foreign = bpsUser($other->id);

    expect(fn () => bpsService()->assignBatch($batch, $foreign->id))
        ->toThrow(RuntimeException::class, __('wms.batch.assignee_warehouse', ['user' => $foreign->id, 'warehouse' => $wh->id]));
});

it('starts picking only from assigned', function () {
    $wh = bpsWarehouse();
    $product = bpsProduct();
    $location = bpsLocation($wh);
    $placement = bpsPlacement($wh, $product, $location);
    $fulfillment = bpsFulfillment(bpsOrder(), $wh);
    bpsItem($fulfillment, $product, $placement, 2);
    $batch = bpsService()->createBatchFromFulfillments(new Collection([$fulfillment]));

    expect(fn () => bpsService()->startPicking($batch))
        ->toThrow(RuntimeException::class, __('wms.batch.start_status', ['status' => 'pending']));

    $started = bpsService()->startPicking(bpsService()->assignBatch($batch, bpsUser()->id));

    expect($started->status)->toBe('picking')
        ->and($started->started_at)->not->toBeNull();
});

it('records picks, mirrors the item, ignores a replayed op_seq and completes the batch', function () {
    $wh = bpsWarehouse();
    $product = bpsProduct();
    $location = bpsLocation($wh);
    $placement = bpsPlacement($wh, $product, $location);
    $fulfillment = bpsFulfillment(bpsOrder(), $wh);
    $item = bpsItem($fulfillment, $product, $placement, 3);
    $batch = bpsService()->createBatchFromFulfillments(new Collection([$fulfillment]));
    $task = $batch->pickingTasks->first();
    $picker = bpsUser();
    // Direct quantity entry shares confirm()'s authority: the task must be claimed first.
    $task->update(['status' => 'assigned', 'claimed_by' => $picker->id]);

    $partial = bpsService()->recordPick($task->fresh(), 1, null, $picker->id, false, 1);

    expect((float) $partial->quantity_picked)->toBe(1.0)
        ->and($partial->status)->toBe('picking')
        ->and((float) $item->fresh()->quantity_picked)->toBe(1.0)
        ->and($item->fresh()->status)->toBe('picking');

    $replay = bpsService()->recordPick($partial, 1, null, $picker->id, false, 1);
    expect((float) $replay->quantity_picked)->toBe(1.0);

    $done = bpsService()->recordPick($replay, 2, 'last two', $picker->id, false, 2);

    expect((float) $done->quantity_picked)->toBe(3.0)
        ->and($done->status)->toBe('picked')
        ->and($done->picked_at)->not->toBeNull()
        ->and($done->notes)->toBe('last two')
        ->and($item->fresh()->status)->toBe('picked')
        ->and($batch->fresh()->status)->toBe('completed')
        ->and($batch->fresh()->completed_at)->not->toBeNull()
        ->and($fulfillment->fresh()->status)->toBe('picked');
});

it('guards record pick against terminal tasks, foreign claims and over-quantity', function () {
    $wh = bpsWarehouse();
    $product = bpsProduct();
    $location = bpsLocation($wh);
    $placement = bpsPlacement($wh, $product, $location);
    $fulfillment = bpsFulfillment(bpsOrder(), $wh);
    bpsItem($fulfillment, $product, $placement, 2);
    $batch = bpsService()->createBatchFromFulfillments(new Collection([$fulfillment]));
    $task = $batch->pickingTasks->first();
    $owner = bpsUser();
    $other = bpsUser();
    $task->update(['status' => 'assigned', 'claimed_by' => $owner->id]);

    expect(fn () => bpsService()->recordPick($task->fresh(), 1, null, $other->id))
        ->toThrow(Exception::class, __('wms.batch.claimed_other', ['id' => $task->id]));

    expect(fn () => bpsService()->recordPick($task->fresh(), 5, null, $owner->id))
        ->toThrow(Exception::class);

    expect(fn () => bpsService()->recordPick($task->fresh(), 0, null, $owner->id))
        ->toThrow(Exception::class, __('wms.batch.pick_positive'));

    $task->update(['status' => 'picked']);

    expect(fn () => bpsService()->recordPick($task->fresh(), 1, null, $owner->id, true))
        ->toThrow(Exception::class, __('wms.batch.record_pick_status', ['id' => $task->id, 'status' => 'picked']));
});

it('completes strictly only when every task is picked', function () {
    $wh = bpsWarehouse();
    $product = bpsProduct();
    $location = bpsLocation($wh);
    $placement = bpsPlacement($wh, $product, $location);
    $fulfillment = bpsFulfillment(bpsOrder(), $wh);
    bpsItem($fulfillment, $product, $placement, 2);
    $batch = bpsService()->createBatchFromFulfillments(new Collection([$fulfillment]));
    $picker = bpsUser();
    $assigned = bpsService()->assignBatch($batch, $picker->id);

    expect(fn () => bpsService()->completeBatch($assigned))
        ->toThrow(RuntimeException::class, __('wms.batch.incomplete', ['id' => $assigned->id, 'picked' => 0, 'total' => 1]));

    $assigned->pickingTasks->first()->update(['status' => 'assigned', 'claimed_by' => $picker->id]);
    bpsService()->recordPick($assigned->pickingTasks->first()->fresh(), 2, null, $picker->id);
    $completed = bpsService()->completeBatch($assigned->fresh());

    expect($completed->status)->toBe('completed')
        ->and(bpsService()->completeBatch($completed)->status)->toBe('completed');
});

it('skips, retries and cancels a batch', function () {
    $wh = bpsWarehouse();
    $product = bpsProduct();
    $location = bpsLocation($wh);
    $placement = bpsPlacement($wh, $product, $location);
    $fulfillment = bpsFulfillment(bpsOrder(), $wh);
    $item = bpsItem($fulfillment, $product, $placement, 4);
    $batch = bpsService()->createBatchFromFulfillments(new Collection([$fulfillment]));
    $task = $batch->pickingTasks->first();

    expect(fn () => bpsService()->skipTask($task, '  '))
        ->toThrow(InvalidArgumentException::class, __('wms.batch.skip_reason'));

    $skipped = bpsService()->skipTask($task, 'damaged');
    expect($skipped->status)->toBe('skipped')
        ->and($skipped->notes)->toBe('damaged');

    expect(fn () => bpsService()->skipTask($skipped, 'again'))
        ->toThrow(RuntimeException::class);

    $replacements = bpsService()->retrySkippedTasks($batch->fresh(), 'restocked');

    expect($replacements)->toHaveCount(1)
        ->and((float) $replacements[0]->quantity_to_pick)->toBe(4.0)
        ->and($replacements[0]->notes)->toBe('Retry: restocked')
        ->and($replacements[0]->sequence)->toBe(2)
        ->and($replacements[0]->fulfillment_item_id)->toBe($item->id);

    expect(fn () => bpsService()->retrySkippedTasks($batch->fresh(), 'again'))
        ->toThrow(WmsConflictException::class);

    $cancelled = bpsService()->cancelBatch($batch->fresh(), 'customer cancelled');

    expect($cancelled->status)->toBe('cancelled')
        ->and($cancelled->cancelled_at)->not->toBeNull()
        ->and($cancelled->notes)->toBe('customer cancelled')
        ->and(PickingTask::where('batch_id', $batch->id)->whereIn('status', ['pending', 'assigned', 'picking'])->count())->toBe(0);

    expect(fn () => bpsService()->cancelBatch($cancelled, 'again'))
        ->toThrow(Exception::class, __('wms.batch.cancel_status', ['status' => 'cancelled']));
});

it('distributes a consolidated location scan across the tasks in sequence', function () {
    $wh = bpsWarehouse();
    $product = bpsProduct();
    $location = bpsLocation($wh);
    $placement = bpsPlacement($wh, $product, $location, 40);
    $first = bpsFulfillment(bpsOrder(), $wh);
    $second = bpsFulfillment(bpsOrder(), $wh);
    $firstItem = bpsItem($first, $product, $placement, 2);
    $secondItem = bpsItem($second, $product, $placement, 2);
    $batch = bpsService()->createBatchFromFulfillments(new Collection([$first, $second]));
    $picker = bpsUser();

    $result = bpsService()->confirmLocationPick($batch, [
        'location' => $location->barcode,
        'product' => $product->sku,
        'quantity' => 3,
        'op_seq' => 1,
    ], $picker->id);

    expect((float) $result['total_picked_now'])->toBe(3.0)
        ->and($result['tasks_completed_count'])->toBe(1)
        ->and($result['updated_task_ids'])->toHaveCount(2)
        ->and((float) $firstItem->fresh()->quantity_picked)->toBe(2.0)
        ->and((float) $secondItem->fresh()->quantity_picked)->toBe(1.0)
        ->and((float) $result['remaining_at_location'])->toBe(1.0)
        // The partially picked task is now `picking`, so no pending task is left.
        ->and($result['next_task'])->toBeNull();

    $replay = bpsService()->confirmLocationPick($batch->fresh(), [
        'location' => $location->barcode,
        'product' => $product->sku,
        'quantity' => 3,
        'op_seq' => 1,
    ], $picker->id);

    expect((float) $replay['total_picked_now'])->toBe(0.0)
        ->and((float) $secondItem->fresh()->quantity_picked)->toBe(1.0);
});

it('rejects a consolidated scan for the wrong location or beyond the remaining quantity', function () {
    $wh = bpsWarehouse();
    $product = bpsProduct();
    $location = bpsLocation($wh);
    $elsewhere = bpsLocation($wh);
    $placement = bpsPlacement($wh, $product, $location);
    $fulfillment = bpsFulfillment(bpsOrder(), $wh);
    bpsItem($fulfillment, $product, $placement, 2);
    $batch = bpsService()->createBatchFromFulfillments(new Collection([$fulfillment]));
    $picker = bpsUser();

    expect(fn () => bpsService()->confirmLocationPick($batch, [
        'location' => $elsewhere->barcode, 'product' => $product->sku, 'quantity' => 1, 'op_seq' => 1,
    ], $picker->id))->toThrow(RuntimeException::class, __('wms.batch.location_no_tasks'));

    expect(fn () => bpsService()->confirmLocationPick($batch, [
        'location' => $location->barcode, 'product' => $product->sku, 'quantity' => 9, 'op_seq' => 1,
    ], $picker->id))->toThrow(RuntimeException::class);
});

it('reports consolidated work on the next task and lists pending fulfillments', function () {
    $wh = bpsWarehouse();
    $product = bpsProduct();
    $location = bpsLocation($wh);
    $placement = bpsPlacement($wh, $product, $location);
    $first = bpsFulfillment(bpsOrder(), $wh);
    $second = bpsFulfillment(bpsOrder(), $wh);
    bpsItem($first, $product, $placement, 2);
    bpsItem($second, $product, $placement, 3);

    $pending = bpsService()->getPendingFulfillments($wh->id);
    expect($pending)->toHaveCount(2);

    $batch = bpsService()->createBatchFromFulfillments(new Collection([$first, $second]));
    $next = bpsService()->getNextTask($batch);

    expect($next)->not->toBeNull()
        ->and($next->consolidated_info['is_consolidated'])->toBeTrue()
        ->and($next->consolidated_info['total_quantity'])->toBe(5.0)
        ->and($next->consolidated_info['orders_count'])->toBe(2)
        ->and($next->consolidated_info['task_ids'])->toHaveCount(2);
});
