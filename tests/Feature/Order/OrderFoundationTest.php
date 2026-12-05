<?php

// B8c: orders foundation — schema, models and the model-level invariants the legacy
// Marvel\Database\Models\Order enforced (order number backstop, flow assignment backstop,
// payment-status derivation, immutable status history, cod_fee rejection, pending uniqueness).

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Modules\Order\Models\Order;
use Modules\Order\Models\OrderProduct;
use Modules\Order\Models\OrderStatusHistory;
use Modules\Order\Models\Transaction;
use Modules\Users\Models\User;

uses(RefreshDatabase::class);

function ordUser(): User
{
    return User::factory()->create(['type' => 'customer']);
}

/**
 * @param  array<string, mixed>  $attributes
 */
function ordMake(array $attributes = []): Order
{
    static $seq = 0;
    $seq++;

    return Order::create(array_merge([
        'user_id' => ordUser()->id,
        'name' => 'Order Tester '.$seq,
        'user_phone' => '+2010000000'.$seq,
        'user_email' => 'order'.$seq.'@example.test',
        'price' => 100,
        'total_price' => 100,
        'shipping_price' => 0,
        'status' => 'pending',
    ], $attributes));
}

it('creates the order tables with their legacy columns', function () {
    foreach (['orders', 'order_products', 'transactions', 'order_status_history', 'order_flow_values'] as $table) {
        expect(Schema::hasTable($table))->toBeTrue();
    }

    expect(Schema::hasColumn('orders', 'order_number'))->toBeTrue()
        ->and(Schema::hasColumn('orders', 'shipping_type'))->toBeTrue()
        ->and(Schema::hasColumn('orders', 'flow_id'))->toBeTrue()
        ->and(Schema::hasColumn('orders', 'current_status_id'))->toBeTrue()
        ->and(Schema::hasColumn('orders', 'guest_tracking_token_hash'))->toBeTrue()
        ->and(Schema::hasColumn('order_products', 'item_type'))->toBeTrue()
        ->and(Schema::hasColumn('order_products', 'product_taxable_amount'))->toBeTrue()
        ->and(Schema::hasColumn('transactions', 'gateway_response'))->toBeTrue();
});

it('assigns the active flow and stage to a new order and derives its order number', function () {
    $order = ordMake();

    $flow = $order->flow()->first();
    $status = $order->currentStatus()->first();

    expect($flow)->not->toBeNull()
        ->and($flow->shipping_type)->toBe('local')
        ->and($status->code)->toBe('pending')
        ->and((int) $order->current_status_id)->toBe((int) $status->id)
        ->and($order->order_number)->toBe(Order::formatOrderNumber((int) $order->id))
        ->and($order->order_number)->toBe('ORD-'.str_pad((string) $order->id, 8, '0', STR_PAD_LEFT));

    expect($order->fresh()->order_number)->toBe($order->order_number);
});

it('rejects a non-null cod_fee at save time', function () {
    expect(fn () => ordMake(['cod_fee' => 5]))
        ->toThrow(InvalidArgumentException::class, 'orders.cod_fee is disabled.');
});

it('refuses a second pending order for the same user', function () {
    $user = ordUser();
    ordMake(['user_id' => $user->id]);

    expect(fn () => ordMake(['user_id' => $user->id]))->toThrow(QueryException::class);
});

it('derives payment status from the newest transaction and from the order status', function () {
    $order = ordMake();
    expect($order->payment_status)->toBe(Order::PAYMENT_STATUS_PENDING);

    Transaction::create([
        'order_id' => $order->id,
        'payment_method' => 'cod',
        'status' => 'paid',
        'amount' => 100,
    ]);

    expect($order->fresh()->payment_status)->toBe(Order::PAYMENT_STATUS_SUCCESS);

    $cancelled = ordMake(['status' => 'cancelled']);
    expect($cancelled->payment_status)->toBe(Order::PAYMENT_STATUS_FAILED);
});

it('writes immutable status history rows through the order', function () {
    $order = ordMake();

    $history = $order->recordStatusChange(null, 'pending', null, 'system', 'created');

    expect($history->order_id)->toBe($order->id)
        ->and($history->changed_by_type)->toBe('system')
        ->and($history->isSystemChange())->toBeTrue()
        ->and($history->getStatusChangeDescription())->toBe('Order created with status: pending')
        ->and($order->statusHistory()->count())->toBe(1);

    $history->notes = 'tampered';
    $history->save();

    expect(OrderStatusHistory::query()->find($history->id)->notes)->toBe('created');
});

it('keeps the legacy query scopes and the newest-first default ordering', function () {
    $first = ordMake(['shipping_method' => 'SCHEDULED', 'fulfillment_type' => 'delivery']);
    $second = ordMake(['shipping_method' => 'FAST', 'fulfillment_type' => 'pickup', 'status' => 'processing']);

    // The global scope orders by created_at desc only (legacy behaviour, no id tiebreak).
    $first->forceFill(['created_at' => now()->subMinutes(5)])->saveQuietly();

    expect(Order::query()->pluck('id')->all())->toBe([$second->id, $first->id])
        ->and(Order::scheduled()->pluck('id')->all())->toBe([$first->id])
        ->and(Order::fast()->pluck('id')->all())->toBe([$second->id])
        ->and(Order::delivery()->pluck('id')->all())->toBe([$first->id])
        ->and(Order::pickup()->pluck('id')->all())->toBe([$second->id])
        ->and(Order::forUser((int) $second->user_id)->pluck('id')->all())->toBe([$second->id]);
});

it('exposes the order line and transaction relations', function () {
    $order = ordMake();

    OrderProduct::create([
        'order_id' => $order->id,
        'product_name' => 'Snapshotted product',
        'product_quantity' => 2,
        'product_price' => 50,
        'product_total_price' => 100,
        'item_type' => 'PHYSICAL',
    ]);

    Transaction::create([
        'order_id' => $order->id,
        'payment_method' => 'cod',
        'status' => 'pending',
        'amount' => 100,
    ]);

    expect($order->orderItems()->count())->toBe(1)
        ->and($order->orderItems()->first()->product_name)->toBe('Snapshotted product')
        ->and($order->transactions()->pending()->count())->toBe(1)
        ->and($order->transactions()->first()->uuid)->not->toBeNull();
});
