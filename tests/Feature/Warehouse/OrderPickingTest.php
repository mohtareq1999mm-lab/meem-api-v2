<?php

// B9c4: single-order picking. Legacy app/Services/Fulfillment/OrderPickingService.php (255 lines).

use App\Enums\ItemType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Order\Models\Order;
use Modules\Order\Models\OrderProduct;
use Modules\Product\Models\Product;
use Modules\Users\Models\User;
use Modules\Warehouse\Models\Fulfillment;
use Modules\Warehouse\Models\FulfillmentItem;
use Modules\Warehouse\Models\Location;
use Modules\Warehouse\Models\PickingTask;
use Modules\Warehouse\Models\ProductLocation;
use Modules\Warehouse\Models\Warehouse;
use Modules\Warehouse\Services\OrderPickingService;

uses(RefreshDatabase::class);

function opsWarehouse(): Warehouse
{
    static $n = 0;
    $n++;

    return Warehouse::create(['code' => "OPSW{$n}", 'name' => "Picking warehouse {$n}"]);
}

function opsProduct(int $quantity = 10): Product
{
    static $n = 0;
    $n++;

    return Product::create([
        'name' => ['en' => "Ops product {$n}", 'ar' => "منتج {$n}"],
        'slug' => "ops-product-{$n}",
        'description' => ['en' => 'd', 'ar' => 'و'],
        'price' => 100,
        'quantity' => $quantity,
        'status' => true,
        'product_type' => 'simple',
        'item_type' => ItemType::PHYSICAL,
        'sku' => "OPS-SKU-{$n}",
    ]);
}

function opsOrder(): Order
{
    static $n = 0;
    $n++;

    return Order::create([
        'user_id' => User::factory()->create(['type' => 'customer', 'email' => "ops{$n}@example.test"])->id,
        'name' => 'Mohammed',
        'user_phone' => '+201151410813',
        'status' => 'processing',
        'price' => 100,
        'total_price' => 100,
        'shipping_type' => 'local',
    ]);
}

function opsPlacement(Warehouse $wh, Product $product, int $quantity): ProductLocation
{
    static $n = 0;
    $n++;
    $location = Location::create(['warehouse_id' => $wh->id, 'code' => "OPS-BIN-{$n}", 'name' => "Bin {$n}", 'priority' => 1]);

    return ProductLocation::create([
        'product_id' => $product->id,
        'location_id' => $location->id,
        'warehouse_id' => $wh->id,
        'quantity' => $quantity,
    ]);
}

function opsFulfillment(Warehouse $wh, Order $order, string $status = 'pending'): Fulfillment
{
    static $n = 0;
    $n++;

    return Fulfillment::create([
        'order_id' => $order->id,
        'warehouse_id' => $wh->id,
        'warehouse_code' => $wh->code,
        'warehouse_name' => $wh->name,
        'fulfillment_number' => 'OPS-'.$n,
        'status' => $status,
        'priority' => 'normal',
    ]);
}

function opsItem(Fulfillment $fulfillment, Product $product, int $quantity, ?ProductLocation $placement = null): FulfillmentItem
{
    static $n = 0;
    $n++;

    $orderItem = OrderProduct::create([
        'order_id' => $fulfillment->order_id,
        'product_id' => $product->id,
        'product_name' => $product->name,
        'product_quantity' => $quantity,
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
        'quantity_picked' => 0,
        'status' => 'pending',
    ]);
}

function opsService(): OrderPickingService
{
    return app(OrderPickingService::class);
}

it('creates one pending task per allocated item and moves the fulfillment to picking', function () {
    $wh = opsWarehouse();
    $product = opsProduct();
    $fulfillment = opsFulfillment($wh, opsOrder());
    $placement = opsPlacement($wh, $product, 10);
    $item = opsItem($fulfillment, $product, 3, $placement);

    $tasks = opsService()->createTasksForFulfillment($fulfillment);

    expect($tasks)->toHaveCount(1)
        ->and($tasks[0]->status)->toBe('pending')
        ->and($tasks[0]->batch_id)->toBeNull()
        ->and((float) $tasks[0]->quantity_to_pick)->toBe(3.0)
        ->and($tasks[0]->fulfillment_item_id)->toBe($item->id)
        ->and($tasks[0]->product_location_id)->toBe($placement->id)
        ->and($tasks[0]->sequence)->toBe(1)
        ->and($fulfillment->fresh()->status)->toBe('picking')
        ->and($fulfillment->fresh()->picking_started_at)->not->toBeNull();
});

it('reuses an existing open task instead of creating a second one', function () {
    $wh = opsWarehouse();
    $product = opsProduct();
    $fulfillment = opsFulfillment($wh, opsOrder());
    $placement = opsPlacement($wh, $product, 10);
    opsItem($fulfillment, $product, 2, $placement);

    $first = opsService()->createTasksForFulfillment($fulfillment);
    $second = opsService()->createTasksForFulfillment($fulfillment->fresh());

    expect($second)->toHaveCount(1)
        ->and($second[0]->id)->toBe($first[0]->id)
        ->and(PickingTask::count())->toBe(1);
});

it('refuses to create tasks for a fulfillment that already shipped', function () {
    $wh = opsWarehouse();
    $product = opsProduct();
    $fulfillment = opsFulfillment($wh, opsOrder(), 'shipped');
    opsItem($fulfillment, $product, 1, opsPlacement($wh, $product, 5));

    expect(fn () => opsService()->createTasksForFulfillment($fulfillment))
        ->toThrow(RuntimeException::class, __('wms.fulfillment.invalid_transition', [
            'from' => 'shipped', 'to' => 'picking', 'id' => $fulfillment->id,
        ]));
});

it('refuses an empty picking release when the fulfillment has no items', function () {
    $wh = opsWarehouse();
    $fulfillment = opsFulfillment($wh, opsOrder());

    expect(fn () => opsService()->createTasksForFulfillment($fulfillment))
        ->toThrow(RuntimeException::class, __('wms.picking.empty', ['id' => $fulfillment->id]));
});

it('refuses when every item still awaits manual placement', function () {
    $wh = opsWarehouse();
    $product = opsProduct();
    $fulfillment = opsFulfillment($wh, opsOrder());
    opsItem($fulfillment, $product, 2);

    expect(fn () => opsService()->createTasksForFulfillment($fulfillment))
        ->toThrow(RuntimeException::class, __('wms.picking.awaiting_placement', ['id' => $fulfillment->id, 'count' => 1]));
});

it('allocates an unplaced item from warehouse placements before creating the task', function () {
    $wh = opsWarehouse();
    $product = opsProduct();
    $fulfillment = opsFulfillment($wh, opsOrder());
    $placement = opsPlacement($wh, $product, 10);
    $item = opsItem($fulfillment, $product, 4);

    $tasks = opsService()->createTasksForFulfillment($fulfillment);

    expect($tasks)->toHaveCount(1)
        ->and($item->fresh()->product_location_id)->toBe($placement->id)
        ->and($tasks[0]->product_location_id)->toBe($placement->id);
});

it('completes picking only when every item is fully picked', function () {
    $wh = opsWarehouse();
    $product = opsProduct();
    $fulfillment = opsFulfillment($wh, opsOrder(), 'picking');
    $item = opsItem($fulfillment, $product, 2, opsPlacement($wh, $product, 5));

    expect(fn () => opsService()->completePicking($fulfillment))
        ->toThrow(RuntimeException::class, __('wms.fulfillment.incomplete_picking', ['id' => $fulfillment->id]));

    $item->update(['quantity_picked' => 2, 'status' => 'picked']);

    $picked = opsService()->completePicking($fulfillment->fresh());

    expect($picked->status)->toBe('picked')
        ->and($picked->picking_completed_at)->not->toBeNull();

    // Repeat call is the owner's idempotent same-state no-op.
    expect(opsService()->completePicking($picked)->status)->toBe('picked');
});
