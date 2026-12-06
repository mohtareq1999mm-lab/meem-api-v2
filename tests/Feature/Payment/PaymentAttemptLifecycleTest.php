<?php

// B8i6b2: the payment attempt lifecycle — legacy app/Services/Payment/PaymentAttemptLifecycleService.php
// (all 243 lines), ZeroValueOrderCompletionService.php (all 87 lines) and the attempt columns migration
// (legacy database/migrations/2026_11_10_000001, all 81 lines).

use App\Exceptions\UnsupportedGatewayException;
use App\Services\Payment\PaymentAttemptLifecycleService;
use App\Services\Payment\PaymentCurrencyResolver;
use App\Services\Payment\PaymentGatewayFactory;
use App\Services\Payment\ZeroValueOrderCompletionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Order\Models\Order;
use Modules\Order\Models\Transaction;
use Modules\Users\Models\User;

uses(RefreshDatabase::class);

function payAttemptOrder(array $attributes = []): Order
{
    static $n = 0;
    $n++;

    return Order::create(array_merge([
        'user_id' => null,
        'name' => 'Attempt Order '.$n,
        'user_phone' => '+2011601'.$n,
        'status' => 'pending',
        'payment_status' => 'pending',
        'fulfillment_status' => 'unfulfilled',
        'price' => 90,
        'total_price' => 100,
        'shipping_price' => 10,
        'payment_method' => 'online',
        'payment_gateway' => 'myfatoorah',
        'fulfillment_type' => 'delivery',
        'shipping_method' => 'SCHEDULED',
    ], $attributes));
}

function payLifecycle(): PaymentAttemptLifecycleService
{
    return app(PaymentAttemptLifecycleService::class);
}

it('persists the attempt claim before any provider dispatch', function () {
    $order = payAttemptOrder();

    $claim = payLifecycle()->createClaim($order, 'myfatoorah', 'ref-1', 100.0, 'KWD', null);

    expect($claim->status)->toBe('pending')
        ->and($claim->attempt_state)->toBe('claimed')
        ->and($claim->dispatch_reference)->toBe('ref-1')
        ->and($claim->gateway_transaction_id)->toBeNull()
        ->and($claim->invoice_id)->toBeNull()
        ->and((float) $claim->amount)->toBe(100.0)
        ->and($claim->currency)->toBe('KWD');
});

it('blocks new attempts while one is unresolved and releases on provider evidence', function () {
    $order = payAttemptOrder();
    $claim = payLifecycle()->createClaim($order, 'myfatoorah', 'ref-2', 100.0, 'KWD', null);

    expect(payLifecycle()->hasUnresolvedAttempt($order->id))->toBeTrue();

    payLifecycle()->markFailedWithProviderEvidence($claim, 'probe', 'declined by provider');

    expect(payLifecycle()->hasUnresolvedAttempt($order->id))->toBeFalse();

    $fresh = $claim->fresh();
    expect($fresh->status)->toBe('failed')
        ->and($fresh->error_message)->toBe('declined by provider')
        ->and($fresh->gateway_response['_failure_evidence'])->toBe('probe');
});

it('adopts a provider id exactly once, populating the invoice reference slot', function () {
    $order = payAttemptOrder();
    $claim = payLifecycle()->createClaim($order, 'myfatoorah', 'ref-3', 100.0, 'KWD', null);

    expect(payLifecycle()->adoptSessionCreated($claim, 'prov-9', ['status' => 'CREATED']))->toBeTrue();

    $fresh = $claim->fresh();
    expect($fresh->attempt_state)->toBe('session_created')
        ->and($fresh->gateway_transaction_id)->toBe('prov-9')
        ->and($fresh->invoice_id)->toBe('prov-9')
        ->and($fresh->gateway_response['_adopted_from'])->toBe('webhook_correlation')
        ->and($fresh->gateway_response['status'])->toBe('CREATED');

    // A second adoption loses the race and changes nothing.
    expect(payLifecycle()->adoptSessionCreated($claim, 'prov-10'))->toBeFalse()
        ->and($claim->fresh()->gateway_transaction_id)->toBe('prov-9');
});

it('truncates the failure reason and never fails a non-pending row', function () {
    $order = payAttemptOrder();
    $claim = payLifecycle()->createClaim($order, 'myfatoorah', 'ref-4', 100.0, 'KWD', null);

    payLifecycle()->markFailedWithProviderEvidence($claim, 'webhook', str_repeat('x', 900));

    expect(mb_strlen($claim->fresh()->error_message))->toBe(500);

    $paid = Transaction::create([
        'order_id' => $order->id,
        'payment_method' => 'myfatoorah',
        'status' => 'paid',
        'amount' => 100,
        'currency' => 'KWD',
        'attempt_state' => 'session_created',
    ]);

    payLifecycle()->markFailedWithProviderEvidence($paid, 'webhook', 'late event');

    expect($paid->fresh()->status)->toBe('paid');
});

it('coordinates a capture with a single lease winner', function () {
    $order = payAttemptOrder();
    $claim = payLifecycle()->createClaim($order, 'paypal', 'ref-5', 100.0, 'KWD', null);

    payLifecycle()->requestCapture($claim);
    expect($claim->fresh()->capture_state)->toBe('requested');

    expect(payLifecycle()->claimCapture($claim))->toBeTrue()
        ->and($claim->fresh()->capture_state)->toBe('processing')
        // A concurrent actor gets nothing while the lease is live.
        ->and(payLifecycle()->claimCapture($claim))->toBeFalse();

    payLifecycle()->persistCaptureOutcome($claim, 'succeeded', 'provider capture id');
    expect($claim->fresh()->capture_state)->toBe('succeeded');

    // An expired lease is re-claimable by a recovery worker.
    $claim->forceFill(['capture_state' => 'processing', 'capture_attempted_at' => now()->subMinutes(30)])->save();
    expect(payLifecycle()->claimCapture($claim))->toBeTrue();
});

it('refuses to arbitrate without an adapter to probe', function () {
    $order = payAttemptOrder();
    $claim = payLifecycle()->createClaim($order, 'myfatoorah', 'ref-6', 100.0, 'KWD', null);

    // No adapter class exists yet (B8i6c), so the factory refuses the gateway outright.
    expect(fn () => payLifecycle()->arbitrateAmbiguousCapture($claim, app(PaymentGatewayFactory::class)))
        ->toThrow(UnsupportedGatewayException::class);
});

it('leaves an already-completed order untouched on zero-value completion', function () {
    $user = User::factory()->create();
    $order = payAttemptOrder(['user_id' => $user->id, 'status' => 'completed', 'payment_status' => 'payment-success']);

    app(ZeroValueOrderCompletionService::class)->complete($order, 'myfatoorah', $user->id);

    expect(Transaction::query()->where('order_id', $order->id)->count())->toBe(0);
});

it('fails closed when no adapter can settle the order currency', function () {
    $order = payAttemptOrder(['catalog_currency_code' => 'SAR']);

    // No adapter class exists yet, so the factory refuses before any currency check.
    expect(fn () => app(ZeroValueOrderCompletionService::class)->assertSupported('myfatoorah', $order))
        ->toThrow(UnsupportedGatewayException::class);

    // The resolver itself still answers for the order.
    expect(app(PaymentCurrencyResolver::class)->forOrder($order))->toBe('SAR');
});
