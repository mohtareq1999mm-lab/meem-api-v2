<?php

// B8i6c3: legacy app/Services/Gateway/StripeGateway.php (all 608 lines). No real keys, no real calls: the Stripe
// SDK runs on an in-memory HTTP client that answers from a route table.

use App\Services\Gateway\StripeGateway;
use App\Services\Payment\PaymentCurrencyResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Currency\Models\Currency;
use Modules\Order\Models\Order;
use Modules\Order\Models\Transaction;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;

uses(RefreshDatabase::class);

class PayStripeFakeHttp implements ClientInterface
{
    /** @var array<int, array{method: string, url: string, params: array, headers: array}> */
    public static array $requests = [];

    /** @var array<string, array{0: array, 1: int}|callable> */
    public static array $routes = [];

    public function request($method, $absUrl, $headers, $params, $hasFile)
    {
        self::$requests[] = ['method' => $method, 'url' => $absUrl, 'params' => $params, 'headers' => $headers];

        foreach (self::$routes as $needle => $answer) {
            if (str_contains($absUrl, $needle)) {
                [$body, $code] = $answer;

                return [json_encode($body), $code, []];
            }
        }

        return [json_encode(['error' => ['message' => 'no route']]), 404, []];
    }
}

function payStripeOrder(array $attributes = []): Order
{
    static $n = 0;
    $n++;

    return Order::create(array_merge([
        'name' => 'Stripe Order '.$n,
        'user_phone' => '+2010123500'.$n,
        'status' => 'pending',
        'payment_status' => 'payment-pending',
        'fulfillment_status' => 'unfulfilled',
        'price' => 100,
        'total_price' => 100,
        'shipping_price' => 0,
        'currency_code' => 'USD',
        'payment_method' => 'online',
        'payment_gateway' => 'stripe',
        'fulfillment_type' => 'delivery',
        'shipping_method' => 'SCHEDULED',
    ], $attributes));
}

function payStripeRoutes(array $routes): void
{
    PayStripeFakeHttp::$requests = [];
    PayStripeFakeHttp::$routes = $routes;
    ApiRequestor::setHttpClient(new PayStripeFakeHttp);
}

function payStripeGateway(): StripeGateway
{
    config(['payment.gateways.stripe.secret_key' => 'sk_test_ABC123']);

    return new StripeGateway(app(PaymentCurrencyResolver::class));
}

beforeEach(function () {
    foreach (['USD' => 2, 'KWD' => 3, 'JPY' => 0] as $code => $places) {
        Currency::query()->firstOrCreate(['code' => $code], ['name' => ['en' => $code, 'ar' => $code], 'symbol' => $code, 'decimal_places' => $places, 'is_active' => true]);
    }
});

afterEach(function () {
    ApiRequestor::setHttpClient(null);
});

it('converts minor units per currency exponent and back', function () {
    expect(StripeGateway::toMinorUnits(13.25, 'KWD'))->toBe(13250)
        ->and(StripeGateway::toMinorUnits(10.0, 'usd'))->toBe(1000)
        ->and(StripeGateway::toMinorUnits(10.4, 'JPY'))->toBe(10)
        ->and(StripeGateway::fromMinorUnits(13250, 'KWD'))->toBe(13.25)
        ->and(StripeGateway::fromMinorUnits(1000, 'USD'))->toBe(10.0)
        ->and(StripeGateway::fromMinorUnits(10, 'jpy'))->toBe(10.0);
});

it('creates a checkout session with minor units, session-id placeholders and an attempt idempotency key', function () {
    payStripeRoutes(['/v1/checkout/sessions' => [['id' => 'cs_1', 'object' => 'checkout.session', 'url' => 'https://stripe.test/c/1', 'status' => 'open', 'payment_status' => 'unpaid', 'customer_email' => 'pii@x.test'], 200]]);
    $order = payStripeOrder();

    $result = payStripeGateway()->createInvoice($order, 12.5, 'https://cb?x=1', 'https://err', ['attempt_ref' => ' a-7 ']);

    expect($result->success)->toBeTrue()
        ->and($result->redirectUrl)->toBe('https://stripe.test/c/1')
        ->and($result->gatewayTransactionId)->toBe('cs_1')
        ->and($result->amount)->toBe(12.5)
        ->and($result->currency)->toBe('USD')
        ->and($result->status)->toBe('pending')
        ->and($result->rawResponse)->toBe(['id' => 'cs_1', 'url' => 'https://stripe.test/c/1', 'status' => 'open', 'payment_status' => 'unpaid']);

    $sent = PayStripeFakeHttp::$requests[0];

    expect($sent['method'])->toBe('post')
        ->and($sent['params']['mode'])->toBe('payment')
        ->and($sent['params']['line_items'][0]['price_data']['unit_amount'])->toBe(1250)
        ->and($sent['params']['line_items'][0]['price_data']['currency'])->toBe('usd')
        ->and($sent['params']['success_url'])->toBe('https://cb?x=1&paymentId={CHECKOUT_SESSION_ID}')
        ->and($sent['params']['cancel_url'])->toBe('https://err?paymentId={CHECKOUT_SESSION_ID}')
        ->and($sent['params']['metadata']['order_id'])->toBe((string) $order->id)
        ->and($sent['params']['metadata']['attempt_ref'])->toBe(' a-7 ')
        ->and(implode('|', $sent['headers']))->toContain('Idempotency-Key: attempt-a-7');
});

it('refuses unsupported currency and non-positive amounts without calling Stripe', function () {
    payStripeRoutes([]);
    $gateway = payStripeGateway();

    expect($gateway->createInvoice(payStripeOrder(['currency_code' => 'JPY']), 10.0, 'c', 'e')->errorMessage)
        ->toBe(__('message.ERROR.PAYMENT_CURRENCY_UNSUPPORTED', ['currency' => 'JPY']))
        ->and($gateway->createInvoice(payStripeOrder(), 0.0, 'c', 'e')->errorMessage)->toBe('Invalid payment amount');

    expect(PayStripeFakeHttp::$requests)->toBe([]);
});

it('surfaces a redacted provider error and fails closed on a session without a link', function () {
    payStripeRoutes(['/v1/checkout/sessions' => [['error' => ['message' => 'Invalid key sk_live_SECRET99']], 401]]);
    $failed = payStripeGateway()->createInvoice(payStripeOrder(), 10.0, 'c', 'e');
    expect($failed->success)->toBeFalse()->and($failed->errorMessage)->toContain('[redacted]')->and($failed->errorMessage)->not->toContain('SECRET99');

    payStripeRoutes(['/v1/checkout/sessions' => [['id' => 'cs_2', 'object' => 'checkout.session', 'status' => 'open'], 200]]);
    $noUrl = payStripeGateway()->createInvoice(payStripeOrder(), 10.0, 'c', 'e');
    expect($noUrl->errorMessage)->toBe('Invalid gateway response')->and($noUrl->rawResponse)->toBe(['id' => 'cs_2', 'status' => 'open']);
});

it('verifies a paid session and cross-checks the payment intent', function () {
    payStripeRoutes([
        '/v1/checkout/sessions/cs_9' => [['id' => 'cs_9', 'object' => 'checkout.session', 'payment_status' => 'paid', 'amount_total' => 1250, 'currency' => 'usd', 'payment_intent' => 'pi_9'], 200],
        '/v1/payment_intents/pi_9' => [['id' => 'pi_9', 'object' => 'payment_intent', 'amount' => 1250, 'currency' => 'usd'], 200],
    ]);

    $paid = payStripeGateway()->verifyPayment('cs_9');

    expect($paid->success)->toBeTrue()->and($paid->status)->toBe('paid')->and($paid->amount)->toBe(12.5)->and($paid->currency)->toBe('USD')
        ->and($paid->gatewayTransactionId)->toBe('cs_9')
        ->and($paid->rawResponse['_payment_intent_id'])->toBe('pi_9');
});

it('fails a paid session whose payment intent disagrees on amount or currency', function () {
    payStripeRoutes([
        '/v1/checkout/sessions/cs_9' => [['id' => 'cs_9', 'object' => 'checkout.session', 'payment_status' => 'paid', 'amount_total' => 1250, 'currency' => 'usd', 'payment_intent' => 'pi_9'], 200],
        '/v1/payment_intents/pi_9' => [['id' => 'pi_9', 'object' => 'payment_intent', 'amount' => 999, 'currency' => 'usd'], 200],
    ]);

    $mismatch = payStripeGateway()->verifyPayment('cs_9');

    expect($mismatch->success)->toBeFalse()->and($mismatch->status)->toBe('failed')->and($mismatch->errorMessage)->toBe('Payment amount or currency mismatch');

    payStripeRoutes([
        '/v1/checkout/sessions/cs_9' => [['id' => 'cs_9', 'object' => 'checkout.session', 'payment_status' => 'paid', 'amount_total' => 1250, 'currency' => 'usd', 'payment_intent' => 'pi_9'], 200],
        '/v1/payment_intents/pi_9' => [['error' => ['message' => 'boom']], 500],
    ]);
    expect(payStripeGateway()->verifyPayment('cs_9')->success)->toBeFalse();
});

it('treats unpaid sessions and blank ids as not paid', function () {
    payStripeRoutes(['/v1/checkout/sessions/cs_3' => [['id' => 'cs_3', 'object' => 'checkout.session', 'payment_status' => 'unpaid', 'amount_total' => 500, 'currency' => 'kwd'], 200]]);

    $unpaid = payStripeGateway()->verifyPayment('cs_3');
    expect($unpaid->success)->toBeFalse()->and($unpaid->status)->toBe('failed')->and($unpaid->amount)->toBe(0.5)->and($unpaid->errorMessage)->toBe('Payment not completed');

    expect(payStripeGateway()->verifyPayment(' ')->errorMessage)->toBe('Invalid gateway transaction id');
});

it('probes read-only: paid delegates to verify, expired is failed, open stays open, errors inconclusive', function () {
    payStripeRoutes([
        '/v1/checkout/sessions/cs_p' => [['id' => 'cs_p', 'object' => 'checkout.session', 'payment_status' => 'paid', 'amount_total' => 100, 'currency' => 'usd'], 200],
    ]);
    expect(payStripeGateway()->probePaymentStatus('cs_p')->status)->toBe('paid');

    payStripeRoutes(['/v1/checkout/sessions/cs_p' => [['id' => 'cs_p', 'object' => 'checkout.session', 'payment_status' => 'unpaid', 'status' => 'expired'], 200]]);
    $expired = payStripeGateway()->probePaymentStatus('cs_p');
    expect($expired->success)->toBeFalse()->and($expired->status)->toBe('failed')->and($expired->errorMessage)->toBe('Checkout session expired');

    payStripeRoutes(['/v1/checkout/sessions/cs_p' => [['id' => 'cs_p', 'object' => 'checkout.session', 'payment_status' => 'unpaid', 'status' => 'open'], 200]]);
    $open = payStripeGateway()->probePaymentStatus('cs_p');
    expect($open->success)->toBeTrue()->and($open->status)->toBe('pending')->and($open->rawResponse['_probe_provider_status'])->toBe('open');

    payStripeRoutes(['/v1/checkout/sessions/cs_p' => [['error' => ['message' => 'x']], 500]]);
    $down = payStripeGateway()->probePaymentStatus('cs_p');
    expect($down->success)->toBeFalse()->and($down->status)->toBe('pending')->and($down->errorMessage)->toBe('Payment gateway error');

    expect(payStripeGateway()->probePaymentStatus('')->errorMessage)->toBe('Invalid gateway response');
});

it('refunds the payment intent behind the session and counts only succeeded refunds', function () {
    $order = payStripeOrder();
    Transaction::create(['order_id' => $order->id, 'payment_method' => 'stripe', 'status' => 'paid', 'amount' => 100, 'currency' => 'USD', 'gateway_transaction_id' => 'cs_77']);

    payStripeRoutes([
        '/v1/checkout/sessions/cs_77' => [['id' => 'cs_77', 'object' => 'checkout.session', 'payment_intent' => 'pi_77'], 200],
        '/v1/refunds' => [['id' => 're_1', 'object' => 'refund', 'status' => 'succeeded', 'amount' => 4000, 'currency' => 'usd', 'payment_intent' => 'pi_77', 'metadata' => ['x' => 'y']], 200],
    ]);

    $ok = payStripeGateway()->refund($order, 40.0, 'damaged');

    expect($ok->success)->toBeTrue()->and($ok->gatewayTransactionId)->toBe('re_1')->and($ok->amount)->toBe(40.0)->and($ok->status)->toBe('succeeded')
        ->and($ok->rawResponse)->toBe(['id' => 're_1', 'status' => 'succeeded', 'amount' => 4000, 'currency' => 'usd', 'payment_intent' => 'pi_77']);

    $refundCall = collect(PayStripeFakeHttp::$requests)->first(fn ($r) => str_ends_with($r['url'], '/v1/refunds'));
    expect($refundCall['params']['payment_intent'])->toBe('pi_77')->and($refundCall['params']['amount'])->toBe(4000)->and($refundCall['params']['metadata']['reason'])->toBe('damaged');

    payStripeRoutes([
        '/v1/checkout/sessions/cs_77' => [['id' => 'cs_77', 'object' => 'checkout.session', 'payment_intent' => 'pi_77'], 200],
        '/v1/refunds' => [['id' => 're_2', 'object' => 'refund', 'status' => 'pending'], 200],
    ]);
    expect(payStripeGateway()->refund($order, 10.0)->errorMessage)->toBe('Refund not confirmed by gateway');

    payStripeRoutes(['/v1/checkout/sessions/cs_77' => [['id' => 'cs_77', 'object' => 'checkout.session'], 200]]);
    expect(payStripeGateway()->refund($order, 10.0)->errorMessage)->toBe('No refundable payment reference found for this order');
});

it('refuses refunds for bad amounts or orders without a provider transaction', function () {
    payStripeRoutes([]);
    $gateway = payStripeGateway();

    expect($gateway->refund(payStripeOrder(), 0.0)->errorMessage)->toBe('Invalid payment amount')
        ->and($gateway->refund(payStripeOrder(), 5.0)->errorMessage)->toBe('No paid transaction found for this order');
});

it('resolves the checkout session that owns a payment intent', function () {
    payStripeRoutes(['/v1/checkout/sessions' => [['object' => 'list', 'data' => [['id' => 'cs_owner', 'object' => 'checkout.session']], 'has_more' => false, 'url' => '/v1/checkout/sessions'], 200]]);

    expect(payStripeGateway()->findSessionIdByPaymentIntent('pi_1'))->toBe('cs_owner')
        ->and(payStripeGateway()->findSessionIdByPaymentIntent(' '))->toBeNull();

    payStripeRoutes(['/v1/checkout/sessions' => [['object' => 'list', 'data' => [], 'has_more' => false, 'url' => '/v1/checkout/sessions'], 200]]);
    expect(payStripeGateway()->findSessionIdByPaymentIntent('pi_1'))->toBeNull();

    payStripeRoutes(['/v1/checkout/sessions' => [['error' => ['message' => 'x']], 500]]);
    expect(payStripeGateway()->findSessionIdByPaymentIntent('pi_1'))->toBeNull();
});

it('reports identity, configuration and currency support from config', function () {
    $gateway = payStripeGateway();

    expect($gateway->name())->toBe('stripe')->and($gateway->code())->toBe('stripe')
        ->and($gateway->supportsCurrency('usd'))->toBeTrue()->and($gateway->supportsCurrency('JPY'))->toBeFalse()
        ->and($gateway->isConfigured())->toBeTrue();

    config(['payment.gateways.stripe.secret_key' => null]);
    expect($gateway->isConfigured())->toBeFalse();
});
