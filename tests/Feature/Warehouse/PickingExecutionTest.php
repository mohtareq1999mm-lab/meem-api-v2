<?php

// B9c5: the shared picking engine. Legacy app/Services/Fulfillment/PickingExecutionService.php (458 lines).

use App\Enums\ItemType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Order\Models\Order;
use Modules\Order\Models\OrderProduct;
use Modules\Product\Models\Product;
use Modules\Users\Models\User;
use Modules\Warehouse\Exceptions\PickingValidationException;
use Modules\Warehouse\Models\Fulfillment;
use Modules\Warehouse\Models\FulfillmentItem;
use Modules\Warehouse\Models\Location;
use Modules\Warehouse\Models\PickingTask;
use Modules\Warehouse\Models\ProductLocation;
use Modules\Warehouse\Models\Warehouse;
use Modules\Warehouse\Services\PickingExecutionService;

uses(RefreshDatabase::class);

function pexWarehouse(): Warehouse
{
    static $n = 0;
    $n++;

    return Warehouse::create(['code' => "PEXW{$n}", 'name' => "Exec warehouse {$n}"]);
}

function pexProduct(): Product
{
    static $n = 0;
    $n++;

    return Product::create([
        'name' => ['en' => "Pex product {$n}", 'ar' => "منتج {$n}"],
        'slug' => "pex-product-{$n}",
        'description' => ['en' => 'd', 'ar' => 'و'],
        'price' => 100,
        'quantity' => 20,
        'status' => true,
        'product_type' => 'simple',
        'item_type' => ItemType::PHYSICAL,
        'sku' => "PEX-SKU-{$n}",
    ]);
}

function pexLocation(Warehouse $wh, array $overrides = []): Location
{
    static $n = 0;
    $n++;

    return Location::create(array_merge([
        'warehouse_id' => $wh->id,
        'code' => "PEX-BIN-{$n}",
        'name' => "Bin {$n}",
        'barcode' => "PEX-LOC-BC-{$n}",
        'status' => 'active',
        'type' => 'storage',
        'priority' => 1,
    ], $overrides));
}

function pexPlacement(Warehouse $wh, Product $product, Location $location, int $quantity = 10): ProductLocation
{
    return ProductLocation::create([
        'product_id' => $product->id,
        'location_id' => $location->id,
        'warehouse_id' => $wh->id,
        'quantity' => $quantity,
    ]);
}

function pexTask(Warehouse $wh, Product $product, Location $location, ProductLocation $placement, float $quantity = 3): PickingTask
{
    static $n = 0;
    $n++;

    $order = Order::create([
        'user_id' => User::factory()->create(['type' => 'customer', 'email' => "pex{$n}@example.test"])->id,
        'name' => 'Mohammed',
        'user_phone' => '+201151410813',
        'status' => 'processing',
        'price' => 100,
        'total_price' => 100,
        'shipping_type' => 'local',
    ]);

    $orderItem = OrderProduct::create([
        'order_id' => $order->id,
        'product_id' => $product->id,
        'product_name' => $product->name,
        'product_quantity' => (int) $quantity,
        'product_price' => 100,
        'product_total_price' => 100 * $quantity,
        'item_type' => ItemType::PHYSICAL,
    ]);

    $fulfillment = Fulfillment::create([
        'order_id' => $order->id,
        'warehouse_id' => $wh->id,
        'warehouse_code' => $wh->code,
        'warehouse_name' => $wh->name,
        'fulfillment_number' => 'PEX-'.$n,
        'status' => 'picking',
        'priority' => 'normal',
    ]);

    $item = FulfillmentItem::create([
        'fulfillment_id' => $fulfillment->id,
        'order_item_id' => $orderItem->id,
        'product_id' => $product->id,
        'product_location_id' => $placement->id,
        'quantity' => $quantity,
        'quantity_picked' => 0,
        'status' => 'pending',
    ]);

    return PickingTask::create([
        'batch_id' => null,
        'fulfillment_item_id' => $item->id,
        'product_location_id' => $placement->id,
        'order_id' => $order->id,
        'order_item_id' => $orderItem->id,
        'quantity_to_pick' => $quantity,
        'quantity_picked' => 0,
        'status' => 'pending',
        'sequence' => 1,
    ]);
}

function pexPicker(): User
{
    static $n = 0;
    $n++;

    return User::factory()->create(['type' => 'admin', 'email' => "pexpicker{$n}@example.test"]);
}

function pexService(): PickingExecutionService
{
    return app(PickingExecutionService::class);
}

it('lets exactly one worker claim a pending task and marks the item as picking', function () {
    $wh = pexWarehouse();
    $product = pexProduct();
    $location = pexLocation($wh);
    $task = pexTask($wh, $product, $location, pexPlacement($wh, $product, $location));
    $picker = pexPicker();

    $claimed = pexService()->claim($task, $picker->id);

    expect($claimed->status)->toBe('assigned')
        ->and($claimed->claimed_by)->toBe($picker->id)
        ->and($claimed->claimed_at)->not->toBeNull()
        ->and($claimed->claim_expires_at)->not->toBeNull()
        ->and($claimed->fulfillmentItem->fresh()->status)->toBe('picking');
});

it('refuses a second worker and refreshes the same worker lease', function () {
    $wh = pexWarehouse();
    $product = pexProduct();
    $location = pexLocation($wh);
    $task = pexTask($wh, $product, $location, pexPlacement($wh, $product, $location));
    $first = pexPicker();
    $second = pexPicker();

    $claimed = pexService()->claim($task, $first->id);

    expect(fn () => pexService()->claim($claimed, $second->id))
        ->toThrow(RuntimeException::class, __('wms.picking.already_claimed', ['id' => $claimed->id, 'status' => 'assigned']));

    $before = $claimed->claim_expires_at;
    $refreshed = pexService()->claim($claimed, $first->id, 60);

    expect($refreshed->claimed_by)->toBe($first->id)
        ->and($refreshed->claim_expires_at->greaterThan($before))->toBeTrue();
});

it('never reopens a terminal task even with override', function () {
    $wh = pexWarehouse();
    $product = pexProduct();
    $location = pexLocation($wh);
    $task = pexTask($wh, $product, $location, pexPlacement($wh, $product, $location));
    $task->update(['status' => 'picked']);
    $picker = pexPicker();

    expect(fn () => pexService()->claim($task->fresh(), $picker->id, null, true))
        ->toThrow(RuntimeException::class, __('wms.picking.claim_terminal_exec', ['id' => $task->id, 'status' => 'picked']));

    expect(fn () => pexService()->releaseClaim($task->fresh(), $picker->id, true))
        ->toThrow(RuntimeException::class, __('wms.picking.release_terminal', ['id' => $task->id, 'status' => 'picked']));
});

it('releases a claim back to the pool and refuses another worker without override', function () {
    $wh = pexWarehouse();
    $product = pexProduct();
    $location = pexLocation($wh);
    $task = pexTask($wh, $product, $location, pexPlacement($wh, $product, $location));
    $owner = pexPicker();
    $other = pexPicker();

    $claimed = pexService()->claim($task, $owner->id);

    expect(fn () => pexService()->releaseClaim($claimed, $other->id))
        ->toThrow(RuntimeException::class, __('wms.picking.claimed_other', ['id' => $claimed->id]));

    $released = pexService()->releaseClaim($claimed, $owner->id);

    expect($released->status)->toBe('pending')
        ->and($released->claimed_by)->toBeNull()
        ->and($released->claim_expires_at)->toBeNull();
});

it('confirms a pick with matching scans and keeps the task open until the quantity is complete', function () {
    $wh = pexWarehouse();
    $product = pexProduct();
    $location = pexLocation($wh);
    $task = pexTask($wh, $product, $location, pexPlacement($wh, $product, $location), 5);
    $picker = pexPicker();
    $claimed = pexService()->claim($task, $picker->id);

    $partial = pexService()->confirm($claimed, [
        'location' => $location->barcode,
        'product' => $product->sku,
        'quantity' => 2,
        'op_seq' => 1,
    ], $picker->id);

    expect((float) $partial->quantity_picked)->toBe(2.0)
        ->and($partial->status)->toBe('picking')
        ->and($partial->op_seq)->toBe(1)
        ->and($partial->scan_log)->toHaveCount(1);

    $done = pexService()->confirm($partial, [
        'location' => $location->barcode,
        'product' => $product->sku,
        'quantity' => 3,
        'op_seq' => 2,
    ], $picker->id);

    expect((float) $done->quantity_picked)->toBe(5.0)
        ->and($done->status)->toBe('picked')
        ->and($done->picked_at)->not->toBeNull()
        ->and($done->fulfillmentItem->fresh()->status)->toBe('picked')
        ->and((float) $done->fulfillmentItem->fresh()->quantity_picked)->toBe(5.0);
});

it('ignores a replayed op_seq', function () {
    $wh = pexWarehouse();
    $product = pexProduct();
    $location = pexLocation($wh);
    $task = pexTask($wh, $product, $location, pexPlacement($wh, $product, $location), 4);
    $picker = pexPicker();
    $claimed = pexService()->claim($task, $picker->id);
    $scan = ['location' => $location->barcode, 'product' => $product->sku, 'quantity' => 1, 'op_seq' => 7];

    $first = pexService()->confirm($claimed, $scan, $picker->id);
    $replay = pexService()->confirm($first, $scan, $picker->id);

    expect((float) $replay->quantity_picked)->toBe(1.0)
        ->and($replay->scan_log)->toHaveCount(1);
});

it('rejects wrong location, wrong product and over-quantity scans', function () {
    $wh = pexWarehouse();
    $product = pexProduct();
    $other = pexProduct();
    $location = pexLocation($wh);
    $elsewhere = pexLocation($wh);
    $task = pexTask($wh, $product, $location, pexPlacement($wh, $product, $location), 2);
    $picker = pexPicker();
    $claimed = pexService()->claim($task, $picker->id);

    $base = ['product' => $product->sku, 'quantity' => 1, 'op_seq' => 0];

    expect(fn () => pexService()->confirm($claimed, ['location' => $elsewhere->barcode] + $base, $picker->id))
        ->toThrow(PickingValidationException::class);

    expect(fn () => pexService()->confirm($claimed, ['location' => $location->barcode, 'product' => $other->sku, 'quantity' => 1, 'op_seq' => 0], $picker->id))
        ->toThrow(PickingValidationException::class);

    expect(fn () => pexService()->confirm($claimed, ['location' => $location->barcode, 'product' => $product->sku, 'quantity' => 99, 'op_seq' => 0], $picker->id))
        ->toThrow(PickingValidationException::class);

    expect((float) $claimed->fresh()->quantity_picked)->toBe(0.0);
});

it('rejects a confirm on a task nobody claimed', function () {
    $wh = pexWarehouse();
    $product = pexProduct();
    $location = pexLocation($wh);
    $task = pexTask($wh, $product, $location, pexPlacement($wh, $product, $location));
    $picker = pexPicker();

    expect(fn () => pexService()->confirm($task, [
        'location' => $location->barcode, 'product' => $product->sku, 'quantity' => 1, 'op_seq' => 0,
    ], $picker->id))->toThrow(PickingValidationException::class);
});

it('reallocates to another placement in the same warehouse and refuses a foreign one', function () {
    $wh = pexWarehouse();
    $otherWh = pexWarehouse();
    $product = pexProduct();
    $location = pexLocation($wh);
    $target = pexLocation($wh);
    $foreignLocation = pexLocation($otherWh);
    $task = pexTask($wh, $product, $location, pexPlacement($wh, $product, $location));
    $targetPlacement = pexPlacement($wh, $product, $target);
    $foreignPlacement = pexPlacement($otherWh, $product, $foreignLocation);

    $moved = pexService()->reallocateTask($task, $targetPlacement->id);
    expect($moved->product_location_id)->toBe($targetPlacement->id);

    expect(fn () => pexService()->reallocateTask($moved, $foreignPlacement->id))
        ->toThrow(RuntimeException::class, __('wms.picking.reallocate_warehouse'));
});

it('sweeps only claims whose lease actually expired', function () {
    $wh = pexWarehouse();
    $product = pexProduct();
    $location = pexLocation($wh);
    $picker = pexPicker();

    $expired = pexTask($wh, $product, $location, pexPlacement($wh, $product, $location));
    $expired->update([
        'status' => 'assigned', 'claimed_by' => $picker->id,
        'claimed_at' => now()->subHour(), 'claim_expires_at' => now()->subMinute(),
    ]);

    $live = pexTask($wh, $product, $location, pexPlacement($wh, $product, $location));
    $live->update([
        'status' => 'assigned', 'claimed_by' => $picker->id,
        'claimed_at' => now(), 'claim_expires_at' => now()->addMinutes(15),
    ]);

    $count = pexService()->sweepExpiredClaims();

    expect($count)->toBe(1)
        ->and($expired->fresh()->status)->toBe('pending')
        ->and($expired->fresh()->claimed_by)->toBeNull()
        ->and($live->fresh()->status)->toBe('assigned');
});
