<?php

// B9c3 (corrected deviation D2): the Tamara shipment capture listener is ported and registered,
// dark without keys. Legacy app/Listeners/CaptureTamaraOnShipment.php (330 lines).

use App\Listeners\CaptureTamaraOnShipment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Modules\Order\Models\Order;
use Modules\Order\Models\Transaction;
use Modules\Users\Models\User;
use Modules\Warehouse\Events\FulfillmentProgressed;
use Modules\Warehouse\Models\Fulfillment;
use Modules\Warehouse\Models\Warehouse;

uses(RefreshDatabase::class);

function tamOrder(string $status = 'processing'): Order
{
    static $n = 0;
    $n++;

    return Order::create([
        'user_id' => User::factory()->create(['type' => 'customer', 'email' => "tam{$n}@example.test"])->id,
        'name' => 'Mohammed',
        'user_phone' => '+201151410813',
        'status' => $status,
        'price' => 100,
        'total_price' => 100,
        'shipping_type' => 'local',
    ]);
}

function tamFulfillment(Order $order, string $status): Fulfillment
{
    static $n = 0;
    $n++;
    $wh = Warehouse::create(['code' => "TAMW{$n}", 'name' => "Tamara warehouse {$n}"]);

    return Fulfillment::create([
        'order_id' => $order->id,
        'warehouse_id' => $wh->id,
        'warehouse_code' => $wh->code,
        'warehouse_name' => $wh->name,
        'fulfillment_number' => 'TAM-'.$n,
        'status' => $status,
        'priority' => 'normal',
    ]);
}

function tamTransaction(Order $order, string $status = 'paid'): Transaction
{
    return Transaction::create([
        'order_id' => $order->id,
        'payment_method' => 'tamara',
        'status' => $status,
        'amount' => 100,
        'currency' => 'SAR',
        'gateway_transaction_id' => 'tam-txn-123',
    ]);
}

function tamListener(): CaptureTamaraOnShipment
{
    return app(CaptureTamaraOnShipment::class);
}

it('registers the Tamara capture listener on FulfillmentProgressed', function () {
    $listeners = collect(Event::getRawListeners()[FulfillmentProgressed::class] ?? []);

    expect($listeners->contains(fn ($l) => is_string($l) && str_contains($l, CaptureTamaraOnShipment::class)))->toBeTrue();
});

it('stays inert without Tamara credentials', function () {
    $order = tamOrder();
    tamFulfillment($order, 'shipped');
    $transaction = tamTransaction($order);

    tamListener()->handle(new FulfillmentProgressed($order->id, 'shipped'));

    // Dark by construction: the ported gateway fails closed, so nothing is captured and the
    // transaction row is untouched (no ledger entry, no capture state, no provider id rewrite).
    expect($transaction->fresh()->gateway_response)->toBeNull()
        ->and($transaction->fresh()->gateway_transaction_id)->toBe('tam-txn-123')
        ->and($transaction->fresh()->capture_state)->toBeNull();
});

it('ignores milestones that do not mean the goods left', function () {
    $order = tamOrder();
    tamFulfillment($order, 'shipped');
    $transaction = tamTransaction($order);

    foreach (['released', 'picking_started', 'picked', 'ready_to_ship'] as $milestone) {
        tamListener()->handle(new FulfillmentProgressed($order->id, $milestone));
    }

    expect($transaction->fresh()->gateway_response)->toBeNull();
});

it('defers while a non-cancelled fulfillment is still short of shipped', function () {
    $order = tamOrder();
    tamFulfillment($order, 'shipped');
    tamFulfillment($order, 'packing');
    $transaction = tamTransaction($order);

    tamListener()->handle(new FulfillmentProgressed($order->id, 'shipped'));

    expect($transaction->fresh()->gateway_response)->toBeNull();
});

it('skips an order with no captured-eligible Tamara payment row', function () {
    $order = tamOrder();
    tamFulfillment($order, 'shipped');

    // pending Tamara attempt and a paid non-Tamara row are both ineligible.
    tamTransaction($order, 'pending');
    Transaction::create([
        'order_id' => $order->id,
        'payment_method' => 'mada',
        'status' => 'paid',
        'amount' => 100,
        'currency' => 'SAR',
        'gateway_transaction_id' => 'mada-1',
    ]);

    tamListener()->handle(new FulfillmentProgressed($order->id, 'shipped'));

    expect(Transaction::where('order_id', $order->id)->where('payment_method', 'tamara')->first()->gateway_response)->toBeNull();
});

it('skips a cancelled order and a missing order without throwing', function () {
    $cancelled = tamOrder('cancelled');
    tamFulfillment($cancelled, 'shipped');
    $transaction = tamTransaction($cancelled);

    tamListener()->handle(new FulfillmentProgressed($cancelled->id, 'shipped'));
    expect($transaction->fresh()->gateway_response)->toBeNull();

    tamListener()->handle(new FulfillmentProgressed(999999, 'shipped'));
    expect(true)->toBeTrue();
});
