<?php

// B9c13: the shipment authority's fulfillment-scoped surface — legacy app/Services/Shipment/ShipmentService.php
// (createForFulfillment, dispatch, markDelivered, cancelShipment, the bulk commands) plus the shipping outbox.

use App\Enums\ItemType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Order\Enums\ShipmentStatus;
use Modules\Order\Models\Order;
use Modules\Order\Models\OrderProduct;
use Modules\Order\Models\Shipment;
use Modules\Order\Models\ShippingOutbox;
use Modules\Order\Services\ShipmentService;
use Modules\Product\Models\Product;
use Modules\Users\Models\User;
use Modules\Warehouse\Exceptions\WmsConflictException;
use Modules\Warehouse\Models\Fulfillment;
use Modules\Warehouse\Models\FulfillmentItem;
use Modules\Warehouse\Models\Location;
use Modules\Warehouse\Models\ProductLocation;
use Modules\Warehouse\Models\Warehouse;

uses(RefreshDatabase::class);

function shcWarehouse(): Warehouse
{
    static $n = 0;
    $n++;

    return Warehouse::create([
        'code' => "SHCW{$n}",
        'name' => "Shipment core warehouse {$n}",
        'is_default' => Warehouse::where('is_default', true)->doesntExist(),
    ]);
}

function shcProduct(): Product
{
    static $n = 0;
    $n++;

    return Product::create([
        'name' => ['en' => "Shipment product {$n}", 'ar' => "منتج {$n}"],
        'slug' => "shc-product-{$n}",
        'description' => ['en' => 'd', 'ar' => 'و'],
        'price' => 100,
        'quantity' => 50,
        'status' => true,
        'product_type' => 'simple',
        'item_type' => ItemType::PHYSICAL,
        'sku' => "SHC-SKU-{$n}",
    ]);
}

function shcOrder(): Order
{
    static $n = 0;
    $n++;

    return Order::create([
        'user_id' => User::factory()->create(['type' => 'customer', 'email' => "shc{$n}@example.test"])->id,
        'name' => 'Mohammed',
        'user_phone' => '+201151410813',
        'status' => 'processing',
        'price' => 100,
        'total_price' => 100,
        'shipping_type' => 'local',
    ]);
}

function shcFulfillment(string $status = 'ready_to_ship'): Fulfillment
{
    static $n = 0;
    $n++;

    $warehouse = shcWarehouse();
    $product = shcProduct();
    $order = shcOrder();

    $location = Location::create([
        'warehouse_id' => $warehouse->id,
        'code' => "SHC-BIN-{$n}",
        'name' => "Bin {$n}",
        'barcode' => "SHC-LOC-BC-{$n}",
        'status' => 'active',
        'type' => 'storage',
        'priority' => 1,
    ]);

    $placement = ProductLocation::create([
        'product_id' => $product->id,
        'location_id' => $location->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => 20,
    ]);

    $fulfillment = Fulfillment::create([
        'order_id' => $order->id,
        'warehouse_id' => $warehouse->id,
        'warehouse_code' => $warehouse->code,
        'warehouse_name' => $warehouse->name,
        'fulfillment_number' => 'SHC-'.$n,
        'status' => $status,
        'priority' => 'normal',
    ]);

    $orderItem = OrderProduct::create([
        'order_id' => $order->id,
        'product_id' => $product->id,
        'product_name' => $product->name,
        'product_quantity' => 2,
        'product_price' => 100,
        'product_total_price' => 200,
        'item_type' => ItemType::PHYSICAL,
    ]);

    FulfillmentItem::create([
        'fulfillment_id' => $fulfillment->id,
        'order_item_id' => $orderItem->id,
        'product_id' => $product->id,
        'product_location_id' => $placement->id,
        'quantity' => 2,
        'quantity_picked' => 2,
        'status' => 'picked',
        'picked_at' => now(),
    ]);

    return $fulfillment;
}

function shcService(): ShipmentService
{
    return app(ShipmentService::class);
}

it('creates a shipment for a ready_to_ship fulfillment and replays it instead of duplicating', function () {
    $fulfillment = shcFulfillment();

    $shipment = shcService()->createForFulfillment($fulfillment, ['courier' => 'internal'], 'key-1');

    expect($shipment->status)->toBe(ShipmentStatus::LABEL_CREATED->value)
        ->and($shipment->fulfillment_id)->toBe($fulfillment->id)
        ->and($shipment->order_id)->toBe($fulfillment->order_id)
        ->and($shipment->provider_code)->toBe('internal')
        ->and($shipment->provider_mode)->toBe('internal')
        ->and($shipment->idempotency_key)->toBe('key-1');

    // Same fulfillment, same key: the canonical row comes back untouched.
    $replay = shcService()->createForFulfillment($fulfillment->fresh(), ['courier' => 'internal'], 'key-1');
    expect($replay->id)->toBe($shipment->id);

    // Same fulfillment, no key: still one active row.
    $unkeyed = shcService()->createForFulfillment($fulfillment->fresh());
    expect($unkeyed->id)->toBe($shipment->id);

    expect(Shipment::where('fulfillment_id', $fulfillment->id)->count())->toBe(1);
});

it('refuses a key already bound to another fulfillment and a fulfillment that is not ready to ship', function () {
    $first = shcFulfillment();
    $second = shcFulfillment();

    shcService()->createForFulfillment($first, [], 'shared-key');

    expect(fn () => shcService()->createForFulfillment($second, [], 'shared-key'))
        ->toThrow(WmsConflictException::class);

    $picked = shcFulfillment('picked');

    expect(fn () => shcService()->createForFulfillment($picked))
        ->toThrow(RuntimeException::class);
});

it('dispatches a shipment and moves its fulfillment to shipped', function () {
    $fulfillment = shcFulfillment();
    $shipment = shcService()->createForFulfillment($fulfillment);

    $dispatched = shcService()->dispatch($shipment->id, 'handed to carrier');

    expect($dispatched->status)->toBe(ShipmentStatus::PICKED_UP->value)
        ->and($dispatched->shipped_at)->not->toBeNull()
        ->and($fulfillment->fresh()->status)->toBe('shipped');

    // Duplicate dispatch refuses loudly instead of silently no-oping.
    expect(fn () => shcService()->dispatch($shipment->id))->toThrow(RuntimeException::class);
});

it('walks a dispatched shipment to delivered and records the timeline', function () {
    $fulfillment = shcFulfillment();
    $shipment = shcService()->createForFulfillment($fulfillment);
    shcService()->dispatch($shipment->id);

    $delivered = shcService()->markDelivered($shipment->id, 'customer received');

    expect($delivered->status)->toBe(ShipmentStatus::DELIVERED->value)
        ->and($delivered->delivered_at)->not->toBeNull()
        ->and($fulfillment->fresh()->status)->toBe('delivered');

    // Re-delivery is a safe replay.
    expect(shcService()->markDelivered($shipment->id)->status)->toBe(ShipmentStatus::DELIVERED->value);
});

it('cancels an open shipment, refuses a reasonless cancel and never moves a shipped fulfillment back', function () {
    $fulfillment = shcFulfillment();
    $shipment = shcService()->createForFulfillment($fulfillment);

    expect(fn () => shcService()->cancelShipment($shipment->id, '   '))
        ->toThrow(InvalidArgumentException::class);

    $cancelled = shcService()->cancelShipment($shipment->id, 'customer changed their mind', [
        'cancel_source' => 'admin_api',
        'cancelled_by' => null,
    ]);

    expect($cancelled->status)->toBe(ShipmentStatus::CANCELLED->value)
        ->and($cancelled->cancel_reason)->toBe('customer changed their mind')
        ->and($cancelled->cancel_source)->toBe('admin_api');

    // The internal provider has no carrier surface: nothing is queued for it.
    expect(ShippingOutbox::query()->count())->toBe(0);

    $shipped = shcFulfillment();
    $shippedShipment = shcService()->createForFulfillment($shipped);
    shcService()->dispatch($shippedShipment->id);

    expect(fn () => shcService()->cancelShipment($shippedShipment->id, 'too late'))
        ->toThrow(RuntimeException::class);
});

it('bulk creates, dispatches and delivers with per-row reporting', function () {
    $a = shcFulfillment();
    $b = shcFulfillment();

    $created = shcService()->bulkCreateForFulfillments([$a->id, $b->id, 999999]);

    expect($created['summary']['total'])->toBe(3)
        ->and($created['summary']['success_count'])->toBe(2)
        ->and($created['summary']['failed_count'])->toBe(1)
        ->and($created['failed'][0]['fulfillment_id'])->toBe(999999);

    $ids = array_column($created['successful'], 'shipment_id');

    $dispatched = shcService()->bulkDispatch($ids);
    expect($dispatched['summary']['success_count'])->toBe(2);

    $delivered = shcService()->bulkDeliver($ids);
    expect($delivered['summary']['success_count'])->toBe(2)
        ->and($delivered['summary']['failed_count'])->toBe(0);

    expect(Shipment::query()->whereIn('id', $ids)->pluck('status')->unique()->all())
        ->toBe([ShipmentStatus::DELIVERED->value]);
});
