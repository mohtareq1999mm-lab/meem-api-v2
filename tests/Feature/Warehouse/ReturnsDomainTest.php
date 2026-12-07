<?php

// B9d2: the returns domain (legacy app/Services/Fulfillment/{ReturnService (524 lines),
// CarrierReturnProcessor, GuestCarrierReturnService}.php and app/Services/Shipment/CarrierReturnLinkService.php).
// ReturnService is the lifecycle authority; the carrier services only link evidence to a request it already
// holds. Legacy exposes no HTTP surface for returns and neither does this port.

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Order\DTOs\Shipping\CarrierReturnLink;
use Modules\Order\Enums\Shipping\ProviderEventExceptionType;
use Modules\Order\Exceptions\CarrierReturnLinkSkipped;
use Modules\Order\Models\Order;
use Modules\Order\Models\OrderProduct;
use Modules\Order\Models\Shipment;
use Modules\Order\Models\ShipmentException;
use Modules\Order\Models\ShippingProviderEvent;
use Modules\Order\Models\ShippingWebhookEvent;
use Modules\Order\Services\Shipment\Contracts\LinksCarrierReturns;
use Modules\Product\Models\Product;
use Modules\Users\Models\User;
use Modules\Warehouse\Models\Fulfillment;
use Modules\Warehouse\Models\Location;
use Modules\Warehouse\Models\ProductLocation;
use Modules\Warehouse\Models\ReturnRequest;
use Modules\Warehouse\Models\Warehouse;
use Modules\Warehouse\Services\GuestCarrierReturnService;
use Modules\Warehouse\Services\ReturnService;

uses(RefreshDatabase::class);

function rtsWarehouse(): Warehouse
{
    static $n = 0;
    $n++;

    return Warehouse::create([
        'code' => "RTSW{$n}",
        'name' => "Returns warehouse {$n}",
        'is_default' => Warehouse::where('is_default', true)->doesntExist(),
    ]);
}

function rtsProduct(): Product
{
    static $n = 0;
    $n++;

    return Product::create([
        'name' => ['en' => "Returns product {$n}", 'ar' => "منتج {$n}"],
        'slug' => "rts-product-{$n}",
        'description' => ['en' => 'd', 'ar' => 'و'],
        'price' => 100,
        'quantity' => 50,
        'status' => true,
        'product_type' => 'simple',
        'item_type' => 'PHYSICAL',
        'sku' => "RTS-SKU-{$n}",
    ]);
}

function rtsUser(): User
{
    static $n = 0;
    $n++;

    return User::factory()->create(['type' => 'admin', 'email' => "rts{$n}@example.test"]);
}

function rtsOrder(array $attributes = []): Order
{
    static $n = 0;
    $n++;

    return Order::create(array_merge([
        'user_id' => User::factory()->create(['type' => 'customer', 'email' => "rts-c{$n}@example.test"])->id,
        'name' => 'Returns Owner '.$n,
        'user_phone' => '+2011900000'.$n,
        'user_email' => 'rts'.$n.'@example.test',
        'price' => 100,
        'total_price' => 100,
        'shipping_price' => 0,
        'shipping_type' => 'local',
        'status' => 'processing',
    ], $attributes));
}

function rtsOrderItem(Order $order, Product $product): OrderProduct
{
    return OrderProduct::create([
        'order_id' => $order->id,
        'product_id' => $product->id,
        'product_name' => $product->name,
        'product_quantity' => 2,
        'product_price' => 100,
        'product_total_price' => 200,
        'item_type' => 'PHYSICAL',
    ]);
}

function rtsFulfillment(Order $order, Warehouse $warehouse, string $status = 'shipped'): Fulfillment
{
    static $n = 0;
    $n++;

    return Fulfillment::create([
        'order_id' => $order->id,
        'warehouse_id' => $warehouse->id,
        'warehouse_code' => $warehouse->code,
        'warehouse_name' => $warehouse->name,
        'fulfillment_number' => 'RTS-'.$n,
        'status' => $status,
        'priority' => 'normal',
    ]);
}

function rtsLocation(Warehouse $warehouse): Location
{
    static $n = 0;
    $n++;

    return Location::create([
        'warehouse_id' => $warehouse->id,
        'code' => "RTS-BIN-{$n}",
        'name' => "Bin {$n}",
        'barcode' => "RTS-LOC-{$n}",
        'status' => 'active',
        'type' => 'storage',
        'priority' => 1,
    ]);
}

function rtsShipment(Order $order, array $attributes = []): Shipment
{
    static $n = 0;
    $n++;

    return Shipment::create(array_merge([
        'order_id' => $order->id,
        'status' => 'picked_up',
        'provider_code' => 'null',
        'provider_mode' => 'sandbox',
        'provider_shipment_id' => 'RTS-'.$n,
    ], $attributes));
}

it('walks a return from request to completed restock', function () {
    $warehouse = rtsWarehouse();
    $order = rtsOrder();
    $product = rtsProduct();
    $orderItem = rtsOrderItem($order, $product);
    rtsFulfillment($order, $warehouse, 'delivered');
    $actor = rtsUser();
    $service = app(ReturnService::class);

    $request = $service->createReturnRequest(
        $order,
        [['order_item_id' => $orderItem->id, 'product_id' => $product->id, 'quantity' => 2]],
        'damaged',
        'arrived cracked',
        $actor->id,
    );

    expect($request->status)->toBe('pending')
        ->and($request->return_number)->toStartWith('RET-')
        ->and($request->warehouse_id)->toBe($warehouse->id)
        ->and($request->customer_id)->toBe($order->user_id)
        ->and($request->returnItems)->toHaveCount(1)
        ->and($request->returnItems->first()->condition)->toBe('unknown')
        ->and($request->returnItems->first()->quantity_returned)->toBe(2);

    $item = $request->returnItems->first();

    $approved = $service->approveReturnRequest($request, [$item->id => 5], $actor->id, 'ok');
    expect($approved->status)->toBe('approved')
        ->and($approved->approved_by)->toBe($actor->id)
        ->and($item->fresh()->quantity_approved)->toBe(2);

    $received = $service->markAsReceived($approved, $actor->id);
    expect($received->status)->toBe('received')->and($received->received_at)->not->toBeNull();

    $inspecting = $service->startInspection($received, $actor->id);
    expect($inspecting->status)->toBe('inspecting')->and($inspecting->inspected_by)->toBe($actor->id);

    $inspected = $service->inspectReturnItem($item->fresh(), 'good', 'sellable again');
    expect($inspected->condition)->toBe('good')->and($inspected->inspection_notes)->toBe('sellable again');

    $location = rtsLocation($warehouse);
    $restocked = $service->restockReturnItem($inspected, $location->id, 2);
    expect($restocked->quantity_restocked)->toBe(2)
        ->and($restocked->restocked_location_id)->toBe($location->id)
        ->and($restocked->product_location_id)->not->toBeNull();

    $placement = ProductLocation::query()->findOrFail($restocked->product_location_id);
    expect((int) $placement->quantity)->toBe(2)
        ->and((int) $placement->warehouse_id)->toBe($warehouse->id);

    $completed = $service->completeReturnRequest($inspecting->fresh());
    expect($completed->status)->toBe('completed')->and($completed->completed_at)->not->toBeNull();
});

it('refuses a return request when the order has no completed fulfillment', function () {
    $order = rtsOrder();
    $product = rtsProduct();
    $orderItem = rtsOrderItem($order, $product);

    expect(fn () => app(ReturnService::class)->createReturnRequest(
        $order,
        [['order_item_id' => $orderItem->id, 'product_id' => $product->id, 'quantity' => 1]],
        'damaged',
    ))->toThrow(Exception::class, 'Cannot create return request: order has no completed fulfillment');
});

it('guards the approval and rejection transitions', function () {
    $warehouse = rtsWarehouse();
    $order = rtsOrder();
    $product = rtsProduct();
    $orderItem = rtsOrderItem($order, $product);
    rtsFulfillment($order, $warehouse, 'shipped');
    $actor = rtsUser();
    $service = app(ReturnService::class);

    $request = $service->createReturnRequest(
        $order,
        [['order_item_id' => $orderItem->id, 'product_id' => $product->id, 'quantity' => 1]],
        'wrong size',
    );

    expect(fn () => $service->markAsReceived($request, $actor->id))
        ->toThrow(Exception::class, 'Cannot receive return request in status: pending');

    $rejected = $service->rejectReturnRequest($request, 'outside the window', $actor->id);
    expect($rejected->status)->toBe('rejected')
        ->and($rejected->admin_notes)->toBe('outside the window')
        ->and($rejected->rejected_at)->not->toBeNull();

    expect(fn () => $service->approveReturnRequest($rejected, [], $actor->id))
        ->toThrow(Exception::class, 'Cannot approve return request in status: rejected');
});

it('refuses an unsafe restock and a second restock of the same approval', function () {
    $warehouse = rtsWarehouse();
    $other = rtsWarehouse();
    $order = rtsOrder();
    $product = rtsProduct();
    $orderItem = rtsOrderItem($order, $product);
    rtsFulfillment($order, $warehouse, 'shipped');
    $actor = rtsUser();
    $service = app(ReturnService::class);

    $request = $service->createReturnRequest(
        $order,
        [['order_item_id' => $orderItem->id, 'product_id' => $product->id, 'quantity' => 2]],
        'damaged',
    );
    $item = $request->returnItems->first();
    $service->approveReturnRequest($request, [$item->id => 2], $actor->id);

    $good = $service->inspectReturnItem($item->fresh(), 'good');

    expect(fn () => $service->restockReturnItem($good, rtsLocation($other)->id, 1))
        ->toThrow(RuntimeException::class, 'belongs to warehouse');

    $damaged = $service->inspectReturnItem($item->fresh(), 'damaged', 'unsellable');
    expect(fn () => $service->restockReturnItem($damaged, rtsLocation($warehouse)->id, 1))
        ->toThrow(Exception::class, 'Cannot restock item with condition: damaged');

    $good = $service->inspectReturnItem($item->fresh(), 'good');

    expect(fn () => $service->restockReturnItem($good, rtsLocation($warehouse)->id, 3))
        ->toThrow(Exception::class, 'Restock quantity cannot exceed approved quantity');

    $service->restockReturnItem($good, rtsLocation($warehouse)->id, 2);
    expect(fn () => $service->restockReturnItem($item->fresh(), rtsLocation($warehouse)->id, 1))
        ->toThrow(Exception::class, 'is already fully restocked');
});

it('refuses to complete a return that still has an unrestocked item', function () {
    $warehouse = rtsWarehouse();
    $order = rtsOrder();
    $product = rtsProduct();
    $orderItem = rtsOrderItem($order, $product);
    rtsFulfillment($order, $warehouse, 'shipped');
    $actor = rtsUser();
    $service = app(ReturnService::class);

    $request = $service->createReturnRequest(
        $order,
        [['order_item_id' => $orderItem->id, 'product_id' => $product->id, 'quantity' => 1]],
        'damaged',
    );
    $item = $request->returnItems->first();
    $service->approveReturnRequest($request, [$item->id => 1], $actor->id);
    $service->markAsReceived($request->fresh(), $actor->id);
    $inspecting = $service->startInspection($request->fresh(), $actor->id);
    $service->inspectReturnItem($item->fresh(), 'good');

    expect(fn () => $service->completeReturnRequest($inspecting))
        ->toThrow(Exception::class, 'Not all restockable items have been restocked');
});

it('links carrier evidence to the suitable request and never to a foreign shipment', function () {
    $warehouse = rtsWarehouse();
    $order = rtsOrder();
    $product = rtsProduct();
    $orderItem = rtsOrderItem($order, $product);
    $fulfillment = rtsFulfillment($order, $warehouse, 'shipped');
    $shipment = rtsShipment($order, ['fulfillment_id' => $fulfillment->id]);
    $service = app(ReturnService::class);

    $request = $service->createReturnRequest(
        $order,
        [['order_item_id' => $orderItem->id, 'product_id' => $product->id, 'quantity' => 1]],
        'damaged',
    );
    $request->forceFill(['provider_return_metadata' => ['kept' => 'yes', 'mode' => 'existing']])->save();

    $linked = $service->linkCarrierReturn($shipment, ['mode' => 'sandbox', 'provider_code' => 'null']);

    expect($linked)->not->toBeNull()
        ->and((int) $linked->shipment_id)->toBe($shipment->id)
        ->and($linked->provider_return_metadata['kept'])->toBe('yes')
        ->and($linked->provider_return_metadata['mode'])->toBe('existing')
        ->and($linked->provider_return_metadata['provider_code'])->toBe('null');

    $otherShipment = rtsShipment($order);
    expect($service->linkCarrierReturn($otherShipment, ['provider_code' => 'null']))->toBeNull();

    $cancelled = $service->createReturnRequest(
        $order,
        [['order_item_id' => $orderItem->id, 'product_id' => $product->id, 'quantity' => 1]],
        'changed mind',
    );
    $service->cancelReturnRequest($cancelled, 'customer withdrew');
    expect($service->linkCarrierReturn(rtsShipment($order), ['provider_code' => 'null']))->toBeNull();
});

it('links a carrier return through the ported adapter and skips when nothing is suitable', function () {
    $warehouse = rtsWarehouse();
    $order = rtsOrder();
    $product = rtsProduct();
    $orderItem = rtsOrderItem($order, $product);
    $fulfillment = rtsFulfillment($order, $warehouse, 'shipped');
    $shipment = rtsShipment($order, ['fulfillment_id' => $fulfillment->id]);
    app(ReturnService::class)->createReturnRequest(
        $order,
        [['order_item_id' => $orderItem->id, 'product_id' => $product->id, 'quantity' => 1]],
        'damaged',
    );

    $linker = app(LinksCarrierReturns::class);

    $link = $linker->linkReturn([
        'shipment_id' => $shipment->id,
        'provider_code' => 'null',
        'mode' => 'sandbox',
        'external_ids' => ['shipment_id' => (string) $shipment->id, 'provider_event_key' => 'evt-1'],
        'redacted_payload_reference' => 'shipping_webhook_event:1',
    ]);

    expect($link)->toBeInstanceOf(CarrierReturnLink::class)
        ->and($link->providerCode)->toBe('null')
        ->and($link->mode)->toBe('sandbox');

    $linkedRequest = ReturnRequest::query()->whereNotNull('shipment_id')->firstOrFail();
    expect($linkedRequest->provider_return_metadata['provider_code'])->toBe('null')
        ->and($linkedRequest->provider_return_metadata['provider_event_key'])->toBe('evt-1');

    $bare = rtsOrder();
    $bareShipment = rtsShipment($bare);
    expect(fn () => $linker->linkReturn([
        'shipment_id' => $bareShipment->id,
        'provider_code' => 'null',
        'mode' => 'sandbox',
        'external_ids' => ['shipment_id' => (string) $bareShipment->id],
        'redacted_payload_reference' => 'shipping_webhook_event:2',
    ]))->toThrow(CarrierReturnLinkSkipped::class);

    expect(fn () => $linker->linkReturn(['shipment_id' => $shipment->id]))
        ->toThrow(InvalidArgumentException::class, 'Carrier return requires a non-empty provider code.');
});

it('records a guest carrier return as an exception and dedupes on the provider event', function () {
    $warehouse = rtsWarehouse();
    $guestOrder = rtsOrder(['user_id' => null, 'guest_id' => 9911]);
    $shipment = rtsShipment($guestOrder);
    $event = ShippingProviderEvent::create([
        'webhook_event_id' => rtsWebhookEventId($shipment),
        'shipment_id' => $shipment->id,
        'provider_code' => 'null',
        'mode' => 'sandbox',
        'account_code' => 'null-local',
        'provider_event_key' => 'guest-evt-1',
        'payload_reference' => 'shipping_webhook_event:9',
        'payload_hash' => hash('sha256', 'guest'),
        'occurred_at' => now(),
    ]);
    $link = new CarrierReturnLink('null', 'sandbox', [
        'order_id' => (string) $guestOrder->id,
        'shipment_id' => (string) $shipment->id,
        'awb' => 'AWB-1',
    ], null, 'shipping_webhook_event:9');

    $service = app(GuestCarrierReturnService::class);
    $exception = $service->record($shipment, $link, $event);

    expect($exception)->not->toBeNull()
        ->and($exception->type)->toBe(ProviderEventExceptionType::GUEST_CARRIER_RETURN->value)
        ->and($exception->shipment_id)->toBe($shipment->id)
        ->and(json_decode((string) $exception->notes, true)['reason'])->toBe('no_suitable_return_request')
        ->and(json_decode((string) $exception->notes, true)['external_ids']['awb'])->toBe('AWB-1');

    expect($service->record($shipment, $link, $event))->toBeNull()
        ->and(ShipmentException::query()->count())->toBe(1);

    $registeredOrder = rtsOrder();
    $registeredShipment = rtsShipment($registeredOrder);
    $registeredEvent = ShippingProviderEvent::create([
        'webhook_event_id' => rtsWebhookEventId($registeredShipment),
        'shipment_id' => $registeredShipment->id,
        'provider_code' => 'null',
        'mode' => 'sandbox',
        'account_code' => 'null-local',
        'provider_event_key' => 'guest-evt-2',
        'payload_reference' => 'shipping_webhook_event:10',
        'payload_hash' => hash('sha256', 'registered'),
    ]);
    $registeredLink = new CarrierReturnLink('null', 'sandbox', [
        'shipment_id' => (string) $registeredShipment->id,
    ], null, 'shipping_webhook_event:10');

    expect(fn () => $service->record($registeredShipment, $registeredLink, $registeredEvent))
        ->toThrow(InvalidArgumentException::class, 'Guest carrier return requires a guest order.');
});

function rtsWebhookEventId(Shipment $shipment): int
{
    static $n = 0;
    $n++;

    return ShippingWebhookEvent::create([
        'provider_code' => 'null',
        'mode' => 'sandbox',
        'account_code' => 'null-local',
        'webhook_version' => 'v1',
        'event_key' => 'rts-event-'.$n,
        'event_type' => 'shipment.returned',
        'shipment_id' => $shipment->id,
        'match_status' => 'matched',
        'redacted_payload' => ['status' => 'RETURNED'],
        'raw_status' => 'RETURNED',
        'status' => 'received',
        'received_at' => now(),
        'occurred_at' => now(),
    ])->id;
}
