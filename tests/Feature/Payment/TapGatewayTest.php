<?php

// B8i6c2: legacy app/Services/Gateway/TapGateway.php (all 569 lines). No real keys, no real calls: Http is faked.
// The webhook route (named api.checkout.webhooks.tap in legacy) lands with B8i6e, so the test registers a
// stand-in with the same name for the `post.url` field.

use App\Services\Gateway\TapGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Modules\Currency\Models\Currency;
use Modules\Order\Models\Order;
use Modules\Order\Models\Transaction;

uses(RefreshDatabase::class);

function payTapOrder(array $attributes = []): Order
{
    static $n = 0;
    $n++;

    return Order::create(array_merge([
        'name' => 'Tap Order '.$n,
        'user_phone' => '+2010123400'.$n,
        'status' => 'pending',
        'payment_status' => 'payment-pending',
        'fulfillment_status' => 'unfulfilled',
        'price' => 100,
        'total_price' => 100,
        'shipping_price' => 0,
        'currency_code' => 'KWD',
        'payment_method' => 'online',
        'payment_gateway' => 'tap',
        'fulfillment_type' => 'delivery',
        'shipping_method' => 'SCHEDULED',
    ], $attributes));
}

function payTapFake(array|string $body, int $status = 200): void
{
    Http::swap(new Factory);
    Http::fake(['tap.test/*' => Http::response($body, $status)]);
}

function payTapGateway(): TapGateway
{
    config([
        'payment.gateways.tap.secret_key' => 'sk_test_ABC123',
        'payment.gateways.tap.base_url' => 'https://tap.test/v2/',
    ]);

    if (! Route::has('api.checkout.webhooks.tap')) {
        Route::post('checkout/webhooks/tap', fn () => 'ok')->name('api.checkout.webhooks.tap');
        Route::getRoutes()->refreshNameLookups();
    }

    return app(TapGateway::class);
}

beforeEach(function () {
    Currency::query()->firstOrCreate(['code' => 'KWD'], ['name' => ['en' => 'KWD', 'ar' => 'KWD'], 'symbol' => 'KWD', 'decimal_places' => 3, 'is_active' => true]);
});

it('creates a charge with a per-order idempotent reference, 3dp amount and allowlisted response', function () {
    payTapFake(['id' => 'chg_1', 'status' => 'INITIATED', 'transaction' => ['url' => 'https://tap.test/pay/1'], 'customer' => ['email' => 'pii@x.test'], 'card' => ['last_four' => '4242']]);
    $order = payTapOrder();

    $result = payTapGateway()->createInvoice($order, 100.12345, 'https://cb', 'https://err', ['k' => 'v']);

    expect($result->success)->toBeTrue()
        ->and($result->redirectUrl)->toBe('https://tap.test/pay/1')
        ->and($result->gatewayTransactionId)->toBe('chg_1')
        ->and($result->amount)->toBe(100.123)
        ->and($result->currency)->toBe('KWD')
        ->and($result->status)->toBe('pending')
        ->and($result->rawResponse)->toBe(['id' => 'chg_1', 'status' => 'INITIATED', 'redirect_url' => 'https://tap.test/pay/1']);

    Http::assertSent(fn ($r) => $r->url() === 'https://tap.test/v2/charges'
        && $r->hasHeader('Authorization', 'Bearer sk_test_ABC123')
        && $r['amount'] === 100.123
        && $r['currency'] === 'KWD'
        && $r['source']['id'] === 'src_all'
        && $r['redirect']['url'] === 'https://cb'
        && str_ends_with($r['post']['url'], '/checkout/webhooks/tap')
        && $r['reference']['order'] === (string) $order->id
        && $r['reference']['idempotent'] === 'order-'.$order->id
        && $r['metadata']['k'] === 'v'
        && $r['threeDSecure'] === true);
});

it('uses the attempt reference as the idempotent identity when supplied', function () {
    payTapFake(['id' => 'chg_2', 'transaction' => ['url' => 'https://tap.test/pay/2']]);

    payTapGateway()->createInvoice(payTapOrder(), 10.0, 'c', 'e', ['attempt_ref' => ' att-9 ']);

    Http::assertSent(fn ($r) => $r['reference']['idempotent'] === 'att-9');
});

it('refuses unsupported currency, non-positive amounts and a missing key before any call', function () {
    Http::fake();
    $gateway = payTapGateway();

    $usd = $gateway->createInvoice(payTapOrder(['currency_code' => 'JPY']), 10.0, 'c', 'e');
    expect($usd->errorMessage)->toBe(__('message.ERROR.PAYMENT_CURRENCY_UNSUPPORTED', ['currency' => 'JPY']));

    expect($gateway->createInvoice(payTapOrder(), 0.0, 'c', 'e')->errorMessage)->toBe('Invalid payment amount');

    config(['payment.gateways.tap.secret_key' => '']);
    expect($gateway->createInvoice(payTapOrder(), 5.0, 'c', 'e')->errorMessage)->toBe('Payment gateway is not configured');

    Http::assertNothingSent();
});

it('fails closed on provider errors, redacting key material, and on malformed charges', function () {
    payTapFake(['message' => 'bad key sk_live_SECRET99 <b>x</b>'], 401);
    $failed = payTapGateway()->createInvoice(payTapOrder(), 10.0, 'c', 'e');
    expect($failed->success)->toBeFalse()->and($failed->errorMessage)->toBe('bad key [redacted] x');

    payTapFake('nope', 500);
    expect(payTapGateway()->createInvoice(payTapOrder(), 10.0, 'c', 'e')->errorMessage)->toBe('Charge request failed (HTTP 500)');

    payTapFake(['id' => 'chg_3']);
    $noUrl = payTapGateway()->createInvoice(payTapOrder(), 10.0, 'c', 'e');
    expect($noUrl->errorMessage)->toBe('Invalid gateway response')->and($noUrl->rawResponse)->toBe(['id' => 'chg_3']);
});

it('returns a generic error when the transport throws', function () {
    Http::swap(new Factory);
    Http::fake(['tap.test/*' => fn () => throw new RuntimeException('timeout sk_test_leak')]);

    $result = payTapGateway()->createInvoice(payTapOrder(), 10.0, 'c', 'e');

    expect($result->success)->toBeFalse()->and($result->errorMessage)->toBe('Payment gateway error');
});

it('verifies success exclusively on CAPTURED and echoes provider amount and currency', function () {
    payTapFake(['id' => 'chg_9', 'status' => 'captured', 'amount' => 25.5, 'currency' => 'kwd']);
    $paid = payTapGateway()->verifyPayment('chg_9');

    expect($paid->success)->toBeTrue()->and($paid->status)->toBe('paid')->and($paid->amount)->toBe(25.5)->and($paid->currency)->toBe('KWD');

    Http::assertSent(fn ($r) => $r->method() === 'GET' && $r->url() === 'https://tap.test/v2/charges/chg_9');

    payTapFake(['id' => 'chg_9', 'status' => 'AUTHORIZED']);
    $other = payTapGateway()->verifyPayment('chg_9');
    expect($other->success)->toBeFalse()->and($other->status)->toBe('failed')->and($other->errorMessage)->toBe('Payment not completed')->and($other->currency)->toBeNull();
});

it('rejects malformed provider ids without calling the provider', function () {
    Http::fake();
    $gateway = payTapGateway();

    foreach (['', '../x', 'a b', str_repeat('a', 192)] as $bad) {
        expect($gateway->verifyPayment($bad)->errorMessage)->toBe('Invalid gateway transaction id')
            ->and($gateway->probePaymentStatus($bad)->errorMessage)->toBe('Invalid gateway transaction id');
    }

    Http::assertNothingSent();
});

it('probes read-only: captured paid, terminal statuses failed, everything else open, errors inconclusive', function () {
    payTapFake(['id' => 'chg_5', 'status' => 'CAPTURED', 'amount' => 1, 'currency' => 'KWD']);
    $paid = payTapGateway()->probePaymentStatus('chg_5');
    expect($paid->success)->toBeTrue()->and($paid->status)->toBe('paid')->and($paid->rawResponse['_probe_provider_status'])->toBe('CAPTURED');

    foreach (['DECLINED', 'ABANDONED', 'RESTRICTED', 'VOID', 'ERROR'] as $status) {
        payTapFake(['id' => 'chg_5', 'status' => $status]);
        $failed = payTapGateway()->probePaymentStatus('chg_5');
        expect($failed->success)->toBeFalse()->and($failed->status)->toBe('failed');
    }

    foreach (['INITIATED', 'WEIRD'] as $status) {
        payTapFake(['id' => 'chg_5', 'status' => $status]);
        $open = payTapGateway()->probePaymentStatus('chg_5');
        expect($open->success)->toBeTrue()->and($open->status)->toBe('pending');
    }

    payTapFake('x', 503);
    $down = payTapGateway()->probePaymentStatus('chg_5');
    expect($down->success)->toBeFalse()->and($down->status)->toBe('pending')->and($down->gatewayTransactionId)->toBe('chg_5');

    payTapFake('not json at all');
    expect(payTapGateway()->probePaymentStatus('chg_5')->errorMessage)->toBe('Invalid gateway response');
});

it('refunds only when Tap reports REFUNDED and sends the documented reason enum', function () {
    $order = payTapOrder();
    Transaction::create(['order_id' => $order->id, 'payment_method' => 'tap', 'status' => 'paid', 'amount' => 100, 'currency' => 'KWD', 'gateway_transaction_id' => 'chg_77']);

    payTapFake(['id' => 'ref_1', 'status' => 'REFUNDED', 'amount' => 40, 'currency' => 'KWD', 'charge_id' => 'chg_77', 'extra' => 'x']);
    $ok = payTapGateway()->refund($order, 40.0, str_repeat('r', 300));

    expect($ok->success)->toBeTrue()->and($ok->gatewayTransactionId)->toBe('ref_1')->and($ok->status)->toBe('succeeded')
        ->and($ok->rawResponse)->toBe(['id' => 'ref_1', 'status' => 'REFUNDED', 'amount' => 40, 'currency' => 'KWD', 'charge_id' => 'chg_77']);

    Http::assertSent(fn ($r) => $r->url() === 'https://tap.test/v2/refunds'
        && $r['charge_id'] === 'chg_77'
        && $r['amount'] === 40.0
        && $r['reason'] === 'requested_by_customer'
        && mb_strlen($r['metadata']['reason']) === 200);

    payTapFake(['id' => 'ref_2', 'status' => 'PENDING']);
    $pending = payTapGateway()->refund($order, 10.0);
    expect($pending->success)->toBeFalse()->and($pending->errorMessage)->toBe('Refund not confirmed by gateway');

    payTapFake([], 400);
    expect(payTapGateway()->refund($order, 10.0)->errorMessage)->toBe('Refund request failed (HTTP 400)');
});

it('refuses refunds for bad amounts or orders without a provider transaction', function () {
    Http::fake();
    $gateway = payTapGateway();

    expect($gateway->refund(payTapOrder(), 0.0)->errorMessage)->toBe('Invalid payment amount')
        ->and($gateway->refund(payTapOrder(), 5.0)->errorMessage)->toBe('No paid transaction found for this order');

    Http::assertNothingSent();
});

it('reports identity, configuration and currency support from config', function () {
    $gateway = payTapGateway();

    expect($gateway->name())->toBe('tap')->and($gateway->code())->toBe('tap')
        ->and($gateway->supportsCurrency('kwd'))->toBeTrue()->and($gateway->supportsCurrency('JPY'))->toBeFalse()
        ->and($gateway->isConfigured())->toBeTrue();

    config(['payment.gateways.tap.secret_key' => null]);
    expect($gateway->isConfigured())->toBeFalse();
});
