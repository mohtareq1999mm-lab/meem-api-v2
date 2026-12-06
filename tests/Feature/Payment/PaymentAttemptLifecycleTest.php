<?php

// B8i6b2: the payment attempt lifecycle — legacy app/Services/Payment/PaymentAttemptLifecycleService.php
// (all 243 lines), ZeroValueOrderCompletionService.php (all 87 lines) and the attempt columns migration
// (legacy database/migrations/2026_11_10_000001, all 81 lines).

use App\Services\Payment\PaymentAttemptLifecycleService;
use App\Services\Payment\PaymentCurrencyResolver;
use App\Services\Payment\PaymentGatewayFactory;
use App\Services\Payment\ZeroValueOrderCompletionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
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

it('arbitrates only with a provider id to probe, through the read-only adapter', function () {
    $order = payAttemptOrder();
    $claim = payLifecycle()->createClaim($order, 'myfatoorah', 'ref-6', 100.0, 'KWD', null);

    // B8i6c1 ships the MyFatoorah adapter; an attempt with no provider id yet has nothing to probe.
    expect(payLifecycle()->arbitrateAmbiguousCapture($claim, app(PaymentGatewayFactory::class)))->toBeNull();

    config(['services.myfatoorah.base_url' => 'https://mf.test/v2/']);
    Http::fake(['mf.test/*' => Http::response(['IsSuccess' => true, 'Data' => ['InvoiceStatus' => 'Pending', 'InvoiceId' => 9]])]);
    payLifecycle()->adoptSessionCreated($claim, 'prov-6');

    $probe = payLifecycle()->arbitrateAmbiguousCapture($claim->fresh(), app(PaymentGatewayFactory::class));

    expect($probe)->not->toBeNull()
        ->and($probe->status)->toBe('pending');
});

it('leaves an already-completed order untouched on zero-value completion', function () {
    $user = User::factory()->create();
    $order = payAttemptOrder(['user_id' => $user->id, 'status' => 'completed', 'payment_status' => 'payment-success']);

    app(ZeroValueOrderCompletionService::class)->complete($order, 'myfatoorah', $user->id);

    expect(Transaction::query()->where('order_id', $order->id)->count())->toBe(0);
});

it('fails closed when the adapter cannot settle the order currency', function () {
    $service = app(ZeroValueOrderCompletionService::class);

    // SAR is in the MyFatoorah supported list: no refusal.
    $supported = payAttemptOrder(['catalog_currency_code' => 'SAR']);
    $service->assertSupported('myfatoorah', $supported);
    expect(app(PaymentCurrencyResolver::class)->forOrder($supported))->toBe('SAR');

    $unsupported = payAttemptOrder(['catalog_currency_code' => 'USD']);

    expect(fn () => $service->assertSupported('myfatoorah', $unsupported))
        ->toThrow(RuntimeException::class, __('message.ERROR.PAYMENT_CURRENCY_UNSUPPORTED', ['currency' => 'USD']));
});
