<?php

// B8i6c6: legacy app/Services/Gateway/TamaraGateway.php (all 1804 lines). No real keys, no real calls:
// every provider interaction goes through Http::fake, so the real payloads, paths and verdicts are exercised offline.

use App\Services\Gateway\TamaraGateway;
use App\Services\Payment\CustomerContactResolver;
use App\Services\Payment\PaymentCurrencyResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Modules\Currency\Models\Currency;
use Modules\Order\Models\Order;
use Modules\Order\Models\Transaction;

uses(RefreshDatabase::class);

class TmaraFakeHttp
{
    /** @var array<string, list<array{0: int, 1: mixed}|null>> */
    private array $queues = [];

    /** @var array<string, array{0: int, 1: mixed}|null> */
    private array $sticky = [];

    /** @var list<array{method: string, url: string, data: array, auth: ?string}> */
    public array $calls = [];

    public function queue(string $method, string $urlContains, int $status, mixed $body): self
    {
        $this->queues[$method.' '.$urlContains][] = [$status, $body];

        return $this;
    }

    public function boom(string $method, string $urlContains): self
    {
        $this->queues[$method.' '.$urlContains][] = null;

        return $this;
    }

    public function install(): self
    {
        Http::fake(function (Request $request) {
            $this->calls[] = [
                'method' => $request->method(),
                'url' => $request->url(),
                'data' => $request->data(),
                'auth' => $request->header('Authorization')[0] ?? null,
            ];

            foreach (array_keys($this->queues) as $key) {
                [$method, $needle] = explode(' ', $key, 2);

                if ($request->method() !== $method || ! str_contains($request->url(), $needle)) {
                    continue;
                }

                // Each queued answer is consumed once; the last one stays
                // sticky so repeat calls to the same endpoint keep answering.
                if ($this->queues[$key] !== []) {
                    $response = array_shift($this->queues[$key]);
                    $this->sticky[$key] = $response;
                } else {
                    $response = $this->sticky[$key] ?? null;
                }

                if ($response === null) {
                    throw new ConnectionException('timeout');
                }

                return Http::response($response[1], $response[0]);
            }

            return Http::response(['error' => 'unexpected '.$request->method().' '.$request->url()], 500);
        });

        return $this;
    }

    /** @return list<array{method: string, url: string, data: array, auth: ?string}> */
    public function byMethod(string $method): array
    {
        return array_values(array_filter($this->calls, fn ($c) => $c['method'] === $method));
    }
}

function payTmOrder(array $attributes = []): Order
{
    static $n = 0;
    $n++;

    return Order::create(array_merge([
        'name' => 'Tamara Buyer '.$n,
        'user_phone' => '+9655000000'.$n,
        'status' => 'pending',
        'payment_status' => 'payment-pending',
        'fulfillment_status' => 'unfulfilled',
        'price' => 90,
        'total_price' => 100,
        'product_tax_amount' => 5,
        'order_tax_amount' => 0,
        'shipping_price' => 10,
        'fast_shipping_fee' => 0,
        'coupon_discount' => 5,
        'promotion_discount' => 0,
        'currency_code' => 'KWD',
        'payment_method' => 'online',
        'payment_gateway' => 'tamara',
        'fulfillment_type' => 'delivery',
        'shipping_method' => 'SCHEDULED',
        'address' => ['city' => 'Kuwait City', 'street' => 'Street 7', 'country_code' => 'KW'],
    ], $attributes));
}

function payTmGateway(): TamaraGateway
{
    return new TamaraGateway(app(PaymentCurrencyResolver::class), app(CustomerContactResolver::class));
}

function payTmOrderPayload(string $status, array $extra = []): array
{
    return array_merge([
        'order_id' => 'ord-1',
        'checkout_id' => 'chk-1',
        'status' => $status,
        'order_reference_id' => 'ref-1',
        'total_amount' => ['amount' => 100.0, 'currency' => 'KWD'],
        'amounts' => [
            'captured_amount' => ['amount' => 0, 'currency' => 'KWD'],
            'refunded_amount' => ['amount' => 0, 'currency' => 'KWD'],
        ],
        'consumer' => ['first_name' => 'PII', 'email' => 'pii@x.test', 'phone_number' => '+9655'],
        'transactions' => [],
    ], $extra);
}

function payTmShipment(array $overrides = []): array
{
    return array_merge([
        'shipped_at' => '2026-12-01T10:00:00+03:00',
        'shipping_company' => 'Aramex',
        'tracking_number' => 'TRK-1',
        'items' => [[
            'reference_id' => 'ORD-1',
            'sku' => 'ORD-1',
            'name' => 'Order ORD-1',
            'quantity' => 1,
            'unit_price' => 40.0,
            'tax_amount' => 0.0,
            'discount_amount' => 0.0,
            'total_amount' => 40.0,
        ]],
    ], $overrides);
}

beforeEach(function () {
    Http::swap(new HttpFactory);
    config([
        'payment.gateways.tamara.api_token' => 'api-token-1',
        'payment.gateways.tamara.notification_token' => 'notif-token-1',
        'payment.gateways.tamara.environment' => 'sandbox',
        'payment.gateways.tamara.api_url' => null,
        'payment.gateways.tamara.capture_attempts' => 2,
    ]);

    foreach (['KWD' => 3, 'SAR' => 2, 'USD' => 2] as $code => $places) {
        Currency::query()->firstOrCreate(['code' => $code], ['name' => ['en' => $code, 'ar' => $code], 'symbol' => $code, 'decimal_places' => $places, 'is_active' => true]);
    }
});

it('creates a checkout session with the documented composition and refs', function () {
    $http = (new TmaraFakeHttp)->queue('POST', '/checkout', 200, [
        'order_id' => 'ord-1',
        'checkout_id' => 'chk-1',
        'status' => 'created',
        'checkout_url' => 'https://tamara.test/checkout/1',
        'consumer' => ['email' => 'pii@x.test'],
    ])->install();

    $order = payTmOrder();
    $result = payTmGateway()->createInvoice($order, 100.0, 'https://shop.test/cb', 'https://shop.test/err', ['attempt_ref' => 'ref-9']);

    expect($result->success)->toBeTrue()
        ->and($result->redirectUrl)->toBe('https://tamara.test/checkout/1')
        ->and($result->gatewayTransactionId)->toBe('ord-1')
        ->and($result->amount)->toBe(100.0)
        ->and($result->currency)->toBe('KWD')
        ->and($result->status)->toBe('pending')
        ->and($result->rawResponse)->toBe([
            'order_id' => 'ord-1',
            'checkout_id' => 'chk-1',
            'status' => 'created',
            'order_reference_id' => 'ref-9',
        ]);

    $call = $http->byMethod('POST')[0];
    $payload = $call['data'];
    $reference = $order->order_number ?? $order->id;

    expect($call['url'])->toBe('https://api-sandbox.tamara.co/checkout')
        ->and($call['auth'])->toBe('Bearer api-token-1')
        ->and($payload['order_reference_id'])->toBe('ref-9')
        ->and($payload['order_number'])->toBe((string) $reference)
        ->and($payload['total_amount'])->toBe(['amount' => 100.0, 'currency' => 'KWD'])
        ->and($payload['tax_amount'])->toBe(['amount' => 5.0, 'currency' => 'KWD'])
        ->and($payload['shipping_amount'])->toBe(['amount' => 10.0, 'currency' => 'KWD'])
        // composition: items + tax + shipping - discount == total
        ->and($payload['items'][0])->toBe([
            'reference_id' => (string) $reference,
            'sku' => (string) $reference,
            'name' => 'Order '.$reference,
            'type' => 'Physical',
            'quantity' => 1,
            'unit_price' => ['amount' => 90.0, 'currency' => 'KWD'],
            'tax_amount' => ['amount' => 0.0, 'currency' => 'KWD'],
            'discount_amount' => ['amount' => 0.0, 'currency' => 'KWD'],
            'total_amount' => ['amount' => 90.0, 'currency' => 'KWD'],
        ])
        ->and($payload['consumer'])->toBe([
            'email' => 'order-'.$order->id.'@no-email.meem.local',
            'first_name' => 'Tamara',
            'last_name' => 'Buyer 1',
            'phone_number' => '+96550000001',
        ])
        ->and($payload['shipping_address'])->toBe([
            'first_name' => 'Tamara',
            'last_name' => 'Buyer 1',
            'line1' => 'Street 7',
            'city' => 'Kuwait City',
            'country_code' => 'KW',
        ])
        ->and($payload['country_code'])->toBe('KW')
        ->and($payload['description'])->toBe('Order '.$reference)
        ->and($payload['merchant_url'])->toBe([
            'success' => 'https://shop.test/cb',
            'cancel' => 'https://shop.test/cb',
            'failure' => 'https://shop.test/cb',
        ])
        ->and($payload['payment_type'])->toBe('PAY_BY_INSTALMENTS')
        ->and($payload['instalments'])->toBe(3)
        ->and($payload['platform'])->toBe('Meem')
        ->and($payload['locale'])->toBeIn(['ar_SA', 'en_US'])
        ->and($payload['risk_assessment'])->toHaveKeys(['is_premium_customer', 'account_creation_date', 'total_order_count', 'date_first_paid', 'date_last_paid'])
        ->and($payload['discount'])->toBe(['name' => 'Discount', 'amount' => ['amount' => 5.0, 'currency' => 'KWD']]);
});

it('refuses unsupported currency, bad amounts and a broken money composition', function () {
    $http = (new TmaraFakeHttp)->install();
    $gateway = payTmGateway();

    expect($gateway->createInvoice(payTmOrder(['currency_code' => 'USD']), 10.0, 'c', 'e')->errorMessage)
        ->toBe(__('message.ERROR.PAYMENT_CURRENCY_UNSUPPORTED', ['currency' => 'USD']))
        ->and($gateway->createInvoice(payTmOrder(), 0.0, 'c', 'e')->errorMessage)->toBe('Invalid payment amount')
        ->and($http->calls)->toBe([]);

    // a snapshot whose components exceed its own total must never reach Tamara
    $broken = payTmOrder(['total_price' => 10, 'product_tax_amount' => 20]);
    expect(fn () => $gateway->createInvoice($broken, 10.0, 'c', 'e'))->toThrow(RuntimeException::class);
});

it('fails closed on configuration, transport, provider and payload problems', function () {
    $http = (new TmaraFakeHttp)->install();
    $gateway = payTmGateway();

    config(['payment.gateways.tamara.api_token' => ' ']);
    expect($gateway->createInvoice(payTmOrder(), 5.0, 'c', 'e')->errorMessage)->toBe('Payment gateway is not configured');

    config(['payment.gateways.tamara.api_token' => 'api-token-1']);
    $http->boom('POST', '/checkout');
    expect($gateway->createInvoice(payTmOrder(), 5.0, 'c', 'e')->errorMessage)->toBe('Payment gateway error');

    $http->queue('POST', '/checkout', 422, ['errors' => [['error_code' => 'validation_error', 'data' => ['secret' => 'x']]]]);
    expect($gateway->createInvoice(payTmOrder(), 5.0, 'c', 'e')->errorMessage)->toBe('validation_error');

    $http->queue('POST', '/checkout', 200, 'not-json');
    expect($gateway->createInvoice(payTmOrder(), 5.0, 'c', 'e')->errorMessage)->toBe('Invalid gateway response');

    $http->queue('POST', '/checkout', 200, ['order_id' => 'ord-1', 'status' => 'created']);
    expect($gateway->createInvoice(payTmOrder(), 5.0, 'c', 'e')->errorMessage)->toBe('Invalid gateway response');
});

it('verifies from a fresh read: authorised and captured states are paid', function () {
    $http = (new TmaraFakeHttp)->install();
    $gateway = payTmGateway();

    expect($gateway->verifyPayment('bad id!')->errorMessage)->toBe('Invalid gateway transaction id')
        ->and($gateway->verifyPayment(str_repeat('a', 192))->errorMessage)->toBe('Invalid gateway transaction id');

    foreach (['authorised', 'partially_captured', 'fully_captured', 'partially_refunded', 'fully_refunded'] as $paidState) {
        $http->queue('GET', '/orders/ord-1', 200, payTmOrderPayload($paidState));
        $paid = $gateway->verifyPayment('ord-1');
        expect($paid->success)->toBeTrue()->and($paid->status)->toBe('paid')->and($paid->amount)->toBe(100.0)
            ->and($paid->currency)->toBe('KWD')
            ->and($paid->rawResponse)->not->toHaveKey('consumer');
    }

    foreach (['declined', 'expired', 'canceled'] as $failedState) {
        $http->queue('GET', '/orders/ord-1', 200, payTmOrderPayload($failedState));
        $failed = $gateway->verifyPayment('ord-1');
        expect($failed->status)->toBe('failed')->and($failed->errorMessage)->toBe(__('message.ERROR.PAYMENT_PROVIDER_DECLINED'));
    }

    $http->queue('GET', '/orders/ord-1', 200, payTmOrderPayload('updated'));
    expect($gateway->verifyPayment('ord-1')->errorMessage)->toBe('Remaining amounts pending after order modification');

    $http->queue('GET', '/orders/ord-1', 200, payTmOrderPayload('new'));
    expect($gateway->verifyPayment('ord-1')->errorMessage)->toBe('Customer did not complete checkout yet');

    $http->queue('GET', '/orders/ord-1', 200, payTmOrderPayload('something_new'));
    expect($gateway->verifyPayment('ord-1')->status)->toBe('pending');

    $http->boom('GET', '/orders/ord-1');
    $unread = $gateway->verifyPayment('ord-1');
    expect($unread->success)->toBeFalse()->and($unread->status)->toBe('pending')->and($unread->errorMessage)->toBe('Payment gateway error');
});

it('authorises an approved order exactly once and lets the fresh read decide', function () {
    $http = (new TmaraFakeHttp)->install();
    $gateway = payTmGateway();

    $http->queue('GET', '/orders/ord-1', 200, payTmOrderPayload('approved'))
        ->queue('POST', '/orders/ord-1/authorise', 200, ['order_id' => 'ord-1'])
        ->queue('GET', '/orders/ord-1', 200, payTmOrderPayload('authorised'));

    expect($gateway->verifyPayment('ord-1')->status)->toBe('paid')
        ->and($http->byMethod('POST'))->toHaveCount(1)
        ->and($http->byMethod('POST')[0]['url'])->toBe('https://api-sandbox.tamara.co/orders/ord-1/authorise');

    // a provider stuck on approved never spins: one attempt, then pending
    $http->queue('GET', '/orders/ord-1', 200, payTmOrderPayload('approved'))
        ->queue('POST', '/orders/ord-1/authorise', 200, [])
        ->queue('GET', '/orders/ord-1', 200, payTmOrderPayload('approved'));

    $stuck = $gateway->verifyPayment('ord-1');
    expect($stuck->success)->toBeFalse()->and($stuck->status)->toBe('pending')->and($stuck->errorMessage)->toBe('Payment not completed yet');
});

it('probes read-only and never authorises from the probe', function () {
    $http = (new TmaraFakeHttp)->install();
    $gateway = payTmGateway();

    $http->queue('GET', '/orders/ord-1', 200, payTmOrderPayload('approved'));
    $approved = $gateway->probePaymentStatus('ord-1');
    expect($approved->success)->toBeFalse()->and($approved->status)->toBe('pending')
        ->and($approved->errorMessage)->toBe('Payment not completed yet')
        ->and($http->byMethod('POST'))->toBe([]);

    $http->queue('GET', '/orders/ord-1', 200, payTmOrderPayload('authorised'));
    expect($gateway->probePaymentStatus('ord-1')->status)->toBe('paid');

    $http->boom('GET', '/orders/ord-1');
    expect($gateway->probePaymentStatus('ord-1')->status)->toBe('pending')
        ->and($gateway->probePaymentStatus('bad id!')->errorMessage)->toBe('Invalid gateway transaction id')
        ->and($http->byMethod('POST'))->toBe([]);
});

it('cancels an authorised order for a full-amount refund and records the provider state', function () {
    $order = payTmOrder();
    Transaction::create(['order_id' => $order->id, 'payment_method' => 'tamara', 'status' => 'paid', 'amount' => 100, 'currency' => 'KWD', 'gateway_transaction_id' => 'ord-1']);

    $http = (new TmaraFakeHttp)->install();
    $gateway = payTmGateway();

    $http->queue('GET', '/orders/ord-1', 200, payTmOrderPayload('authorised'))
        ->queue('POST', '/orders/ord-1/cancel', 200, ['order_id' => 'ord-1']);

    $cancel = $gateway->refund($order, 100.0);
    expect($cancel->success)->toBeTrue()->and($cancel->status)->toBe('cancelled')
        ->and($cancel->rawResponse['_outcome'])->toBe('cancel_confirmed')
        ->and($http->byMethod('POST')[0]['data'])->toBe(['total_amount' => ['amount' => 100.0, 'currency' => 'KWD']]);

    // partial refund of an uncaptured authorised order is refused outright
    $http->queue('GET', '/orders/ord-1', 200, payTmOrderPayload('authorised'));
    $partial = $gateway->refund($order, 40.0);
    expect($partial->success)->toBeFalse()->and($partial->status)->toBe('pending')
        ->and($partial->errorMessage)->toContain('Partial refund of an authorised');

    // 409 transition_not_allowed, then a fresh read that shows the cancel landed
    $http->queue('GET', '/orders/ord-1', 200, payTmOrderPayload('authorised'))
        ->queue('POST', '/orders/ord-1/cancel', 409, ['errors' => [['error_code' => 'transition_not_allowed']]])
        ->queue('GET', '/orders/ord-1', 200, payTmOrderPayload('canceled'));

    $raced = $gateway->refund($order, 100.0);
    expect($raced->success)->toBeTrue()->and($raced->status)->toBe('cancelled')
        ->and($raced->rawResponse['_outcome'])->toBe('cancel_confirmed');
});

it('refunds captured money only within the remaining captured amount', function () {
    $order = payTmOrder();
    Transaction::create(['order_id' => $order->id, 'payment_method' => 'tamara', 'status' => 'paid', 'amount' => 100, 'currency' => 'KWD', 'gateway_transaction_id' => 'ord-1']);

    $http = (new TmaraFakeHttp)->install();
    $gateway = payTmGateway();

    $captured = payTmOrderPayload('fully_captured', ['amounts' => [
        'captured_amount' => ['amount' => 100.0, 'currency' => 'KWD'],
        'refunded_amount' => ['amount' => 0.0, 'currency' => 'KWD'],
    ]]);

    $http->queue('GET', '/orders/ord-1', 200, $captured)
        ->queue('POST', '/payments/simplified-refund/ord-1', 200, ['refund_id' => 'rf-1', 'status' => 'fully_refunded', 'refunded_amount' => ['amount' => 40.0]]);

    $refund = $gateway->refund($order, 40.0, '  <b>damaged</b> item ');
    expect($refund->success)->toBeTrue()->and($refund->status)->toBe('fully_refunded')
        ->and($refund->rawResponse['_outcome'])->toBe('refund_recorded');

    $call = $http->byMethod('POST')[0];
    expect($call['url'])->toBe('https://api-sandbox.tamara.co/payments/simplified-refund/ord-1')
        ->and($call['data'])->toBe(['total_amount' => ['amount' => 40.0, 'currency' => 'KWD'], 'comment' => 'damaged item']);

    // exhausted capture: nothing left
    $http->queue('GET', '/orders/ord-1', 200, payTmOrderPayload('fully_refunded', ['amounts' => [
        'captured_amount' => ['amount' => 100.0, 'currency' => 'KWD'],
        'refunded_amount' => ['amount' => 100.0, 'currency' => 'KWD'],
    ]]));
    expect($gateway->refund($order, 10.0)->errorMessage)->toBe('Nothing left to refund on this Tamara order');

    // more than what remains captured
    $http->queue('GET', '/orders/ord-1', 200, payTmOrderPayload('partially_captured', ['amounts' => [
        'captured_amount' => ['amount' => 50.0, 'currency' => 'KWD'],
        'refunded_amount' => ['amount' => 0.0, 'currency' => 'KWD'],
    ]]));
    expect($gateway->refund($order, 60.0)->errorMessage)->toBe('Refund exceeds the remaining captured amount');

    // unrefundable provider state and a provider-side currency mismatch
    $http->queue('GET', '/orders/ord-1', 200, payTmOrderPayload('approved'));
    expect($gateway->refund($order, 10.0)->errorMessage)->toBe('Tamara order not refundable in state: approved');

    $http->queue('GET', '/orders/ord-1', 200, payTmOrderPayload('fully_captured', ['total_amount' => ['amount' => 100.0, 'currency' => 'SAR']]));
    expect($gateway->refund($order, 10.0)->errorMessage)->toBe('Payment amount or currency mismatch');
});

it('refuses refunds without a refundable transaction or on bad input', function () {
    $http = (new TmaraFakeHttp)->install();
    $gateway = payTmGateway();

    $order = payTmOrder();
    expect($gateway->refund($order, 0.0)->errorMessage)->toBe('Invalid payment amount')
        ->and($gateway->refund($order, 5.0)->errorMessage)->toBe('No refundable transaction found for this order')
        ->and($gateway->refund(payTmOrder(['currency_code' => 'USD']), 5.0)->errorMessage)
        ->toBe(__('message.ERROR.PAYMENT_CURRENCY_UNSUPPORTED', ['currency' => 'USD']));

    Transaction::create(['order_id' => $order->id, 'payment_method' => 'tamara', 'status' => 'paid', 'amount' => 100, 'currency' => 'KWD', 'gateway_transaction_id' => 'bad id!']);
    expect($gateway->refund($order, 5.0)->errorMessage)->toBe('Invalid gateway transaction id');

    Transaction::query()->update(['gateway_transaction_id' => 'ord-1']);
    $http->boom('GET', '/orders/ord-1');
    $unread = $gateway->refund($order, 5.0);
    expect($unread->success)->toBeFalse()->and($unread->status)->toBe('pending')->and($unread->errorMessage)->toBe('Payment gateway error')
        ->and($http->byMethod('POST'))->toBe([]);
});

it('captures a shipment only from a provably authorised order', function () {
    $http = (new TmaraFakeHttp)->install();
    $gateway = payTmGateway();
    $order = payTmOrder();

    expect($gateway->captureFromShipment($order, 'bad id!', payTmShipment())->errorMessage)->toBe('Invalid gateway transaction id')
        ->and($gateway->captureFromShipment($order, 'ord-1', ['items' => []])->errorMessage)->toBe('No shipped items provided for capture')
        ->and($gateway->captureFromShipment($order, 'ord-1', ['items' => [['total_amount' => 0]]])->errorMessage)->toBe('Invalid shipment item amount')
        ->and($gateway->captureFromShipment($order, 'ord-1', ['items' => ['nope']])->errorMessage)->toBe('Invalid shipment item payload');

    $http->queue('GET', '/orders/ord-1', 200, payTmOrderPayload('new'));
    expect($gateway->captureFromShipment($order, 'ord-1', payTmShipment())->errorMessage)->toBe('Tamara order not capturable in state: new');

    $http->queue('GET', '/orders/ord-1', 200, payTmOrderPayload('fully_captured'));
    expect($gateway->captureFromShipment($order, 'ord-1', payTmShipment())->errorMessage)->toBe('Capture already exists on the provider order (fully_captured)');

    $http->queue('GET', '/orders/ord-1', 200, payTmOrderPayload('authorised'));
    expect($gateway->captureFromShipment($order, 'ord-1', payTmShipment(['items' => [['total_amount' => 500.0]]]))->errorMessage)
        ->toBe('Capture would exceed the authorised amount');

    $http->boom('GET', '/orders/ord-1');
    $unread = $gateway->captureFromShipment($order, 'ord-1', payTmShipment());
    expect($unread->status)->toBe('pending')->and($unread->errorMessage)->toBe('Tamara order not capturable: provider state unreadable');

    expect($http->byMethod('POST'))->toBe([]);
});

it('records a shipment capture and arbitrates ambiguous outcomes from a fresh read', function () {
    $http = (new TmaraFakeHttp)->install();
    $gateway = payTmGateway();
    $order = payTmOrder();

    $http->queue('GET', '/orders/ord-1', 200, payTmOrderPayload('authorised'))
        ->queue('POST', '/payments/capture', 200, ['capture_id' => 'cap-1']);

    $capture = $gateway->captureFromShipment($order, 'ord-1', payTmShipment());
    expect($capture->success)->toBeTrue()->and($capture->status)->toBe('capture_recorded')
        ->and($capture->amount)->toBe(40.0)->and($capture->rawResponse['_capture_id'])->toBe('cap-1');

    $payload = $http->byMethod('POST')[0]['data'];
    expect($payload['order_id'])->toBe('ord-1')
        ->and($payload['total_amount'])->toBe(['amount' => 40.0, 'currency' => 'KWD'])
        ->and($payload['shipping_info'])->toBe(['shipped_at' => '2026-12-01T10:00:00+03:00', 'shipping_company' => 'Aramex', 'tracking_number' => 'TRK-1'])
        ->and($payload['items'][0]['total_amount'])->toBe(['amount' => 40.0, 'currency' => 'KWD']);

    // 2xx without a capture id: only a fresh captured read confirms it
    $http->queue('GET', '/orders/ord-1', 200, payTmOrderPayload('authorised'))
        ->queue('POST', '/payments/capture', 200, [])
        ->queue('GET', '/orders/ord-1', 200, payTmOrderPayload('fully_captured'));
    $confirmed = $gateway->captureFromShipment($order, 'ord-1', payTmShipment());
    expect($confirmed->success)->toBeTrue()->and($confirmed->rawResponse['_outcome'])->toBe('captured_fresh_confirmed');

    // 2xx without a capture id and the fresh read still authorised: pending
    $http->queue('GET', '/orders/ord-1', 200, payTmOrderPayload('authorised'))
        ->queue('POST', '/payments/capture', 200, [])
        ->queue('GET', '/orders/ord-1', 200, payTmOrderPayload('authorised'));
    $pending = $gateway->captureFromShipment($order, 'ord-1', payTmShipment());
    expect($pending->success)->toBeFalse()->and($pending->status)->toBe('pending')->and($pending->errorMessage)->toBe('Payment capture not confirmed yet');

    // transport failure on the POST is never blind-resent
    $http->queue('GET', '/orders/ord-1', 200, payTmOrderPayload('authorised'))
        ->boom('POST', '/payments/capture');
    $lost = $gateway->captureFromShipment($order, 'ord-1', payTmShipment());
    expect($lost->status)->toBe('pending')->and($lost->errorMessage)->toBe('Payment capture not confirmed yet');
});

it('resends a refused capture only when the fresh read proves nothing was captured', function () {
    $http = (new TmaraFakeHttp)->install();
    $gateway = payTmGateway();
    $order = payTmOrder();

    // 500, fresh read still authorised + uncaptured: one bounded resend lands
    $http->queue('GET', '/orders/ord-1', 200, payTmOrderPayload('authorised'))
        ->queue('POST', '/payments/capture', 500, [])
        ->queue('GET', '/orders/ord-1', 200, payTmOrderPayload('authorised'))
        ->queue('POST', '/payments/capture', 200, ['capture_id' => 'cap-2']);

    $retried = $gateway->captureFromShipment($order, 'ord-1', payTmShipment());
    expect($retried->success)->toBeTrue()->and($retried->rawResponse['_attempts'])->toBe(2);

    // 500, fresh read shows a capture already exists: pending, never a second add
    $http->queue('GET', '/orders/ord-1', 200, payTmOrderPayload('authorised'))
        ->queue('POST', '/payments/capture', 500, [])
        ->queue('GET', '/orders/ord-1', 200, payTmOrderPayload('fully_captured'));

    $raced = $gateway->captureFromShipment($order, 'ord-1', payTmShipment());
    expect($raced->success)->toBeFalse()->and($raced->status)->toBe('pending')
        ->and($raced->errorMessage)->toBe('Capture already exists on the provider order (fully_captured)');

    // 500, fresh read moved out of authorised: honest refusal, no resend
    $http->queue('GET', '/orders/ord-1', 200, payTmOrderPayload('authorised'))
        ->queue('POST', '/payments/capture', 500, [])
        ->queue('GET', '/orders/ord-1', 200, payTmOrderPayload('expired'));

    $moved = $gateway->captureFromShipment($order, 'ord-1', payTmShipment());
    expect($moved->success)->toBeFalse()->and($moved->status)->toBe('pending')
        ->and($moved->errorMessage)->toBe('Tamara order not capturable in state: expired');
});

it('cancels an authorised order and refuses to treat a capture as a cancellation', function () {
    $http = (new TmaraFakeHttp)->install();
    $gateway = payTmGateway();
    $order = payTmOrder();

    $http->queue('GET', '/orders/ord-1', 200, payTmOrderPayload('authorised'))
        ->queue('POST', '/orders/ord-1/cancel', 200, ['order_id' => 'ord-1']);
    $cancel = $gateway->cancelAuthorised($order, 'ord-1');
    expect($cancel->success)->toBeTrue()->and($cancel->status)->toBe('cancelled')
        ->and($cancel->rawResponse['_outcome'])->toBe('cancel_requested')
        ->and($http->byMethod('POST')[0]['data'])->toBe(['total_amount' => ['amount' => 100.0, 'currency' => 'KWD']]);

    $http->queue('GET', '/orders/ord-1', 200, payTmOrderPayload('canceled'));
    expect($gateway->cancelAuthorised($order, 'ord-1')->rawResponse['_outcome'])->toBe('cancel_confirmed');

    $http->queue('GET', '/orders/ord-1', 200, payTmOrderPayload('fully_captured'));
    expect($gateway->cancelAuthorised($order, 'ord-1')->errorMessage)->toBe('Capture already exists; cancellation is not a refund');

    $http->queue('GET', '/orders/ord-1', 200, payTmOrderPayload('approved'));
    expect($gateway->cancelAuthorised($order, 'ord-1')->errorMessage)->toBe('Tamara order not cancellable in state: approved');

    // authorised but already carrying captured money: hard refusal
    $http->queue('GET', '/orders/ord-1', 200, payTmOrderPayload('authorised', ['amounts' => [
        'captured_amount' => ['amount' => 10.0, 'currency' => 'KWD'],
        'refunded_amount' => ['amount' => 0.0, 'currency' => 'KWD'],
    ]]));
    expect($gateway->cancelAuthorised($order, 'ord-1')->errorMessage)->toBe('Order was captured before cancellation; refund via captured money instead');

    $http->boom('GET', '/orders/ord-1');
    expect($gateway->cancelAuthorised($order, 'ord-1')->errorMessage)->toBe('Payment gateway error')
        ->and($gateway->cancelAuthorised($order, 'bad id!')->errorMessage)->toBe('Invalid gateway transaction id');
});

it('fails the eligibility check open', function () {
    $http = (new TmaraFakeHttp)->install();
    $gateway = payTmGateway();

    $http->queue('POST', '/pre-checkout/v1/eligibility', 200, ['is_eligible' => false]);
    expect($gateway->isEligible(100.0, 'KWD', '+96550000000', null))->toBeFalse();

    $http->queue('POST', '/pre-checkout/v1/eligibility', 200, ['is_eligible' => true]);
    expect($gateway->isEligible(100.0, 'kwd', '+96550000000', 'x@y.test'))->toBeTrue();

    $call = $http->byMethod('POST')[0];
    expect($call['data'])->toBe([
        'order' => ['amount' => 100.0, 'currency' => 'KWD'],
        'customer' => ['phone_number' => '+96550000000', 'email' => ''],
    ]);

    $http->queue('POST', '/pre-checkout/v1/eligibility', 422, ['message' => 'nope']);
    expect($gateway->isEligible(100.0, 'KWD', null, null))->toBeTrue();

    $http->queue('POST', '/pre-checkout/v1/eligibility', 200, ['unexpected' => true]);
    expect($gateway->isEligible(100.0, 'KWD', null, null))->toBeTrue();

    $http->boom('POST', '/pre-checkout/v1/eligibility');
    expect($gateway->isEligible(100.0, 'KWD', null, null))->toBeTrue();

    // structurally unofferable currencies never call the provider
    expect($gateway->isEligible(100.0, 'USD', null, null))->toBeTrue();
});

it('reports identity, configuration and the closed currency enum', function () {
    $gateway = payTmGateway();

    expect($gateway->name())->toBe('Tamara')->and($gateway->code())->toBe('tamara')
        ->and($gateway->isConfigured())->toBeTrue()
        ->and($gateway->supportsCurrency('kwd'))->toBeTrue()->and($gateway->supportsCurrency('SAR'))->toBeTrue()
        // out-of-enum currency can never be sent, whatever the config list says
        ->and($gateway->supportsCurrency('USD'))->toBeFalse();

    config(['payment.gateways.tamara.environment' => 'mystery']);
    expect($gateway->isConfigured())->toBeFalse();

    config(['payment.gateways.tamara.environment' => 'production', 'payment.gateways.tamara.notification_token' => '']);
    expect($gateway->isConfigured())->toBeFalse();
});
