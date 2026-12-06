<?php

// B8i6f: legacy OrderController::checkoutCallback (352-700) and checkoutErrorCallback (702-955) ported into
// Modules\Order\Http\Controllers\CheckoutCallbackController, plus the two public callback routes. No real keys
// and no provider calls: the input-validation doors and the PM-7 lifecycle-attempt probe (which never calls the
// provider) are what these tests exercise; gateway verification itself is covered by the adapter suites.

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Order\Models\Order;
use Modules\Order\Models\Transaction;

uses(RefreshDatabase::class);

function payCbTransaction(array $overrides = []): Transaction
{
    $order = Order::create(array_merge([
        'user_id' => null,
        'name' => 'Callback Order',
        'user_phone' => '+2011601999',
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
    ], $overrides['order'] ?? []));

    return Transaction::query()->create(array_merge([
        'order_id' => $order->id,
        'user_id' => null,
        'payment_method' => 'myfatoorah',
        'status' => 'pending',
        'amount' => 100,
        'currency' => 'SAR',
        'gateway_transaction_id' => 'paycb-invoice-1',
        'dispatch_reference' => 'paycb-attempt-1',
    ], $overrides['transaction'] ?? []));
}

it('registers both callback routes with their legacy names', function () {
    expect(route('api.checkout.callback'))->toContain('/v1/checkout/callback')
        ->and(route('api.checkout.errorCallback'))->toContain('/v1/checkout/error-callback');
});

it('rejects a callback with no payment reference', function () {
    $this->getJson('/api/v1/checkout/callback')
        ->assertStatus(400)
        ->assertJsonPath('message', __('message.'.MISSING_PAYMENT_ID));
});

it('rejects a payment reference that is not a safe token', function () {
    $this->getJson('/api/v1/checkout/callback?paymentId='.urlencode('bad id <script>'))
        ->assertStatus(400)
        ->assertJsonPath('message', __('message.'.MISSING_PAYMENT_ID));
});

it('rejects an unknown callback type', function () {
    $this->getJson('/api/v1/checkout/callback?paymentId=paycb-invoice-1&type=desktop')
        ->assertStatus(400)
        ->assertJsonPath('message', __('message.'.INVALID_PAYMENT_METHOD));
});

it('answers a lifecycle attempt with the read-only probe, never a capture', function () {
    payCbTransaction();

    $response = $this->getJson('/api/v1/checkout/callback?paymentId=paycb-invoice-1&type=mobile')
        ->assertStatus(200)
        ->assertJsonPath('data.redirect', 'ux_only');

    // The probe never completes the payment: the transaction and its order stay pending.
    expect(Transaction::query()->first()->status)->toBe('pending')
        ->and(Order::query()->first()->status)->toBe('pending')
        ->and($response->getData(true)['data']['status'])->toBeIn(['pending', 'paid', 'failed', 'unknown']);
});

it('answers an error callback for a lifecycle attempt the same read-only way', function () {
    payCbTransaction();

    $this->getJson('/api/v1/checkout/error-callback?paymentId=paycb-invoice-1&type=mobile')
        ->assertStatus(200)
        ->assertJsonPath('data.redirect', 'ux_only');

    expect(Transaction::query()->first()->status)->toBe('pending');
});

it('rejects a legacy row with no payment reference on the error callback too', function () {
    $this->getJson('/api/v1/checkout/error-callback')
        ->assertStatus(400)
        ->assertJsonPath('message', __('message.'.MISSING_PAYMENT_ID));
});
