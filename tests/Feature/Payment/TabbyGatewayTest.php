<?php

// B8i6c5: legacy app/Services/Gateway/TabbyGateway.php (all 983 lines). No real keys, no real calls:
// every provider interaction goes through Http::fake, so the real payloads, paths and verdicts are exercised offline.

use App\Services\Gateway\TabbyGateway;
use App\Services\Payment\CustomerContactResolver;
use App\Services\Payment\PaymentCurrencyResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Modules\Currency\Models\Currency;
use Modules\Order\Models\Order;
use Modules\Order\Models\Transaction;

uses(RefreshDatabase::class);

class TabbyFakeHttp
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

function payTabOrder(array $attributes = []): Order
{
    static $n = 0;
    $n++;

    return Order::create(array_merge([
        'name' => 'Tabby Buyer '.$n,
        'user_phone' => '+9715000000'.$n,
        'status' => 'pending',
        'payment_status' => 'payment-pending',
        'fulfillment_status' => 'unfulfilled',
        'price' => 50,
        'total_price' => 50,
        'shipping_price' => 0,
        'currency_code' => 'AED',
        'payment_method' => 'online',
        'payment_gateway' => 'tabby',
        'fulfillment_type' => 'delivery',
        'shipping_method' => 'SCHEDULED',
    ], $attributes));
}

function payTabGateway(): TabbyGateway
{
    return new TabbyGateway(app(PaymentCurrencyResolver::class), app(CustomerContactResolver::class));
}

function payTabPayment(string $status, array $extra = []): array
{
    return array_merge([
        'id' => 'pay-1',
        'status' => $status,
        'amount' => '50.00',
        'currency' => 'AED',
        'buyer' => ['name' => 'PII Buyer', 'email' => 'pii@x.test', 'phone' => '+9715'],
    ], $extra);
}

beforeEach(function () {
    Http::swap(new HttpFactory);
    config([
        'payment.gateways.tabby.secret_key' => 'sk_test_secret',
        'payment.gateways.tabby.base_url' => 'https://api.tabby.ai/api/v2',
        'payment.gateways.tabby.merchant_code' => 'mc-1',
        'payment.gateways.tabby.capture_attempts' => 0,
        'payment.gateways.tabby.capture_retry_delay_ms' => 0,
    ]);

    foreach (['AED' => 2, 'SAR' => 2, 'USD' => 2] as $code => $places) {
        Currency::query()->firstOrCreate(['code' => $code], ['name' => ['en' => $code, 'ar' => $code], 'symbol' => $code, 'decimal_places' => $places, 'is_active' => true]);
    }
});

it('creates a session with the documented envelope and echoes the hosted page link', function () {
    $http = (new TabbyFakeHttp)->queue('POST', '/checkout', 200, [
        'id' => 'sess-1',
        'status' => 'created',
        'payment' => ['id' => 'pay-1', 'amount' => '50.00', 'currency' => 'AED', 'buyer' => ['email' => 'pii@x.test']],
        'configuration' => ['available_products' => ['installments' => [['web_url' => 'https://tabby.test/hpp/1']]]],
    ])->install();

    $order = payTabOrder([
        'name' => 'Buyer One',
        'user_phone' => '+971500000001',
        'address' => ['city' => 'Dubai', 'street' => 'Street 1', 'zip' => '00000'],
    ]);

    $result = payTabGateway()->createInvoice($order, 50.0, 'https://shop.test/cb', 'https://shop.test/err', ['attempt_ref' => ' att-9 ']);

    expect($result->success)->toBeTrue()
        ->and($result->redirectUrl)->toBe('https://tabby.test/hpp/1')
        ->and($result->gatewayTransactionId)->toBe('pay-1')
        ->and($result->amount)->toBe(50.0)
        ->and($result->currency)->toBe('AED')
        ->and($result->status)->toBe('pending')
        // buyer PII is stripped before persistence
        ->and($result->rawResponse)->toBe([
            'id' => 'sess-1',
            'status' => 'created',
            'payment_id' => 'pay-1',
            'amount' => '50.00',
            'currency' => 'AED',
        ]);

    $call = $http->byMethod('POST')[0];
    $payload = $call['data'];

    expect($call['url'])->toBe('https://api.tabby.ai/api/v2/checkout')
        ->and($call['auth'])->toBe('Bearer sk_test_secret')
        ->and($payload['payment']['amount'])->toBe('50.00')
        ->and($payload['payment']['currency'])->toBe('AED')
        ->and($payload['payment']['buyer']['name'])->toBe('Buyer One')
        ->and($payload['payment']['buyer']['phone'])->toBe('+971500000001')
        ->and($payload['payment']['shipping_address'])->toBe(['city' => 'Dubai', 'address' => 'Street 1', 'zip' => '00000'])
        // Legacy quirk (TabbyGateway.php:136): the attempt_ref override writes a TOP-LEVEL `order`
        // key, not payment.order.reference_id, so the provider keeps seeing the order id. Pinned as-is.
        ->and($payload['order']['reference_id'])->toBe('att-9')
        ->and($payload['payment']['order']['reference_id'])->toBe((string) $order->id)
        ->and($payload['payment']['order']['items'][0])->toBe([
            'title' => 'Order #'.($order->order_number ?? $order->id),
            'quantity' => 1,
            'unit_price' => '50.00',
            'category' => 'Other',
        ])
        ->and($payload['payment']['buyer_history']['registered_since'])->toBe($order->created_at->toIso8601String())
        ->and($payload['payment']['meta'])->toBe(['order_id' => (string) $order->id])
        ->and($payload['lang'])->toBeIn(['ar', 'en'])
        ->and($payload['merchant_code'])->toBe('mc-1')
        // merchant_urls is a TOP-LEVEL sibling of payment, and all three roads hit the server callback
        ->and($payload['merchant_urls'])->toBe([
            'success' => 'https://shop.test/cb',
            'cancel' => 'https://shop.test/cb',
            'failure' => 'https://shop.test/cb',
        ]);
});

it('refuses unsupported currency and bad amounts without calling the provider', function () {
    $http = (new TabbyFakeHttp)->install();
    $gateway = payTabGateway();

    expect($gateway->createInvoice(payTabOrder(['currency_code' => 'USD']), 10.0, 'c', 'e')->errorMessage)
        ->toBe(__('message.ERROR.PAYMENT_CURRENCY_UNSUPPORTED', ['currency' => 'USD']))
        ->and($gateway->createInvoice(payTabOrder(), 0.0, 'c', 'e')->errorMessage)->toBe('Invalid payment amount')
        ->and($http->calls)->toBe([]);
});

it('fails closed on configuration, transport, provider and payload problems', function () {
    $http = (new TabbyFakeHttp)->install();
    $gateway = payTabGateway();

    config(['payment.gateways.tabby.secret_key' => ' ']);
    expect($gateway->createInvoice(payTabOrder(), 5.0, 'c', 'e')->errorMessage)->toBe('Payment gateway is not configured');

    config(['payment.gateways.tabby.secret_key' => 'sk_test_secret']);
    $http->boom('POST', '/checkout');
    expect($gateway->createInvoice(payTabOrder(), 5.0, 'c', 'e')->errorMessage)->toBe('Payment gateway error');

    $http->queue('POST', '/checkout', 400, ['error' => 'bad request with sk_live_abcdef and more']);
    $message = $gateway->createInvoice(payTabOrder(), 5.0, 'c', 'e')->errorMessage;
    expect($message)->toContain('[redacted]')->and($message)->not->toContain('sk_live_abcdef');

    $http->queue('POST', '/checkout', 200, 'not-json');
    expect($gateway->createInvoice(payTabOrder(), 5.0, 'c', 'e')->errorMessage)->toBe('Invalid gateway response');

    // rejected session without a hosted page link: provider decline, not a generic shape error
    $http->queue('POST', '/checkout', 200, ['id' => 'sess-2', 'status' => 'rejected', 'payment' => ['id' => 'pay-2']]);
    $rejected = $gateway->createInvoice(payTabOrder(), 5.0, 'c', 'e');
    expect($rejected->success)->toBeFalse()
        ->and($rejected->errorMessage)->toBe(__('message.ERROR.PAYMENT_PROVIDER_DECLINED'))
        ->and($rejected->rawResponse)->toBe(['id' => 'sess-2', 'status' => 'rejected', 'payment_id' => 'pay-2']);
});

it('verifies from a fresh server read: closed with captures is paid, everything open stays pending', function () {
    $http = (new TabbyFakeHttp)->install();
    $gateway = payTabGateway();

    foreach (['', str_repeat('a', 192), 'bad id!'] as $bad) {
        expect($gateway->verifyPayment($bad)->errorMessage)->toBe('Invalid gateway transaction id');
    }

    $http->queue('GET', '/payments/pay-1', 200, payTabPayment('CLOSED', ['captures' => [['id' => 'cap-1', 'amount' => '50.00']]]));
    $paid = $gateway->verifyPayment('pay-1');
    expect($paid->success)->toBeTrue()->and($paid->status)->toBe('paid')->and($paid->amount)->toBe(50.0)->and($paid->currency)->toBe('AED')
        ->and($paid->rawResponse)->toBe([
            'id' => 'pay-1',
            'status' => 'CLOSED',
            'amount' => '50.00',
            'currency' => 'AED',
            'captures' => [['id' => 'cap-1', 'amount' => '50.00']],
            '_capture' => ['reference_id' => 'capture-pay-1', 'requested' => false],
        ]);

    $http->queue('GET', '/payments/pay-1', 200, payTabPayment('CLOSED'));
    $closedEmpty = $gateway->verifyPayment('pay-1');
    expect($closedEmpty->success)->toBeFalse()->and($closedEmpty->status)->toBe('failed')
        ->and($closedEmpty->errorMessage)->toBe(__('message.ERROR.PAYMENT_PROVIDER_DECLINED'));

    foreach (['REJECTED', 'EXPIRED'] as $terminal) {
        $http->queue('GET', '/payments/pay-1', 200, payTabPayment($terminal));
        expect($gateway->verifyPayment('pay-1')->status)->toBe('failed');
    }

    $http->queue('GET', '/payments/pay-1', 200, payTabPayment('CREATED'));
    $created = $gateway->verifyPayment('pay-1');
    expect($created->success)->toBeFalse()->and($created->status)->toBe('pending')->and($created->errorMessage)->toBe('Payment not completed yet');

    $http->queue('GET', '/payments/pay-1', 200, payTabPayment('SOMETHING_NEW'));
    expect($gateway->verifyPayment('pay-1')->errorMessage)->toBe('Payment not completed yet');

    $http->boom('GET', '/payments/pay-1');
    $unread = $gateway->verifyPayment('pay-1');
    expect($unread->success)->toBeFalse()->and($unread->status)->toBe('pending')->and($unread->errorMessage)->toBe('Payment gateway error');
});

it('captures an authorized payment before believing it is paid', function () {
    $http = (new TabbyFakeHttp)->install();
    $gateway = payTabGateway();

    $http->queue('GET', '/payments/pay-1', 200, payTabPayment('AUTHORIZED'))
        ->queue('GET', '/payments/pay-1', 200, payTabPayment('CLOSED', ['captures' => [['id' => 'cap-1']]]))
        ->queue('POST', '/payments/pay-1/captures', 200, ['id' => 'cap-1']);

    $result = $gateway->verifyPayment('pay-1');

    expect($result->success)->toBeTrue()->and($result->status)->toBe('paid')
        ->and($result->rawResponse['_capture'])->toBe(['reference_id' => 'capture-pay-1', 'attempts' => 1, 'outcome' => 'captured']);

    $capture = $http->byMethod('POST')[0];
    expect($capture['url'])->toBe('https://api.tabby.ai/api/v2/payments/pay-1/captures')
        ->and($capture['data'])->toBe(['amount' => '50.00', 'reference_id' => 'capture-pay-1']);

    // a 2xx capture that the fresh read does not confirm is NOT a completion
    $http->queue('GET', '/payments/pay-1', 200, payTabPayment('AUTHORIZED'))
        ->queue('GET', '/payments/pay-1', 200, payTabPayment('AUTHORIZED'))
        ->queue('POST', '/payments/pay-1/captures', 200, []);
    $unconfirmed = $gateway->verifyPayment('pay-1');
    expect($unconfirmed->success)->toBeFalse()->and($unconfirmed->status)->toBe('pending')
        ->and($unconfirmed->errorMessage)->toBe('Payment capture not confirmed yet')
        ->and($unconfirmed->rawResponse['_capture']['outcome'])->toBe('unconfirmed');
});

it('retries the capture with the same idempotency key and stops at a bounded budget', function () {
    $http = (new TabbyFakeHttp)->install();
    $gateway = payTabGateway();
    config(['payment.gateways.tabby.capture_attempts' => 2]);

    // 409 "payment is locked" then a confirmed capture on the retry
    $http->queue('GET', '/payments/pay-1', 200, payTabPayment('AUTHORIZED'))
        ->queue('POST', '/payments/pay-1/captures', 409, ['error' => 'payment is locked'])
        ->queue('POST', '/payments/pay-1/captures', 200, [])
        ->queue('GET', '/payments/pay-1', 200, payTabPayment('CLOSED', ['captures' => [['id' => 'cap-1']]]));

    $retried = $gateway->verifyPayment('pay-1');
    expect($retried->status)->toBe('paid')
        ->and(collect($http->byMethod('POST'))->pluck('data.reference_id')->unique()->all())->toBe(['capture-pay-1'])
        ->and($retried->rawResponse['_capture']['attempts'])->toBe(2);

    // budget exhausted on 409s: non-terminal pending, resumable
    $http->queue('GET', '/payments/pay-1', 200, payTabPayment('AUTHORIZED'))
        ->queue('POST', '/payments/pay-1/captures', 409, [])
        ->queue('POST', '/payments/pay-1/captures', 409, [])
        ->queue('POST', '/payments/pay-1/captures', 409, [])
        ->queue('GET', '/payments/pay-1', 200, payTabPayment('AUTHORIZED'))
        ->queue('GET', '/payments/pay-1', 200, payTabPayment('AUTHORIZED'));

    $stuck = $gateway->verifyPayment('pay-1');
    expect($stuck->success)->toBeFalse()->and($stuck->status)->toBe('pending')
        ->and($stuck->errorMessage)->toBe(__('message.ERROR.PAYMENT_PROVIDER_DECLINED'))
        ->and($stuck->rawResponse['_capture'])->toBe(['reference_id' => 'capture-pay-1', 'attempts' => 3, 'outcome' => 'unresolved']);
});

it('re-arbitrates an authorized payment that already carries captures without capturing again', function () {
    $http = (new TabbyFakeHttp)->install();
    $gateway = payTabGateway();

    $http->queue('GET', '/payments/pay-1', 200, payTabPayment('AUTHORIZED', ['captures' => [['id' => 'cap-1']]]))
        ->queue('GET', '/payments/pay-1', 200, payTabPayment('CLOSED', ['captures' => [['id' => 'cap-1']]]));

    expect($gateway->verifyPayment('pay-1')->status)->toBe('paid')
        ->and($http->byMethod('POST'))->toBe([]);

    $http->queue('GET', '/payments/pay-1', 200, payTabPayment('AUTHORIZED', ['captures' => [['id' => 'cap-1']]]))
        ->queue('GET', '/payments/pay-1', 200, payTabPayment('AUTHORIZED', ['captures' => [['id' => 'cap-1']]]));

    $partial = $gateway->verifyPayment('pay-1');
    expect($partial->success)->toBeFalse()->and($partial->status)->toBe('pending')
        ->and($partial->errorMessage)->toBe('Payment capture not confirmed yet');
});

it('probes read-only and never captures from the probe', function () {
    $http = (new TabbyFakeHttp)->install();
    $gateway = payTabGateway();

    $http->queue('GET', '/payments/pay-1', 200, payTabPayment('AUTHORIZED'));
    $open = $gateway->probePaymentStatus('pay-1');
    expect($open->success)->toBeTrue()->and($open->status)->toBe('pending')->and($open->errorMessage)->toBe('Authorized awaiting capture')
        ->and($http->byMethod('POST'))->toBe([]);

    $http->queue('GET', '/payments/pay-1', 200, payTabPayment('CLOSED', ['captures' => [['id' => 'cap-1']]]));
    expect($gateway->probePaymentStatus('pay-1')->status)->toBe('paid');

    $http->queue('GET', '/payments/pay-1', 200, payTabPayment('REJECTED'));
    expect($gateway->probePaymentStatus('pay-1')->status)->toBe('failed');

    $http->boom('GET', '/payments/pay-1');
    $down = $gateway->probePaymentStatus('pay-1');
    expect($down->success)->toBeFalse()->and($down->status)->toBe('pending')->and($down->errorMessage)->toBe('Payment gateway error')
        ->and($gateway->probePaymentStatus('bad id!')->errorMessage)->toBe('Invalid gateway transaction id')
        ->and($http->byMethod('POST'))->toBe([]);
});

it('refunds with an order-derived idempotency key and only trusts a confirmed refund id', function () {
    $order = payTabOrder();
    Transaction::create(['order_id' => $order->id, 'payment_method' => 'tabby', 'status' => 'paid', 'amount' => 50, 'currency' => 'AED', 'gateway_transaction_id' => 'pay-9']);

    $http = (new TabbyFakeHttp)->install();
    $gateway = payTabGateway();

    $http->queue('POST', '/payments/pay-9/refunds', 200, ['id' => 'rf-1', 'amount' => '20.00']);
    $ok = $gateway->refund($order, 20.0, '  <b>damaged</b> item  ');

    expect($ok->success)->toBeTrue()->and($ok->gatewayTransactionId)->toBe('rf-1')->and($ok->amount)->toBe(20.0)
        ->and($ok->currency)->toBe('AED')->and($ok->status)->toBe('succeeded')
        ->and($ok->rawResponse)->toBe(['id' => 'rf-1', 'amount' => '20.00', 'reference_id' => 'refund-'.$order->id.'-20.00']);

    $call = $http->byMethod('POST')[0];
    expect($call['url'])->toBe('https://api.tabby.ai/api/v2/payments/pay-9/refunds')
        ->and($call['data'])->toBe(['amount' => '20.00', 'reference_id' => 'refund-'.$order->id.'-20.00', 'reason' => 'damaged item']);

    $http->queue('POST', '/payments/pay-9/refunds', 200, ['amount' => '20.00']);
    expect($gateway->refund($order, 20.0)->errorMessage)->toBe('Refund not confirmed by gateway');

    $http->queue('POST', '/payments/pay-9/refunds', 422, ['message' => 'amount exceeds captured']);
    expect($gateway->refund($order, 20.0)->errorMessage)->toBe('amount exceeds captured');
});

it('refuses refunds for bad amounts, missing or invalid provider references and unsupported currency', function () {
    $http = (new TabbyFakeHttp)->install();
    $gateway = payTabGateway();

    $order = payTabOrder();
    expect($gateway->refund($order, 0.0)->errorMessage)->toBe('Invalid payment amount')
        ->and($gateway->refund($order, 5.0)->errorMessage)->toBe('No paid transaction found for this order')
        ->and($gateway->refund(payTabOrder(['currency_code' => 'USD']), 5.0)->errorMessage)
        ->toBe(__('message.ERROR.PAYMENT_CURRENCY_UNSUPPORTED', ['currency' => 'USD']));

    Transaction::create(['order_id' => $order->id, 'payment_method' => 'tabby', 'status' => 'paid', 'amount' => 50, 'currency' => 'AED', 'gateway_transaction_id' => 'bad id!']);
    expect($gateway->refund($order, 5.0)->errorMessage)->toBe('Invalid gateway transaction id')
        ->and($http->byMethod('POST'))->toBe([]);
});

it('reports identity, configuration and currency support from config', function () {
    $gateway = payTabGateway();

    expect($gateway->name())->toBe('tabby')->and($gateway->code())->toBe('tabby')
        ->and($gateway->isConfigured())->toBeTrue()
        ->and($gateway->supportsCurrency('aed'))->toBeTrue()->and($gateway->supportsCurrency('SAR'))->toBeTrue()
        ->and($gateway->supportsCurrency('USD'))->toBeFalse();

    config(['payment.gateways.tabby.secret_key' => null]);
    expect($gateway->isConfigured())->toBeFalse();
});
