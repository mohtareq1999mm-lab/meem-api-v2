<?php

// B8i4b1: the intent surface of the single order-status writer — parity port of the legacy
// app/Services/Order/OrderTransitionService.php intents, the legacy `order_status` mirror (D4) and the
// observability hook (OrderTrackingLogger + OrderTrackingMetrics).

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Modules\Order\Models\Order;
use Modules\Order\Models\OrderStatusHistory;
use Modules\Order\Models\Transaction;
use Modules\Order\Services\OrderTransitionConsequences;
use Modules\Order\Services\OrderTransitionService;
use Modules\Order\ValueObjects\TransitionActor;
use Modules\Users\Models\User;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

class OtsiRecordingConsequences implements OrderTransitionConsequences
{
    /** @var array<int, string> */
    public array $calls = [];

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

function otsiUser(array $permissions = []): User
{
    static $seq = 0;
    $seq++;

    $user = User::factory()->create(['type' => 'admin', 'email' => 'otsi'.$seq.'@example.test']);

    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission, 'api');
        $user->givePermissionTo($permission);
    }

    return $user;
}

function otsiOrder(array $attributes = []): Order
{
    static $seq = 0;
    $seq++;

    return Order::create(array_merge([
        'name' => 'Intent Owner '.$seq,
        'user_phone' => '+2011500000'.$seq,
        'user_email' => 'otsio'.$seq.'@example.test',
        'price' => 100,
        'total_price' => 100,
        'shipping_price' => 0,
        'status' => 'pending',
    ], $attributes));
}

function otsiService(): OrderTransitionService
{
    return app(OrderTransitionService::class);
}

function otsiRecording(): OtsiRecordingConsequences
{
    $recorder = new OtsiRecordingConsequences;
    app()->instance(OrderTransitionConsequences::class, $recorder);

    return $recorder;
}

function otsiPendingTransaction(Order $order, string $method = 'card'): Transaction
{
    return Transaction::create([
        'order_id' => $order->id,
        'payment_method' => $method,
        'status' => 'pending',
        'amount' => 100,
        'currency' => 'EGP',
    ]);
}

it('completes from the gateway without re-emitting the payment event', function () {
    $recorder = otsiRecording();
    $order = otsiOrder();
    $transaction = otsiPendingTransaction($order);

    $result = otsiService()->completeFromGateway($order, TransitionActor::gateway());

    expect($result)->not->toBeFalse();

    $order->refresh();

    expect($order->status)->toBe('completed')
        ->and($order->payment_status)->toBe(Order::PAYMENT_STATUS_SUCCESS)
        ->and($order->paid_at)->not->toBeNull()
        ->and($transaction->fresh()->status)->toBe('paid')
        ->and($recorder->calls)->toContain('status:pending>completed:system')
        ->and($recorder->calls)->not->toContain('payment_succeeded');
});

it('completes a zero-value order for an actor without payment authority', function () {
    $recorder = otsiRecording();
    $order = otsiOrder(['price' => 0, 'total_price' => 0]);
    $clerk = otsiUser(['update-order-status']);

    $result = otsiService()->completeZeroValue($order, TransitionActor::user($clerk));

    expect($result)->not->toBeFalse()
        ->and($order->fresh()->status)->toBe('completed')
        ->and($recorder->calls)->toContain('status:pending>completed:admin')
        ->and($recorder->calls)->toContain('payment_succeeded');
});

it('audits a manual payment confirmation on the history row', function () {
    otsiRecording();
    $order = otsiOrder();
    $transaction = otsiPendingTransaction($order, 'cash');
    $cashier = otsiUser(['payments.mark_paid']);

    otsiService()->completeManualPayment(
        $order,
        TransitionActor::user($cashier),
        'cash',
        (int) $transaction->id,
        'collected at the counter',
    );

    $history = OrderStatusHistory::query()->where('order_id', $order->id)->latest('id')->first();

    expect($history->metadata['action'])->toBe('manual_mark_paid')
        ->and($history->metadata['payment_method'])->toBe('cash')
        ->and($history->metadata['transaction_id'])->toBe((int) $transaction->id)
        ->and($history->metadata['reason'])->toBe('collected at the counter')
        ->and($history->notes)->toBe('Status changed from pending to completed — Reason: collected at the counter');
});

it('expires an unpaid order as payment-failed without touching promotion usage', function () {
    $recorder = otsiRecording();
    $order = otsiOrder([
        'payment_status' => Order::PAYMENT_STATUS_PENDING,
        'reservation_expires_at' => now()->startOfMinute()->subMinute(),
    ]);

    otsiService()->expireUnpaid($order, TransitionActor::system());

    $order->refresh();
    $history = OrderStatusHistory::query()->where('order_id', $order->id)->latest('id')->first();

    expect($order->status)->toBe('cancelled')
        ->and($order->payment_status)->toBe(Order::PAYMENT_STATUS_FAILED)
        ->and($order->cancelled_at)->not->toBeNull()
        ->and($history->metadata['trigger'])->toBe('orders:cancel-unpaid')
        ->and($history->metadata['reservation_expires_at'])->toBe($order->reservation_expires_at?->toIso8601String())
        ->and($history->metadata['reason'])->toBe('Order cancelled due to reservation expiry')
        ->and($recorder->calls)->not->toContain('promotion_decrement');
});

it('cancels a guest order with the possession proof and skips the decrement when unpaid', function () {
    $recorder = otsiRecording();
    $order = otsiOrder();

    otsiService()->cancelByGuest($order, TransitionActor::guest(), 'PROOF-123');

    $history = OrderStatusHistory::query()->where('order_id', $order->id)->latest('id')->first();

    expect($order->fresh()->status)->toBe('cancelled')
        ->and($history->metadata['trigger'])->toBe('guest_cancellation_link')
        ->and($history->metadata['possession_proof'])->toBe('PROOF-123')
        ->and($history->notes)->toBe('Status changed from pending to cancelled — Reason: Guest single-use cancellation link')
        ->and($recorder->calls)->not->toContain('promotion_decrement');
});

it('never returns promotion usage on the guest cancellation link, paid or not', function () {
    $recorder = otsiRecording();
    $order = otsiOrder(['payment_status' => Order::PAYMENT_STATUS_SUCCESS]);

    otsiService()->cancelByGuest($order, TransitionActor::guest(), 'PROOF-9');

    // ORD-1: the guest link always passes skipPromotionDecrement, and a paid cancel never decrements
    // anyway (Rule 17) — the benefit was delivered.
    expect($order->fresh()->status)->toBe('cancelled')
        ->and($recorder->calls)->not->toContain('promotion_decrement');
});

it('cancels a customer order and returns promotion usage for an unpaid order', function () {
    $recorder = otsiRecording();
    $order = otsiOrder();

    otsiService()->cancelByCustomer($order, TransitionActor::system());

    $history = OrderStatusHistory::query()->where('order_id', $order->id)->latest('id')->first();

    expect($order->fresh()->status)->toBe('cancelled')
        ->and($history->notes)->toBe('Status changed from pending to cancelled')
        ->and($recorder->calls)->toContain('promotion_decrement');
});

it('cancels a superseded checkout attempt without returning promotion usage', function () {
    $recorder = otsiRecording();
    $order = otsiOrder(['payment_status' => Order::PAYMENT_STATUS_SUCCESS]);

    otsiService()->cancelAsSuperseded($order, TransitionActor::system(), 'retry replaced the pending order');

    $history = OrderStatusHistory::query()->where('order_id', $order->id)->latest('id')->first();

    expect($order->fresh()->status)->toBe('cancelled')
        ->and($history->metadata['trigger'])->toBe('checkout-retry-supersede')
        ->and($history->metadata['superseded_order_id'])->toBe($order->id)
        ->and($recorder->calls)->not->toContain('promotion_decrement');
});

it('advances the order for a fulfillment milestone with the progress reason', function () {
    $recorder = otsiRecording();
    $order = otsiOrder();

    otsiService()->advanceFulfillment($order, TransitionActor::system(), 'processing', 'all items picked');

    $history = OrderStatusHistory::query()->where('order_id', $order->id)->latest('id')->first();

    expect($order->fresh()->status)->toBe('processing')
        ->and($history->notes)->toBe('Status changed from pending to processing — Reason: Fulfillment progress: all items picked')
        ->and($history->metadata['trigger'])->toBe('fulfillment-sync')
        ->and($history->metadata['milestone'])->toBe('all items picked')
        ->and($recorder->calls)->toContain('invoice:pending');
});

it('delegates the promotion finalize companion writer to the consequences seam', function () {
    $recorder = otsiRecording();
    $order = otsiOrder();

    otsiService()->finalizePromotionUsageAfterPayment($order);

    expect($recorder->calls)->toBe(['promotion']);
});

it('mirrors the legacy prefixed order_status column and leaves modern-only stages untouched', function () {
    otsiRecording();
    $order = otsiOrder();

    otsiService()->transitionTo($order, TransitionActor::system(), 'processing');

    expect($order->fresh()->order_status)->toBe('order-processing');

    otsiService()->transitionTo($order->fresh(), TransitionActor::system(), 'completed');

    expect($order->fresh()->order_status)->toBe('order-completed');

    $clerk = otsiUser(['update-order-status']);
    otsiService()->forceDeliver($order->fresh(), TransitionActor::user($clerk), 'digital delivery');

    expect($order->fresh()->order_status)->toBe('order-completed');
});

it('logs and counts every status change', function () {
    otsiRecording();
    Log::spy();

    $key = 'metrics:order_status_change:pending_to_processing';
    $before = (int) Cache::get($key, 0);

    $order = otsiOrder();
    otsiService()->transitionTo($order, TransitionActor::system(), 'processing');

    expect((int) Cache::get($key, 0))->toBe($before + 1);

    Log::shouldHaveReceived('info')->withArgs(
        fn (string $message, array $context = []): bool => $message === 'Order status changed'
            && ($context['new_status'] ?? null) === 'processing'
            && ($context['context'] ?? null) === 'order_tracking'
    );
});
