<?php

// B8d2b2: the single order-status writer (legacy app/Services/Order/OrderTransitionService.php::execute()).
// Domain surface only: the two PATCH endpoints land in B8d2c.

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Order\Exceptions\FlowInputValidationException;
use Modules\Order\Models\FlowInput;
use Modules\Order\Models\Order;
use Modules\Order\Models\OrderFlow;
use Modules\Order\Models\OrderStatusHistory;
use Modules\Order\Models\Transaction;
use Modules\Order\Services\OrderTransitionConsequences;
use Modules\Order\Services\OrderTransitionService;
use Modules\Order\ValueObjects\TransitionActor;
use Modules\Users\Models\User;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

class RecordingConsequences implements OrderTransitionConsequences
{
    /** @var array<int, string> */
    public array $calls = [];

    /** @var array<int, string> */
    public array $reasons = [];

    public function invoiceGenerated(Order $order, string $previousStatus): void
    {
        $this->calls[] = 'invoice:'.$previousStatus;
    }

    public function couponUsageCommitted(Order $order): void
    {
        $this->calls[] = 'coupon_usage';
    }

    public function promotionUsageFinalized(Order $order): void
    {
        $this->calls[] = 'promotion';
    }

    public function inventoryCommitted(Order $order): void
    {
        $this->calls[] = 'inventory_commit';
    }

    public function inventoryReleasedOrRestored(Order $order, bool $wasCommitted): void
    {
        $this->calls[] = 'inventory_'.($wasCommitted ? 'restore' : 'release');
    }

    public function promotionUsageDecremented(Order $order): void
    {
        $this->calls[] = 'promotion_decrement';
    }

    public function couponReservationReleased(Order $order): void
    {
        $this->calls[] = 'coupon_release';
    }

    public function fulfillmentsCancelled(Order $order, ?string $reason): void
    {
        $this->calls[] = 'fulfillments';
        $this->reasons[] = (string) $reason;
    }

    public function metricsRebuilt(Order $order): void
    {
        $this->calls[] = 'metrics';
    }

    public function statusChanged(Order $order, string $previousStatus, string $status, ?int $actorId, string $actorType): void
    {
        $this->calls[] = "status:{$previousStatus}>{$status}:{$actorType}";
    }

    public function orderCancelled(Order $order): void
    {
        $this->calls[] = 'cancelled';
    }

    public function orderDelivered(Order $order): void
    {
        $this->calls[] = 'delivered';
    }

    public function paymentSucceeded(Order $order): void
    {
        $this->calls[] = 'payment_succeeded';
    }
}

function ordtrUser(array $permissions = []): User
{
    static $seq = 0;
    $seq++;

    $user = User::factory()->create(['type' => 'admin', 'email' => 'ordtr'.$seq.'@example.test']);

    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission, 'api');
        $user->givePermissionTo($permission);
    }

    return $user;
}

function ordtrOrder(array $attributes = []): Order
{
    static $seq = 0;
    $seq++;

    return Order::create(array_merge([
        'name' => 'Transition Owner '.$seq,
        'user_phone' => '+2011400000'.$seq,
        'user_email' => 'ordtro'.$seq.'@example.test',
        'price' => 100,
        'total_price' => 100,
        'shipping_price' => 0,
        'status' => 'pending',
    ], $attributes));
}

function ordtrService(): OrderTransitionService
{
    return app(OrderTransitionService::class);
}

function ordtrRecording(): RecordingConsequences
{
    $recorder = new RecordingConsequences;
    app()->instance(OrderTransitionConsequences::class, $recorder);

    return $recorder;
}

it('moves an order along its flow and records history with flow provenance', function () {
    $recorder = ordtrRecording();
    $order = ordtrOrder();
    $flow = OrderFlow::query()->find($order->flow_id);

    $result = ordtrService()->transitionTo($order, TransitionActor::system(), 'processing');

    expect($result)->not->toBeFalse();

    $order->refresh();
    $history = OrderStatusHistory::query()->where('order_id', $order->id)->latest('id')->first();

    expect($order->status)->toBe('processing')
        ->and($order->current_status_id)->toBe(
            $flow->statuses()->where('code', 'processing')->first()->id
        )
        ->and($order->fulfillment_status)->toBe('processing')
        ->and($history->old_status)->toBe('pending')
        ->and($history->new_status)->toBe('processing')
        ->and($history->notes)->toBe('Status changed from pending to processing')
        ->and($history->metadata['flow_code'])->toBe('local')
        ->and($history->metadata['from_code'])->toBe('pending')
        ->and($history->changed_by_type)->toBe('system')
        ->and($recorder->calls)->toContain('invoice:pending')
        ->and($recorder->calls)->toContain('status:pending>processing:system');
});

it('treats a self-transition as a successful no-op', function () {
    $recorder = ordtrRecording();
    $order = ordtrOrder();

    $result = ordtrService()->transitionTo($order, TransitionActor::system(), 'pending');

    expect($result)->not->toBeFalse()
        ->and($result->status)->toBe('pending')
        ->and(OrderStatusHistory::query()->where('order_id', $order->id)->count())->toBe(0)
        ->and($recorder->calls)->toBe([]);
});

it('rejects a transition the flow does not allow', function () {
    ordtrRecording();
    $order = ordtrOrder();

    expect(fn () => ordtrService()->transitionTo($order, TransitionActor::system(), 'shipped'))
        ->toThrow(RuntimeException::class, __('checkout.invalid_flow_transition', ['from' => 'pending', 'to' => 'shipped']));

    expect($order->fresh()->status)->toBe('pending');
});

it('refuses a transition whose required flow input is missing', function () {
    ordtrRecording();
    $order = ordtrOrder();
    $flow = OrderFlow::query()->find($order->flow_id);

    FlowInput::create([
        'flow_id' => $flow->id,
        'key' => 'customs_reference',
        'label' => ['en' => 'Customs reference'],
        'type' => 'text',
        'required' => true,
        'required_at' => 'transition:processing',
        'sort_order' => 99,
        'is_active' => true,
    ]);

    expect(fn () => ordtrService()->transitionTo($order, TransitionActor::system(), 'processing'))
        ->toThrow(FlowInputValidationException::class);

    expect($order->fresh()->status)->toBe('pending');

    $result = ordtrService()->transitionTo(
        $order,
        TransitionActor::system(),
        'processing',
        ['customs_reference' => 'REF-9'],
    );

    expect($result)->not->toBeFalse()
        ->and($order->fresh()->customs_reference)->toBe('REF-9');
});

it('requires payments.mark_paid to complete an unpaid order', function () {
    ordtrRecording();
    $order = ordtrOrder();
    $clerk = ordtrUser(['update-order-status']);

    expect(fn () => ordtrService()->transitionTo($order, TransitionActor::user($clerk), 'completed'))
        ->toThrow(RuntimeException::class, __('message.ERROR.PERMISSION_MISSING_PERMISSIONS'));

    expect($order->fresh()->status)->toBe('pending');
});

it('completes a paid-actor order and mirrors the payment fields', function () {
    $recorder = ordtrRecording();
    $order = ordtrOrder();
    $cashier = ordtrUser(['payments.mark_paid']);

    $result = ordtrService()->transitionTo($order, TransitionActor::user($cashier), 'completed');

    expect($result)->not->toBeFalse();

    $order->refresh();

    expect($order->status)->toBe('completed')
        ->and($order->payment_status)->toBe(Order::PAYMENT_STATUS_SUCCESS)
        ->and($order->paid_at)->not->toBeNull()
        ->and($order->completed_at)->not->toBeNull()
        ->and($recorder->calls)->toContain('coupon_usage')
        ->and($recorder->calls)->toContain('inventory_commit')
        ->and($recorder->calls)->toContain('payment_succeeded');
});

it('lets a zero-payable order complete without payment authority', function () {
    ordtrRecording();
    $order = ordtrOrder(['price' => 0, 'total_price' => 0]);
    $clerk = ordtrUser(['update-order-status']);

    $result = ordtrService()->transitionTo($order, TransitionActor::user($clerk), 'completed');

    expect($result)->not->toBeFalse()
        ->and($order->fresh()->status)->toBe('completed');
});

it('blocks delivered without the completion invariant and audits the force path', function () {
    $recorder = ordtrRecording();
    $order = ordtrOrder();

    // The flow gate runs first: `delivered` is only reachable from `completed` in the local flow.
    expect(fn () => ordtrService()->markDelivered($order, TransitionActor::system()))
        ->toThrow(RuntimeException::class, __('checkout.invalid_flow_transition', ['from' => 'pending', 'to' => 'delivered']));

    ordtrService()->transitionTo($order, TransitionActor::system(), 'completed');
    $order->refresh();

    // Paid and completed, but with no fulfillment domain the invariant fails closed.
    expect(fn () => ordtrService()->markDelivered($order, TransitionActor::system()))
        ->toThrow(RuntimeException::class, __('message.ERROR.DELIVER_TRANSITION_BLOCKED'));

    $clerk = ordtrUser(['update-order-status']);

    expect(fn () => ordtrService()->forceDeliver($order, TransitionActor::user($clerk), '  '))
        ->toThrow(RuntimeException::class, __('message.ERROR.FORCE_DELIVER_REASON_REQUIRED'));

    expect(fn () => ordtrService()->forceDeliver($order, TransitionActor::system(), 'digital order'))
        ->toThrow(RuntimeException::class, __('message.ERROR.PERMISSION_MISSING_PERMISSIONS'));

    $result = ordtrService()->forceDeliver($order, TransitionActor::user($clerk), 'digital order');

    expect($result)->not->toBeFalse();

    $order->refresh();
    $history = OrderStatusHistory::query()->where('order_id', $order->id)->latest('id')->first();

    expect($order->status)->toBe('delivered')
        ->and($history->metadata['force_delivered'])->toBeTrue()
        ->and($history->metadata['reason'])->toBe('digital order')
        ->and($history->notes)->toBe('Status changed from completed to delivered — Reason: digital order')
        ->and($recorder->calls)->toContain('delivered');
});

it('cancels by inventory state and fails the latest transaction', function () {
    $recorder = ordtrRecording();
    $order = ordtrOrder(['inventory_state' => Order::INVENTORY_STATE_COMMITTED]);
    Transaction::create([
        'order_id' => $order->id,
        'payment_method' => 'cod',
        'status' => 'pending',
        'amount' => 100,
        'currency' => 'EGP',
    ]);

    $result = ordtrService()->transitionTo($order, TransitionActor::system(), 'cancelled');

    expect($result)->not->toBeFalse();

    $order->refresh();

    expect($order->status)->toBe('cancelled')
        ->and($order->cancelled_at)->not->toBeNull()
        ->and($order->fulfillment_status)->toBe(Order::FULFILLMENT_STATUS_CANCELLED)
        ->and($order->transactions()->latest()->first()->status)->toBe('failed')
        ->and($recorder->calls)->toContain('inventory_restore')
        ->and($recorder->calls)->toContain('promotion_decrement')
        ->and($recorder->calls)->toContain('coupon_release')
        ->and($recorder->calls)->toContain('cancelled');

    $uncommitted = ordtrOrder();
    ordtrService()->transitionTo($uncommitted, TransitionActor::system(), 'cancelled');

    expect($recorder->calls)->toContain('inventory_release');
});

it('returns false when the order row is gone', function () {
    ordtrRecording();
    $order = ordtrOrder();
    $order->forceDelete();

    expect(ordtrService()->transitionTo($order, TransitionActor::system(), 'processing'))->toBeFalse();
});
