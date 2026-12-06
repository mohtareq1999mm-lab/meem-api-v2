<?php

// B8i6e2: legacy app/Services/Payment/PaymentRefundService.php (all 566 lines) and the two after-commit payment
// events. No provider network: the gateway adapter is a local fake resolved through the normal factory.

use App\DTOs\GatewayResult;
use App\Events\PaymentFailed;
use App\Events\PaymentSucceeded;
use App\Services\Payment\Contracts\PaymentGatewayContract;
use App\Services\Payment\PaymentRefundService;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Currency\Models\Currency;
use Modules\Order\Models\Order;
use Modules\Order\Models\Transaction;
use Modules\Users\Models\User;

uses(RefreshDatabase::class);

class payRfFakeGateway implements PaymentGatewayContract
{
    public array $refunds = [];

    public ?GatewayResult $result = null;

    public bool $configured = true;

    public function createInvoice(Order $order, float $amount, string $callbackUrl, string $errorUrl, array $metadata = []): GatewayResult
    {
        return new GatewayResult(success: false);
    }

    public function verifyPayment(string $gatewayTransactionId): GatewayResult
    {
        return new GatewayResult(success: false);
    }

    public function refund(Order $order, float $amount, ?string $reason = null): GatewayResult
    {
        $this->refunds[] = [$amount, $reason];

        return $this->result ?? new GatewayResult(success: true, gatewayTransactionId: 'prov-rf', amount: $amount, currency: 'KWD', status: 'refunded');
    }

    public function name(): string
    {
        return 'Fake';
    }

    public function code(): string
    {
        return 'fakegw';
    }

    public function isConfigured(): bool
    {
        return $this->configured;
    }

    public function supportsCurrency(string $currencyCode): bool
    {
        return true;
    }
}

function payRfOrder(array $attributes = []): Order
{
    static $n = 0;
    $n++;

    return Order::create(array_merge([
        'name' => 'Refund Buyer '.$n,
        'user_phone' => '+9655111000'.$n,
        'status' => 'completed',
        'payment_status' => 'payment-success',
        'fulfillment_status' => 'fulfilled',
        'price' => 100,
        'total_price' => 100,
        'shipping_price' => 0,
        'currency_code' => 'KWD',
        'payment_method' => 'online',
        'payment_gateway' => 'fakegw',
        'fulfillment_type' => 'delivery',
        'shipping_method' => 'SCHEDULED',
        'inventory_state' => 'committed',
    ], $attributes));
}

function payRfTxn(Order $order, array $attributes = []): Transaction
{
    return Transaction::create(array_merge([
        'order_id' => $order->id,
        'payment_method' => 'fakegw',
        'status' => 'paid',
        'amount' => 100,
        'currency' => 'KWD',
        'gateway_transaction_id' => 'gw-1',
    ], $attributes));
}

function payRfActor(): int
{
    return (int) User::factory()->create()->id;
}

function payRfService(): PaymentRefundService
{
    return app(PaymentRefundService::class);
}

beforeEach(function () {
    config(['payment.gateways.fakegw' => ['class' => payRfFakeGateway::class, 'enabled' => true, 'methods' => ['online']]]);
    app()->instance(payRfFakeGateway::class, new payRfFakeGateway);

    foreach (['KWD' => 3, 'SAR' => 2] as $code => $places) {
        Currency::query()->firstOrCreate(['code' => $code], ['name' => ['en' => $code, 'ar' => $code], 'symbol' => $code, 'decimal_places' => $places, 'is_active' => true]);
    }
});

it('records a partial refund in the ledger and keeps the order payable', function () {
    $order = payRfOrder();
    $txn = payRfTxn($order);

    $actor = payRfActor();
    $summary = payRfService()->refund($order, 40.0, 'damaged item', 'key-1', $actor);

    expect($summary['order_id'])->toBe($order->id)
        ->and($summary['transaction_id'])->toBe($txn->id)
        ->and($summary['refunded_amount'])->toBe(40.0)
        ->and($summary['refunded_currency'])->toBe('KWD')
        ->and($summary['remaining_refundable'])->toBe(60.0)
        ->and($summary['full_refund'])->toBeFalse()
        ->and($summary['provider_ref'])->toBe('prov-rf')
        ->and($summary['idempotent_replay'])->toBeFalse();

    $txn->refresh();
    expect($txn->status)->toBe('partially_refunded')
        ->and($txn->gateway_response['_refunds'][0]['idempotency_key'])->toBe('key-1')
        ->and($txn->gateway_response['_refunds'][0]['reason'])->toBe('damaged item')
        ->and($txn->gateway_response['_refunds'][0]['by'])->toBe($actor);

    expect($order->fresh()->payment_status)->toBe('payment-success');
    expect(app(payRfFakeGateway::class)->refunds)->toBe([[40.0, 'damaged item']]);
});

it('replays an executed idempotency key without a second provider call', function () {
    $order = payRfOrder();
    $txn = payRfTxn($order);

    payRfService()->refund($order, 100.0, null, 'key-full', payRfActor());

    $replay = payRfService()->refund($order->fresh(), 100.0, null, 'key-full', payRfActor());

    expect($replay['idempotent_replay'])->toBeTrue()
        ->and($replay['refunded_amount'])->toBe(100.0)
        ->and($replay['full_refund'])->toBeTrue()
        ->and($replay['provider_ref'])->toBe('prov-rf')
        ->and(count(app(payRfFakeGateway::class)->refunds))->toBe(1)
        ->and($txn->fresh()->gateway_response['_refunds'])->toHaveCount(1);
});

it('applies the paid-cancel side effects on a full refund', function () {
    $order = payRfOrder(['inventory_state' => 'committed']);
    $txn = payRfTxn($order);

    $summary = payRfService()->refund($order, 100.0, 'customer changed mind', 'key-2', payRfActor());

    expect($summary['full_refund'])->toBeTrue()->and($summary['remaining_refundable'])->toBe(0.0)
        ->and($txn->fresh()->status)->toBe('refunded')
        ->and($order->fresh()->payment_status)->toBe('payment-refunded');
});

it('fails closed on every guard before calling the provider', function () {
    $service = payRfService();

    $refunded = payRfOrder(['payment_status' => 'payment-refunded']);
    payRfTxn($refunded);
    expect(fn () => $service->refund($refunded, 10.0, null, 'k', 1))->toThrow(RuntimeException::class, __('message.ERROR.ALREADY_REFUNDED'));

    $pendingOrder = payRfOrder(['status' => 'pending']);
    payRfTxn($pendingOrder);
    expect(fn () => $service->refund($pendingOrder, 10.0, null, 'k', 1))->toThrow(RuntimeException::class, __('message.ERROR.WRONG_REFUND'));

    $noTxn = payRfOrder();
    expect(fn () => $service->refund($noTxn, 10.0, null, 'k', 1))->toThrow(RuntimeException::class, __('message.ERROR.INVALID_PAYMENT_ID'));

    $noProviderRef = payRfOrder();
    payRfTxn($noProviderRef, ['gateway_transaction_id' => null]);
    expect(fn () => $service->refund($noProviderRef, 10.0, null, 'k', 1))->toThrow(RuntimeException::class, __('message.ERROR.INVALID_PAYMENT_ID'));

    $overRefund = payRfOrder();
    payRfTxn($overRefund);
    expect(fn () => $service->refund($overRefund, 101.0, null, 'k', 1))->toThrow(RuntimeException::class, __('message.ERROR.WRONG_REFUND'));

    $zero = payRfOrder();
    payRfTxn($zero);
    expect(fn () => $service->refund($zero, 0.0, null, 'k', 1))->toThrow(RuntimeException::class, __('message.ERROR.INVALID_AMOUNT'));

    $unknownGateway = payRfOrder();
    payRfTxn($unknownGateway, ['payment_method' => 'nope']);
    expect(fn () => $service->refund($unknownGateway, 10.0, null, 'k', 1))->toThrow(RuntimeException::class, __('message.ERROR.INVALID_GATEWAY'));

    config(['payment.gateways.fakegw.enabled' => false]);
    $disabled = payRfOrder();
    payRfTxn($disabled);
    expect(fn () => $service->refund($disabled, 10.0, null, 'k', 1))->toThrow(RuntimeException::class, __('message.ERROR.PAYMENT_GATEWAY_UNAVAILABLE'));

    config(['payment.gateways.fakegw.enabled' => true]);
    $gateway = app(payRfFakeGateway::class);
    $gateway->configured = false;
    $unconfigured = payRfOrder();
    payRfTxn($unconfigured);
    expect(fn () => $service->refund($unconfigured, 10.0, null, 'k', 1))->toThrow(RuntimeException::class, __('message.ERROR.PAYMENT_GATEWAY_UNAVAILABLE'));

    expect(app(payRfFakeGateway::class)->refunds)->toBe([]);
});

it('bubbles a provider refusal and rejects a currency the provider echoes back', function () {
    $order = payRfOrder();
    payRfTxn($order);
    $gateway = app(payRfFakeGateway::class);

    $gateway->result = new GatewayResult(success: false, errorMessage: 'provider said no');
    expect(fn () => payRfService()->refund($order, 10.0, null, 'k1', 1))->toThrow(RuntimeException::class, 'provider said no');

    $gateway->result = new GatewayResult(success: true, gatewayTransactionId: 'x', amount: 10.0, currency: 'SAR', status: 'refunded');
    expect(fn () => payRfService()->refund($order, 10.0, null, 'k2', 1))
        ->toThrow(RuntimeException::class, __('message.ERROR.PAYMENT_CURRENCY_UNSUPPORTED', ['currency' => 'SAR']));

    expect($order->fresh()->payment_status)->toBe('payment-success');
});

it('records a provider-initiated external refund idempotently by event id', function () {
    $order = payRfOrder();
    $txn = payRfTxn($order);
    $service = payRfService();

    $first = $service->recordExternalRefund($order, $txn, 'pp-ref-1', 30.0, 'KWD', 'WH-1');
    expect($first['refunded_amount'])->toBe(30.0)->and($first['full_refund'])->toBeFalse()->and($first['idempotent_replay'])->toBeFalse();

    $replay = $service->recordExternalRefund($order, $txn->fresh(), 'pp-ref-1', 30.0, 'KWD', 'WH-1');
    expect($replay['idempotent_replay'])->toBeTrue()->and($replay['refunded_amount'])->toBe(30.0);

    $txn->refresh();
    expect($txn->gateway_response['_refunds'])->toHaveCount(1)
        ->and($txn->gateway_response['_refunds'][0]['event_id'])->toBe('WH-1')
        ->and($txn->gateway_response['_refunds'][0]['external'])->toBeTrue();

    expect(fn () => $service->recordExternalRefund($order, $txn, 'x', 10.0, 'SAR', 'WH-2'))
        ->toThrow(RuntimeException::class, __('message.ERROR.PAYMENT_CURRENCY_UNSUPPORTED', ['currency' => 'SAR']));

    expect(fn () => $service->recordExternalRefund($order, $txn, 'x', 500.0, 'KWD', 'WH-3'))
        ->toThrow(RuntimeException::class, __('message.ERROR.WRONG_REFUND'));
});

it('reports the remaining refundable balance without locking', function () {
    $order = payRfOrder();
    payRfTxn($order);

    expect(payRfService()->ledgerRemaining($order->id))->toBe([
        'transaction_id' => Transaction::query()->first()->id,
        'currency' => 'KWD',
        'paid_minor' => 100000,
        'refunded_minor' => 0,
        'remaining_minor' => 100000,
    ]);

    payRfService()->refund($order, 25.0, null, 'k-led', payRfActor());

    $remaining = payRfService()->ledgerRemaining($order->id);
    expect($remaining['refunded_minor'])->toBe(25000)->and($remaining['remaining_minor'])->toBe(75000);

    expect(payRfService()->ledgerRemaining(payRfOrder()->id))->toBeNull();
});

it('keeps the after-commit payment events dispatchable with a persisted order', function () {
    $order = payRfOrder();

    $succeeded = new PaymentSucceeded($order);
    $failed = new PaymentFailed($order);

    expect($succeeded->order->is($order))->toBeTrue()
        ->and($failed->order->is($order))->toBeTrue()
        ->and($succeeded)->toBeInstanceOf(ShouldDispatchAfterCommit::class)
        ->and($failed)->toBeInstanceOf(ShouldDispatchAfterCommit::class);
});
