<?php

// B9c8: fulfillment lifecycle service. Legacy app/Services/Fulfillment/FulfillmentService.php (738 lines).

use App\Enums\ItemType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Order\Models\Order;
use Modules\Order\Models\OrderProduct;
use Modules\Product\Models\Product;
use Modules\Users\Models\User;
use Modules\Warehouse\Models\Fulfillment;
use Modules\Warehouse\Models\FulfillmentItem;
use Modules\Warehouse\Models\Location;
use Modules\Warehouse\Models\Package;
use Modules\Warehouse\Models\PackingTask;
use Modules\Warehouse\Models\PickingTask;
use Modules\Warehouse\Models\ProductLocation;
use Modules\Warehouse\Models\Warehouse;
use Modules\Warehouse\Services\FulfillmentService;

uses(RefreshDatabase::class);

function fsvWarehouse(): Warehouse
{
    static $n = 0;
    $n++;

    return Warehouse::create([
        'code' => "FSVW{$n}",
        'name' => "Fulfillment warehouse {$n}",
        'is_default' => Warehouse::where('is_default', true)->doesntExist(),
    ]);
}

function fsvProduct(string $itemType = ItemType::PHYSICAL): Product
{
    static $n = 0;
    $n++;

    return Product::create([
        'name' => ['en' => "Fsv product {$n}", 'ar' => "منتج {$n}"],
        'slug' => "fsv-product-{$n}",
        'description' => ['en' => 'd', 'ar' => 'و'],
        'price' => 100,
        'quantity' => 50,
        'status' => true,
        'product_type' => 'simple',
        'item_type' => $itemType,
        'sku' => "FSV-SKU-{$n}",
    ]);
}

function fsvLocation(Warehouse $wh, string $status = 'active', ?string $type = 'storage'): Location
{
    static $n = 0;
    $n++;

    return Location::create([
        'warehouse_id' => $wh->id,
        'code' => "FSV-BIN-{$n}",
        'name' => "Bin {$n}",
        'barcode' => "FSV-LOC-BC-{$n}",
        'status' => $status,
        'type' => $type,
        'priority' => 1,
    ]);
}

function fsvPlacement(Warehouse $wh, Product $product, Location $location, int $quantity = 20): ProductLocation
{
    return ProductLocation::create([
        'product_id' => $product->id,
        'location_id' => $location->id,
        'warehouse_id' => $wh->id,
        'quantity' => $quantity,
    ]);
}

function fsvOrder(array $overrides = []): Order
{
    static $n = 0;
    $n++;

    return Order::create(array_merge([
        'user_id' => User::factory()->create(['type' => 'customer', 'email' => "fsv{$n}@example.test"])->id,
        'name' => 'Mohammed',
        'user_phone' => '+201151410813',
        'status' => 'processing',
        'price' => 100,
        'total_price' => 100,
        'shipping_type' => 'local',
        'payment_method' => 'online',
        'payment_status' => Order::PAYMENT_STATUS_SUCCESS,
        'inventory_state' => Order::INVENTORY_STATE_COMMITTED,
    ], $overrides));
}

function fsvOrderItem(Order $order, Product $product, int $quantity = 2): OrderProduct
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

function fsvFulfillment(Warehouse $wh, Order $order, string $status = 'pending'): Fulfillment
{
    static $n = 0;
    $n++;

    return Fulfillment::create([
        'order_id' => $order->id,
        'warehouse_id' => $wh->id,
        'warehouse_code' => $wh->code,
        'warehouse_name' => $wh->name,
        'fulfillment_number' => 'FSV-'.$n,
        'status' => $status,
        'priority' => 'normal',
    ]);
}

function fsvItem(Fulfillment $fulfillment, Product $product, ?ProductLocation $placement, float $quantity = 2, float $picked = 0): FulfillmentItem
{
    static $n = 0;
    $n++;

    $orderItem = OrderProduct::create([
        'order_id' => $fulfillment->order_id,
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

function fsvService(): FulfillmentService
{
    return app(FulfillmentService::class);
}

it('releases a paid order to the warehouse and allocates the physical lines', function () {
    $wh = fsvWarehouse();
    $product = fsvProduct();
    $location = fsvLocation($wh);
    $placement = fsvPlacement($wh, $product, $location, 10);
    $order = fsvOrder();
    fsvOrderItem($order, $product, 3);

    $fulfillment = fsvService()->releaseForOrder($order);

    expect($fulfillment->status)->toBe('pending')
        ->and($fulfillment->warehouse_id)->toBe($wh->id)
        ->and($fulfillment->fulfillment_number)->toStartWith('FUL-')
        ->and($fulfillment->warehouse_code)->toBe($wh->code)
        ->and($fulfillment->priority)->toBe('normal')
        ->and($fulfillment->items)->toHaveCount(1)
        ->and($fulfillment->items->first()->product_location_id)->toBe($placement->id)
        ->and((float) $fulfillment->items->first()->quantity)->toBe(3.0);
});

it('converges releases: key replay, pending reuse and automatic-key reuse', function () {
    $wh = fsvWarehouse();
    $product = fsvProduct();
    $location = fsvLocation($wh);
    fsvPlacement($wh, $product, $location, 20);
    $order = fsvOrder();
    fsvOrderItem($order, $product, 2);

    $first = fsvService()->releaseForOrder($order, null, 'op-key-1');
    $replay = fsvService()->releaseForOrder($order->fresh(), null, 'op-key-1');
    expect($replay->id)->toBe($first->id);

    $keyless = fsvService()->releaseForOrder($order->fresh());
    expect($keyless->id)->toBe($first->id)
        ->and(Fulfillment::count())->toBe(1);

    $auto = fsvService()->releaseForOrder($order->fresh(), null, FulfillmentService::automaticReleaseKey($order->id));
    expect($auto->id)->toBe($first->id)
        // The row already carries the operator key: automatic keys never overwrite one.
        ->and($first->fresh()->idempotency_key)->toBe('op-key-1')
        ->and(FulfillmentService::isAutomaticKey('auto-release-order-12'))->toBeTrue()
        ->and(FulfillmentService::isAutomaticKey('auto-release-order-x'))->toBeFalse();
});

it('refuses unreleasable orders and a second warehouse', function () {
    $wh = fsvWarehouse();
    $other = fsvWarehouse();
    $product = fsvProduct();
    $location = fsvLocation($wh);
    fsvPlacement($wh, $product, $location, 20);

    $unpaid = fsvOrder(['payment_status' => 'pending']);
    fsvOrderItem($unpaid, $product, 1);

    expect(fn () => fsvService()->releaseForOrder($unpaid))
        ->toThrow(RuntimeException::class, __('wms.fulfillment.not_captured', ['order' => $unpaid->id, 'payment' => 'pending', 'inventory' => 'committed']));

    $cancelled = fsvOrder(['status' => 'cancelled']);
    fsvOrderItem($cancelled, $product, 1);

    expect(fn () => fsvService()->releaseForOrder($cancelled))
        ->toThrow(RuntimeException::class, __('wms.fulfillment.status_closed', ['order' => $cancelled->id, 'status' => 'cancelled']));

    $cod = fsvOrder(['payment_method' => 'cod', 'payment_status' => 'pending', 'inventory_state' => Order::INVENTORY_STATE_ACTIVE]);
    fsvOrderItem($cod, $product, 1);
    expect(fsvService()->releaseForOrder($cod)->status)->toBe('pending');

    $released = fsvOrder();
    fsvOrderItem($released, $product, 1);
    fsvService()->releaseForOrder($released, $wh->id);

    // A keyless release into another warehouse is refused (custom keys are split intent).
    expect(fn () => fsvService()->releaseForOrder($released->fresh(), $other->id))
        ->toThrow(RuntimeException::class, __('wms.fulfillment.second_rejected', ['order' => $released->id, 'fulfillment' => Fulfillment::where('order_id', $released->id)->value('id'), 'warehouse' => $wh->id, 'resolved' => $other->id]));
});

it('skips digital lines and refuses a release with no physical lines', function () {
    $wh = fsvWarehouse();
    $physical = fsvProduct();
    $digital = fsvProduct(ItemType::DIGITAL);
    $location = fsvLocation($wh);
    fsvPlacement($wh, $physical, $location, 10);

    $order = fsvOrder();
    fsvOrderItem($order, $physical, 2);
    fsvOrderItem($order, $digital, 1);

    $fulfillment = fsvService()->releaseForOrder($order);

    expect($fulfillment->items)->toHaveCount(1)
        ->and((int) $fulfillment->items->first()->product_id)->toBe($physical->id);

    $digitalOnly = fsvOrder();
    fsvOrderItem($digitalOnly, $digital, 1);

    expect(fn () => fsvService()->releaseForOrder($digitalOnly))
        ->toThrow(RuntimeException::class, __('wms.fulfillment.no_physical', ['order' => $digitalOnly->id]));
});

it('falls back to a placement when allocation cannot cover the line', function () {
    $wh = fsvWarehouse();
    $product = fsvProduct();
    $location = fsvLocation($wh);
    $placement = fsvPlacement($wh, $product, $location, 1);
    $order = fsvOrder();
    fsvOrderItem($order, $product, 4);

    $fulfillment = fsvService()->releaseForOrder($order);

    expect($fulfillment->items)->toHaveCount(2)
        ->and((float) $fulfillment->items->sum('quantity'))->toBe(4.0)
        ->and($fulfillment->items->pluck('product_location_id')->unique()->all())->toBe([$placement->id])
        // Both lines carry a note: the partial allocation and the fallback remainder.
        ->and($fulfillment->items->pluck('notes')->filter()->count())->toBe(2);
});

it('cancels a fulfillment, skipping open picking tasks and voiding open packages', function () {
    $wh = fsvWarehouse();
    $product = fsvProduct();
    $location = fsvLocation($wh);
    $placement = fsvPlacement($wh, $product, $location);
    $order = fsvOrder();
    $fulfillment = fsvFulfillment($wh, $order, 'picking');
    $item = fsvItem($fulfillment, $product, $placement, 2);

    $task = PickingTask::create([
        'fulfillment_item_id' => $item->id,
        'product_location_id' => $placement->id,
        'order_id' => $order->id,
        'quantity_to_pick' => 2,
        'quantity_picked' => 0,
        'status' => 'assigned',
        'sequence' => 1,
        'claimed_by' => User::factory()->create(['type' => 'admin', 'email' => 'fsvpicker@example.test'])->id,
        'claimed_at' => now(),
        'claim_expires_at' => now()->addMinutes(15),
    ]);

    $package = Package::create([
        'fulfillment_id' => $fulfillment->id,
        'order_id' => $order->id,
        'package_number' => 'PKG-FSV-1',
        'status' => Package::STATUS_OPEN,
    ]);

    $packing = PackingTask::create(['fulfillment_id' => $fulfillment->id, 'status' => 'assigned']);

    expect(fn () => fsvService()->cancelFulfillment($fulfillment, ' '))
        ->toThrow(InvalidArgumentException::class, __('wms.batch.cancel_reason'));

    $cancelled = fsvService()->cancelFulfillment($fulfillment, 'customer changed mind', ['cancel_source' => 'admin']);

    expect($cancelled->status)->toBe('cancelled')
        ->and($cancelled->cancel_source)->toBe('admin')
        ->and($task->fresh()->status)->toBe('skipped')
        ->and($task->fresh()->claimed_by)->toBeNull()
        ->and($task->fresh()->claim_expires_at)->toBeNull()
        ->and($package->fresh()->status)->toBe(Package::STATUS_VOIDED)
        ->and($packing->fresh()->status)->toBe('cancelled');
});

it('refuses cancellation while a shipment, sealed package or packed task exists', function () {
    $wh = fsvWarehouse();
    $product = fsvProduct();
    $location = fsvLocation($wh);
    $placement = fsvPlacement($wh, $product, $location);

    $withShipment = fsvFulfillment($wh, fsvOrder(), 'picking');
    fsvItem($withShipment, $product, $placement, 1);
    DB::table('shipments')->insert([
        'uuid' => (string) Str::uuid(),
        'fulfillment_id' => $withShipment->id,
        'order_id' => $withShipment->order_id,
        'tracking_number' => 'TRK-1',
        'status' => 'label_created',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(fn () => fsvService()->cancelFulfillment($withShipment, 'nope'))
        ->toThrow(RuntimeException::class, __('wms.fulfillment.cancel_shipment', ['id' => $withShipment->id]));

    $withSealed = fsvFulfillment($wh, fsvOrder(), 'packing');
    fsvItem($withSealed, $product, $placement, 1);
    Package::create([
        'fulfillment_id' => $withSealed->id,
        'order_id' => $withSealed->order_id,
        'package_number' => 'PKG-FSV-2',
        'status' => Package::STATUS_SEALED,
    ]);

    expect(fn () => fsvService()->cancelFulfillment($withSealed, 'nope'))
        ->toThrow(RuntimeException::class, __('wms.fulfillment.cancel_packages', ['id' => $withSealed->id]));

    $withPacked = fsvFulfillment($wh, fsvOrder(), 'packing');
    fsvItem($withPacked, $product, $placement, 1);
    PackingTask::create(['fulfillment_id' => $withPacked->id, 'status' => 'packed']);

    expect(fn () => fsvService()->cancelFulfillment($withPacked, 'nope'))
        ->toThrow(RuntimeException::class, __('wms.fulfillment.cancel_tasks', ['id' => $withPacked->id]));
});

it('assigns a fulfillment to a user with first-winner-wins', function () {
    $wh = fsvWarehouse();
    $fulfillment = fsvFulfillment($wh, fsvOrder());
    $first = User::factory()->create(['type' => 'admin', 'email' => 'fsva1@example.test']);
    $second = User::factory()->create(['type' => 'admin', 'email' => 'fsva2@example.test']);

    expect((int) fsvService()->assignToUser($fulfillment, $first->id)->assigned_to)->toBe($first->id)
        ->and((int) fsvService()->assignToUser($fulfillment->fresh(), $first->id)->assigned_to)->toBe($first->id);

    expect(fn () => fsvService()->assignToUser($fulfillment->fresh(), $second->id))
        ->toThrow(RuntimeException::class, __('wms.fulfillment.already_assigned', ['id' => $fulfillment->id, 'user' => $first->id]));
});

it('assigns a placement hint to an unallocated item and enforces every guard', function () {
    $wh = fsvWarehouse();
    $other = fsvWarehouse();
    $product = fsvProduct();
    $otherProduct = fsvProduct();
    $location = fsvLocation($wh);
    $inactive = fsvLocation($wh, 'inactive');
    $target = fsvPlacement($wh, $product, $location);
    $inactiveTarget = fsvPlacement($wh, $product, $inactive);
    $foreignTarget = fsvPlacement($other, $product, fsvLocation($other));
    $wrongProduct = fsvPlacement($wh, $otherProduct, $location);

    $fulfillment = fsvFulfillment($wh, fsvOrder(), 'picking');
    $item = fsvItem($fulfillment, $product, null, 2);

    expect(fn () => fsvService()->assignPlacement($item, $wrongProduct->id))
        ->toThrow(RuntimeException::class, __('wms.fulfillment.placement_product'));

    expect(fn () => fsvService()->assignPlacement($item, $foreignTarget->id))
        ->toThrow(RuntimeException::class, __('wms.fulfillment.placement_warehouse'));

    expect(fn () => fsvService()->assignPlacement($item, $inactiveTarget->id))
        ->toThrow(RuntimeException::class, __('wms.fulfillment.placement_inactive', ['id' => $inactive->id]));

    $assigned = fsvService()->assignPlacement($item, $target->id);
    expect($assigned->product_location_id)->toBe($target->id);

    $openTask = PickingTask::create([
        'fulfillment_item_id' => $assigned->id,
        'product_location_id' => $target->id,
        'quantity_to_pick' => 2,
        'quantity_picked' => 0,
        'status' => 'pending',
        'sequence' => 1,
    ]);

    expect(fn () => fsvService()->assignPlacement($assigned->fresh(), $target->id))
        ->toThrow(RuntimeException::class, __('wms.fulfillment.placement_open_task', ['id' => $assigned->id, 'task' => $openTask->id]));

    $openTask->update(['status' => 'picked']);
    $assigned->update(['quantity_picked' => 2]);

    expect(fn () => fsvService()->assignPlacement($assigned->fresh(), $target->id))
        ->toThrow(RuntimeException::class, __('wms.fulfillment.placement_picked', ['id' => $assigned->id]));
});

it('delegates status updates to the transition owner', function () {
    $wh = fsvWarehouse();
    $fulfillment = fsvFulfillment($wh, fsvOrder());

    expect(fsvService()->updateStatus($fulfillment, 'picking')->status)->toBe('picking');

    expect(fn () => fsvService()->updateStatus($fulfillment->fresh(), 'delivered'))
        ->toThrow(RuntimeException::class);
});
