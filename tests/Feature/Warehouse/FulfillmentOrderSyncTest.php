<?php

// B9c3: fulfillment -> order convergence. Legacy app/Services/Fulfillment/FulfillmentOrderSyncService.php (332),
// app/Events/Fulfillment/FulfillmentProgressed.php (36) and app/Listeners/SyncOrderWithFulfillmentProgress.php (88).

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Modules\Order\Models\Order;
use Modules\Order\Models\Shipment;
use Modules\Users\Models\User;
use Modules\Warehouse\Events\FulfillmentProgressed;
use Modules\Warehouse\Listeners\SyncOrderWithFulfillmentProgress;
use Modules\Warehouse\Models\Fulfillment;
use Modules\Warehouse\Models\Warehouse;
use Modules\Warehouse\Services\FulfillmentOrderSyncService;

uses(RefreshDatabase::class);

function fosOrder(string $status = 'processing'): Order
{
    static $n = 0;
    $n++;

    return Order::create([
        'user_id' => User::factory()->create(['type' => 'customer', 'email' => "fos{$n}@example.test"])->id,
        'name' => 'Mohammed',
        'user_phone' => '+201151410813',
        'status' => $status,
        'price' => 100,
        'total_price' => 100,
        'shipping_type' => 'local',
    ]);
}

function fosFulfillment(Order $order, string $status): Fulfillment
{
    static $n = 0;
    $n++;
    $wh = Warehouse::create(['code' => "FOSW{$n}", 'name' => "Sync warehouse {$n}"]);

    return Fulfillment::create([
        'order_id' => $order->id,
        'warehouse_id' => $wh->id,
        'warehouse_code' => $wh->code,
        'warehouse_name' => $wh->name,
        'fulfillment_number' => 'FOS-'.$n,
        'status' => $status,
        'priority' => 'normal',
    ]);
}

function fosSync(): FulfillmentOrderSyncService
{
    return app(FulfillmentOrderSyncService::class);
}

it('registers the fulfillment progress listener on the module provider', function () {
    $listeners = Event::getRawListeners()[FulfillmentProgressed::class] ?? [];

    $registered = collect($listeners)->contains(
        fn ($listener) => is_string($listener) && str_contains($listener, SyncOrderWithFulfillmentProgress::class)
    );

    expect($registered)->toBeTrue();
});

it('announces a milestone as an after-commit event and never throws', function () {
    Event::fake([FulfillmentProgressed::class]);

    fosSync()->announce(42, 'picked', 7);

    Event::assertDispatched(FulfillmentProgressed::class, function (FulfillmentProgressed $event) {
        return $event->orderId === 42 && $event->milestone === 'picked' && $event->fulfillmentId === 7;
    });
});

it('reports a missing order instead of advancing anything', function () {
    $result = fosSync()->sync(999999, 'picked');

    expect($result)->toBe(['advanced' => [], 'skipped' => 'order_missing', 'delivered' => false]);
});

it('leaves a cancelled or delivered order untouched', function () {
    $cancelled = fosOrder('cancelled');
    fosFulfillment($cancelled, 'picked');
    expect(fosSync()->sync($cancelled->id, 'picked'))
        ->toBe(['advanced' => [], 'skipped' => null, 'delivered' => false]);

    $delivered = fosOrder('delivered');
    fosFulfillment($delivered, 'delivered');
    expect(fosSync()->sync($delivered->id, 'delivered'))
        ->toBe(['advanced' => [], 'skipped' => null, 'delivered' => true]);
});

it('never advances an order that has no live fulfillment', function () {
    $order = fosOrder('processing');
    fosFulfillment($order, 'cancelled');

    $result = fosSync()->sync($order->id, 'released');

    expect($result['advanced'])->toBe([])
        ->and($order->fresh()->status)->toBe('processing');
});

it('excludes cancelled fulfillments from the aggregate tiers', function () {
    $order = fosOrder('processing');
    fosFulfillment($order, 'cancelled');
    fosFulfillment($order, 'pending');

    $result = fosSync()->sync($order->id, 'released');

    // The live pending fulfillment keeps the aggregate at "processing" tier only; no shipment exists,
    // so no logistics step can be forced and the order keeps its status.
    expect($result['advanced'])->not->toContain('shipped')
        ->and($result['delivered'])->toBeFalse();
});

it('does not treat a pending shipment as out-for-delivery progress', function () {
    $order = fosOrder('processing');
    fosFulfillment($order, 'shipped');
    Shipment::create(['order_id' => $order->id, 'status' => 'in_transit']);

    $result = fosSync()->sync($order->id, 'shipment_progress');

    expect($result['advanced'])->not->toContain('out_for_delivery')
        ->and($result['delivered'])->toBeFalse();
});
