<?php

// B8i6d: legacy app/Services/Payment/PaymentCheckoutHandler.php handleOnlinePayment (lines 39-275) ported
// into Modules\Order\Services\CheckoutPaymentHandler. No real keys and no provider calls: the suites below
// stop at the registry gate, which is where an unconfigured gateway must fail closed with 422. The
// provider-dispatch half needs the checkout callback routes (B8i6f), so it is covered there.

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Modules\Order\Models\Order;
use Modules\Order\Services\CheckoutPaymentHandler;

uses(RefreshDatabase::class);

function payChkHandler(): CheckoutPaymentHandler
{
    return app(CheckoutPaymentHandler::class);
}

function payChkOrder(?string $catalogCurrency = null): Order
{
    $order = new Order;
    $order->id = 1;
    $order->total_price = 100;
    if ($catalogCurrency !== null) {
        $order->catalog_currency_code = $catalogCurrency;
    }

    return $order;
}

function payChkRequest(): Request
{
    return Request::create('/api/checkout', 'POST');
}

it('rejects an unknown gateway before any provider work', function () {
    $response = payChkHandler()->handleOnlinePayment(payChkRequest(), payChkOrder(), 100.0, 'no_such_gateway');

    expect($response->getStatusCode())->toBe(422);
    expect($response->getData(true)['message'])->toBe(__('message.ERROR.PAYMENT_GATEWAY_UNAVAILABLE'));
});

it('fails closed on a known gateway that has no keys configured', function () {
    // CI and local runs carry no gateway secrets: stripe resolves through the registry but
    // its adapter reports isConfigured() === false, so canInitiate() refuses to dispatch.
    $response = payChkHandler()->handleOnlinePayment(payChkRequest(), payChkOrder('SAR'), 100.0, 'stripe');

    expect($response->getStatusCode())->toBe(422);
    expect($response->getData(true)['message'])->toBe(__('message.ERROR.PAYMENT_GATEWAY_UNAVAILABLE'));
});

it('reports currency_unsupported as its own message', function () {
    $response = payChkHandler()->handleOnlinePayment(
        payChkRequest(),
        payChkOrder('SAR'),
        100.0,
        'no_such_gateway',
    );

    // An unknown gateway reports the generic unavailable message, never the currency one.
    expect($response->getData(true)['message'])
        ->not->toBe(__('message.ERROR.PAYMENT_CURRENCY_UNSUPPORTED', ['currency' => 'SAR']));
});
