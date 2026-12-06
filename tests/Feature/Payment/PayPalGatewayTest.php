<?php

// B8i6c4: legacy app/Services/Gateway/PayPalGateway.php (all 753 lines). No real keys, no real calls: the
// adapter's own client-factory seam receives an in-memory fake of the srmklive client.

use App\Services\Gateway\PayPalGateway;
use App\Services\Payment\PaymentCurrencyResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Currency\Models\Currency;
use Modules\Order\Models\Order;
use Modules\Order\Models\Transaction;

uses(RefreshDatabase::class);

class PayPalFakeClient
{
    /** @var array<string, mixed> */
    public array $answers = [];

    /** @var array<int, array{0: string, 1: array}> */
    public array $calls = [];

    /** @var array<string, string> */
    public array $headers = [];

    public function setRequestHeader(string $name, string $value): self
    {
        $this->headers[$name] = $value;

        return $this;
    }

    public function __call(string $method, array $args): mixed
    {
        $this->calls[] = [$method, $args];
        $answer = $this->answers[$method] ?? null;

        if ($answer instanceof Throwable) {
            throw $answer;
        }

        return is_callable($answer) ? $answer(...$args) : $answer;
    }
}

function payPpOrder(array $attributes = []): Order
{
    static $n = 0;
    $n++;

    return Order::create(array_merge([
        'name' => 'PayPal Order '.$n,
        'user_phone' => '+2010123600'.$n,
        'status' => 'pending',
        'payment_status' => 'payment-pending',
        'fulfillment_status' => 'unfulfilled',
        'price' => 100,
        'total_price' => 100,
        'shipping_price' => 0,
        'currency_code' => 'USD',
        'payment_method' => 'online',
        'payment_gateway' => 'paypal',
        'fulfillment_type' => 'delivery',
        'shipping_method' => 'SCHEDULED',
    ], $attributes));
}

function payPpGateway(PayPalFakeClient $client): PayPalGateway
{
    return new PayPalGateway(app(PaymentCurrencyResolver::class), fn () => $client);
}

function payPpCompleted(string $id = 'PP-1', string $value = '25.00', string $currency = 'USD', string $captureStatus = 'COMPLETED', ?string $captureValue = null): array
{
    return [
        'id' => $id,
        'status' => 'COMPLETED',
        'intent' => 'CAPTURE',
        'payer' => ['email_address' => 'pii@x.test'],
        'purchase_units' => [[
            'amount' => ['value' => $value, 'currency_code' => $currency],
            'payments' => ['captures' => [[
                'id' => 'CAP-1',
                'status' => $captureStatus,
                'amount' => ['value' => $captureValue ?? $value, 'currency_code' => $currency],
            ]]],
        ]],
    ];
}

beforeEach(function () {
    foreach (['USD' => 2, 'KWD' => 3] as $code => $places) {
        Currency::query()->firstOrCreate(['code' => $code], ['name' => ['en' => $code, 'ar' => $code], 'symbol' => $code, 'decimal_places' => $places, 'is_active' => true]);
    }
});

it('creates an order with a per-attempt request id, currency-exponent value and attempt correlation', function () {
    $client = new PayPalFakeClient;
    $client->answers['createOrder'] = ['id' => 'PP-9', 'status' => 'CREATED', 'links' => [['rel' => 'self', 'href' => 'x'], ['rel' => 'approve', 'href' => 'https://pp.test/approve/9']], 'payer' => ['x' => 1]];
    $order = payPpOrder();

    $result = payPpGateway($client)->createInvoice($order, 12.5, 'https://cb', 'https://err', ['payment_attempt' => 3, 'attempt_ref' => ' ref-5 ']);

    expect($result->success)->toBeTrue()
        ->and($result->redirectUrl)->toBe('https://pp.test/approve/9')
        ->and($result->gatewayTransactionId)->toBe('PP-9')
        ->and($result->amount)->toBe(12.5)
        ->and($result->currency)->toBe('USD')
        ->and($result->status)->toBe('pending')
        ->and($result->rawResponse)->toBe(['id' => 'PP-9', 'status' => 'CREATED']);

    $payload = $client->calls[0][1][0];

    expect($client->headers['PayPal-Request-Id'])->toBe('order-'.$order->id.'-3')
        ->and($payload['intent'])->toBe('CAPTURE')
        ->and($payload['purchase_units'][0]['reference_id'])->toBe('order-'.$order->id)
        ->and($payload['purchase_units'][0]['invoice_id'])->toBe((string) $order->id)
        ->and($payload['purchase_units'][0]['custom_id'])->toBe('ref-5')
        ->and($payload['purchase_units'][0]['amount'])->toBe(['currency_code' => 'USD', 'value' => '12.50'])
        ->and($payload['application_context'])->toBe(['return_url' => 'https://cb', 'cancel_url' => 'https://err']);
});

it('refuses unsupported currency and non-positive amounts, and fails closed on provider problems', function () {
    $client = new PayPalFakeClient;
    $gateway = payPpGateway($client);

    expect($gateway->createInvoice(payPpOrder(['currency_code' => 'KWD']), 10.0, 'c', 'e')->errorMessage)
        ->toBe(__('message.ERROR.PAYMENT_CURRENCY_UNSUPPORTED', ['currency' => 'KWD']))
        ->and($gateway->createInvoice(payPpOrder(), 0.0, 'c', 'e')->errorMessage)->toBe('Invalid payment amount')
        ->and($client->calls)->toBe([]);

    $client->answers['createOrder'] = ['error' => 'boom'];
    expect($gateway->createInvoice(payPpOrder(), 5.0, 'c', 'e')->errorMessage)->toBe('No response from payment gateway');

    $client->answers['createOrder'] = ['id' => 'PP-1', 'links' => []];
    expect($gateway->createInvoice(payPpOrder(), 5.0, 'c', 'e')->errorMessage)->toBe('Invalid gateway response');

    $client->answers['createOrder'] = new RuntimeException('secret leak');
    expect($gateway->createInvoice(payPpOrder(), 5.0, 'c', 'e')->errorMessage)->toBe('Payment gateway request failed');
});

it('probes read-only: completed is paid, voided failed, approved open, errors inconclusive', function () {
    $client = new PayPalFakeClient;
    $gateway = payPpGateway($client);

    $client->answers['showOrderDetails'] = payPpCompleted('PP-1', '25.00');
    $paid = $gateway->probePaymentStatus('PP-1');
    expect($paid->success)->toBeTrue()->and($paid->status)->toBe('paid')->and($paid->amount)->toBe(25.0)->and($paid->currency)->toBe('USD')
        ->and($paid->rawResponse)->toBe(['id' => 'PP-1', 'status' => 'COMPLETED', 'intent' => 'CAPTURE', 'amount' => '25.00', 'currency' => 'USD']);

    $client->answers['showOrderDetails'] = ['id' => 'PP-1', 'status' => 'VOIDED'];
    $voided = $gateway->probePaymentStatus('PP-1');
    expect($voided->success)->toBeFalse()->and($voided->status)->toBe('failed')->and($voided->errorMessage)->toBe('Payment not completed');

    $client->answers['showOrderDetails'] = ['id' => 'PP-1', 'status' => 'APPROVED'];
    $open = $gateway->probePaymentStatus('PP-1');
    expect($open->success)->toBeTrue()->and($open->status)->toBe('pending')->and($open->rawResponse['_probe_provider_status'])->toBe('APPROVED');

    $client->answers['showOrderDetails'] = ['error' => 'x'];
    $down = $gateway->probePaymentStatus('PP-1');
    expect($down->success)->toBeFalse()->and($down->status)->toBe('pending');

    $client->answers['showOrderDetails'] = new RuntimeException('x');
    expect($gateway->probePaymentStatus('PP-1')->errorMessage)->toBe('Payment gateway request failed')
        ->and($gateway->probePaymentStatus(' ')->errorMessage)->toBe('Invalid gateway response');
});

it('treats a completed order whose captures do not match the purchase units as a mismatch', function () {
    $client = new PayPalFakeClient;
    $client->answers['showOrderDetails'] = payPpCompleted('PP-2', '25.00', 'USD', 'COMPLETED', '24.00');

    $result = payPpGateway($client)->probePaymentStatus('PP-2');

    expect($result->success)->toBeFalse()->and($result->status)->toBe('failed')->and($result->errorMessage)->toBe('Payment amount mismatch');

    $client->answers['showOrderDetails'] = payPpCompleted('PP-3', '25.00', 'USD', 'PENDING');
    expect(payPpGateway($client)->probePaymentStatus('PP-3')->errorMessage)->toBe('Payment amount mismatch');
});

it('captures explicitly with a stable idempotency key and reconciles an already-captured race', function () {
    $client = new PayPalFakeClient;
    $gateway = payPpGateway($client);

    $client->answers['capturePaymentOrder'] = payPpCompleted('PP-4', '10.00');
    $ok = $gateway->capturePayment('PP-4');
    expect($ok->success)->toBeTrue()->and($ok->status)->toBe('paid')->and($client->headers['PayPal-Request-Id'])->toBe('capture-PP-4');

    $client->answers['capturePaymentOrder'] = ['error' => ['details' => [['issue' => 'ORDER_ALREADY_CAPTURED']]]];
    $client->answers['showOrderDetails'] = payPpCompleted('PP-4', '10.00');
    expect($gateway->capturePayment('PP-4')->success)->toBeTrue();

    $client->answers['showOrderDetails'] = ['id' => 'PP-4', 'status' => 'APPROVED'];
    $ambiguous = $gateway->capturePayment('PP-4');
    expect($ambiguous->success)->toBeFalse()->and($ambiguous->status)->toBe('pending')->and($ambiguous->errorMessage)->toBe('No response from payment gateway');

    $client->answers['capturePaymentOrder'] = new RuntimeException('timeout');
    expect($gateway->capturePayment('PP-4')->status)->toBe('pending')
        ->and($gateway->capturePayment('')->errorMessage)->toBe('Invalid gateway response');
});

it('verifies by capturing an approved order and returns completed orders as they are', function () {
    $client = new PayPalFakeClient;
    $gateway = payPpGateway($client);

    $client->answers['showOrderDetails'] = ['id' => 'PP-5', 'status' => 'APPROVED'];
    $client->answers['capturePaymentOrder'] = payPpCompleted('PP-5', '8.00');
    $captured = $gateway->verifyPayment('PP-5');
    expect($captured->success)->toBeTrue()->and($captured->status)->toBe('paid')
        ->and(collect($client->calls)->pluck(0)->contains('capturePaymentOrder'))->toBeTrue();

    $client->calls = [];
    $client->answers['showOrderDetails'] = payPpCompleted('PP-5', '8.00');
    expect($gateway->verifyPayment('PP-5')->status)->toBe('paid')
        ->and(collect($client->calls)->pluck(0)->contains('capturePaymentOrder'))->toBeFalse();

    $client->answers['showOrderDetails'] = ['id' => 'PP-5', 'status' => 'VOIDED'];
    expect($gateway->verifyPayment('PP-5')->status)->toBe('failed');

    // Legacy quirk (PayPalGateway.php:329-331): an open CREATED/APPROVED-other
    // session comes back as the probe itself — success with a pending status —
    // not as a failure. Pinned as-is: the port is verbatim.
    $client->answers['showOrderDetails'] = ['id' => 'PP-5', 'status' => 'CREATED'];
    $created = $gateway->verifyPayment('PP-5');
    expect($created->success)->toBeTrue()->and($created->status)->toBe('pending');

    $client->answers['showOrderDetails'] = ['error' => 'x'];
    $unread = $gateway->verifyPayment('PP-5');
    expect($unread->success)->toBeFalse()->and($unread->status)->toBe('failed')->and($unread->errorMessage)->toBe('No response from payment gateway');
});

it('refunds exactly one completed capture and counts only a COMPLETED refund', function () {
    $order = payPpOrder();
    Transaction::create(['order_id' => $order->id, 'payment_method' => 'paypal', 'status' => 'paid', 'amount' => 100, 'currency' => 'USD', 'gateway_transaction_id' => 'PP-77']);

    $client = new PayPalFakeClient;
    $gateway = payPpGateway($client);
    $client->answers['showOrderDetails'] = payPpCompleted('PP-77', '100.00');
    $client->answers['refundCapturedPayment'] = ['id' => 'RF-1', 'status' => 'COMPLETED', 'amount' => ['value' => '40.00']];

    $ok = $gateway->refund($order, 40.0, 'damaged');

    expect($ok->success)->toBeTrue()->and($ok->gatewayTransactionId)->toBe('RF-1')->and($ok->amount)->toBe(40.0)->and($ok->status)->toBe('refunded');

    $refundCall = collect($client->calls)->first(fn ($c) => $c[0] === 'refundCapturedPayment');
    expect($refundCall[1])->toBe(['CAP-1', 'order-'.$order->id, 40.0, 'damaged']);

    $client->answers['refundCapturedPayment'] = ['id' => 'RF-2', 'status' => 'PENDING'];
    expect($gateway->refund($order, 10.0)->errorMessage)->toBe('Refund not confirmed by gateway');

    $client->answers['refundCapturedPayment'] = ['error' => 'x'];
    expect($gateway->refund($order, 10.0)->errorMessage)->toBe('No response from payment gateway');
});

it('refuses refunds on ambiguous, missing or non-completed captures and bad input', function () {
    $order = payPpOrder();
    $client = new PayPalFakeClient;
    $gateway = payPpGateway($client);

    expect($gateway->refund($order, 0.0)->errorMessage)->toBe('Invalid refund amount')
        ->and($gateway->refund($order, 5.0)->errorMessage)->toBe('No paid transaction found for this order');

    Transaction::create(['order_id' => $order->id, 'payment_method' => 'paypal', 'status' => 'paid', 'amount' => 100, 'currency' => 'USD', 'gateway_transaction_id' => 'PP-88']);

    $client->answers['showOrderDetails'] = ['id' => 'PP-88', 'purchase_units' => [['payments' => ['captures' => []]]]];
    expect($gateway->refund($order, 5.0)->errorMessage)->toBe('No captured payment found for this order');

    $two = payPpCompleted('PP-88', '10.00');
    $two['purchase_units'][0]['payments']['captures'][] = ['id' => 'CAP-2', 'status' => 'COMPLETED', 'amount' => ['value' => '10.00', 'currency_code' => 'USD']];
    $client->answers['showOrderDetails'] = $two;
    expect($gateway->refund($order, 5.0)->errorMessage)->toBe('Ambiguous captured payments for this order');

    $client->answers['showOrderDetails'] = payPpCompleted('PP-88', '10.00', 'USD', 'PENDING');
    expect($gateway->refund($order, 5.0)->errorMessage)->toBe('Captured payment is not refundable');

    $client->answers['showOrderDetails'] = ['error' => 'x'];
    expect($gateway->refund($order, 5.0)->errorMessage)->toBe('No response from payment gateway');
});

it('reports identity, configuration and currency support from config', function () {
    $gateway = payPpGateway(new PayPalFakeClient);

    expect($gateway->name())->toBe('paypal')->and($gateway->code())->toBe('paypal')
        ->and($gateway->supportsCurrency('usd'))->toBeTrue()->and($gateway->supportsCurrency('KWD'))->toBeFalse();

    config(['payment.gateways.paypal.client_id' => 'id', 'payment.gateways.paypal.client_secret' => '']);
    expect($gateway->isConfigured())->toBeFalse();

    config(['payment.gateways.paypal.client_secret' => 'secret']);
    expect($gateway->isConfigured())->toBeTrue();
});
