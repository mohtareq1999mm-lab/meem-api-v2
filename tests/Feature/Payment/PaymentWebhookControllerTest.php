<?php

// B8i6e3: legacy app/Http/Controllers/Api/General/PaymentWebhookController.php (all 2310 lines) and the five
// public webhook routes. No real keys and no provider calls: signatures are generated locally, unknown
// transactions short-circuit before any adapter work, and the completion paths are covered by the adapter and
// completion suites.

use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

function payWcStripeHeader(string $payload, string $secret): string
{
    $timestamp = time();

    return 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$payload, $secret);
}

function payWcTapHash(array $payload, string $secret): string
{
    // the hashstring amount is rounded at the CURRENCY exponent (3dp for KWD)
    $decimals = ['KWD' => 3, 'BHD' => 3, 'OMR' => 3][$payload['currency']] ?? 2;

    $toBeHashed = 'x_id'.$payload['id']
        .'x_amount'.number_format((float) $payload['amount'], $decimals, '.', '')
        .'x_currency'.$payload['currency']
        .'x_gateway_reference'.($payload['reference']['gateway'] ?? '')
        .'x_payment_reference'.($payload['reference']['payment'] ?? '')
        .'x_status'.$payload['status']
        .'x_created'.($payload['transaction']['created'] ?? '');

    return hash_hmac('sha256', $toBeHashed, $secret);
}

beforeEach(function () {
    config([
        'payment.gateways.stripe.webhook_secret' => 'whsec_test_1',
        'payment.gateways.paypal.webhook_id' => 'WH-1',
        'payment.gateways.tap.secret_key' => 'sk_test_tap',
        'payment.gateways.tabby.webhook_secret' => 'tabby-secret',
        'payment.gateways.tabby.webhook_header' => 'x-tabby-signature',
        'payment.gateways.tamara.notification_token' => 'notification-token-with-enough-entropy',
        'payment.gateways.tamara.api_token' => 'api-token-1',
    ]);
});

it('registers the five public webhook routes under their legacy names', function () {
    foreach (['stripe', 'paypal', 'tap', 'tabby', 'tamara'] as $gateway) {
        $route = Route::getRoutes()->getByName('api.checkout.webhooks.'.$gateway);

        expect($route)->not->toBeNull()
            ->and($route->methods())->toContain('POST')
            ->and($route->uri())->toContain('checkout/webhooks/'.$gateway)
            ->and($route->middleware())->toContain('throttle:payment-webhook');
    }

    expect(RateLimiter::limiter('payment-webhook'))->not->toBeNull()
        ->and(RateLimiter::limiter('payment-callback'))->not->toBeNull();
});

it('rejects an unsigned Stripe delivery and ignores an unsupported signed event', function () {
    $this->postJson(route('api.checkout.webhooks.stripe'), ['id' => 'evt_1'])
        ->assertStatus(400)
        ->assertJsonPath('success', false);

    $payload = json_encode(['id' => 'evt_2', 'type' => 'charge.succeeded', 'data' => ['object' => ['id' => 'ch_1']]]);

    $this->call('POST', route('api.checkout.webhooks.stripe'), [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_STRIPE_SIGNATURE' => payWcStripeHeader($payload, 'whsec_test_1'),
    ], $payload)
        ->assertStatus(200)
        ->assertJsonPath('data.status', 'ignored');
});

it('rejects a Stripe delivery signed with the wrong secret', function () {
    $payload = json_encode(['id' => 'evt_3', 'type' => 'checkout.session.completed']);

    $this->call('POST', route('api.checkout.webhooks.stripe'), [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_STRIPE_SIGNATURE' => payWcStripeHeader($payload, 'whsec_other'),
    ], $payload)
        ->assertStatus(400)
        ->assertJsonPath('success', false);
});

it('fails closed when the PayPal webhook is unconfigured or unsigned', function () {
    config(['payment.gateways.paypal.webhook_id' => '']);
    $this->postJson(route('api.checkout.webhooks.paypal'), ['id' => 'WH-EVT-1'])
        ->assertStatus(503);

    config(['payment.gateways.paypal.webhook_id' => 'WH-1']);
    $this->postJson(route('api.checkout.webhooks.paypal'), ['id' => 'WH-EVT-1'])
        ->assertStatus(400);
});

it('verifies the Tap hashstring and rejects unsigned or mismatched charges', function () {
    config(['payment.gateways.tap.secret_key' => '']);
    $this->postJson(route('api.checkout.webhooks.tap'), ['id' => 'chg_1'])
        ->assertStatus(503);

    config(['payment.gateways.tap.secret_key' => 'sk_test_tap']);

    $charge = [
        'id' => 'chg_1',
        'amount' => 10.5,
        'currency' => 'KWD',
        'status' => 'CAPTURED',
        'reference' => ['gateway' => 'gw-1', 'payment' => 'pay-1'],
        'transaction' => ['created' => '1700000000'],
    ];

    $this->postJson(route('api.checkout.webhooks.tap'), $charge)->assertStatus(400);

    $this->call('POST', route('api.checkout.webhooks.tap'), [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_HASHSTRING' => 'deadbeef',
    ], json_encode($charge))->assertStatus(401);

    // verified but unknown charge: the shared completion path acks 200 for an uncorrelatable reference
    $this->call('POST', route('api.checkout.webhooks.tap'), [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_HASHSTRING' => payWcTapHash($charge, 'sk_test_tap'),
    ], json_encode($charge))->assertStatus(200);
});

it('verifies the Tabby auth header and asks for a retry on an unknown payment', function () {
    config(['payment.gateways.tabby.webhook_secret' => '']);
    $this->postJson(route('api.checkout.webhooks.tabby'), ['id' => 'pay-1', 'status' => 'closed'])
        ->assertStatus(503);

    config(['payment.gateways.tabby.webhook_secret' => 'tabby-secret']);

    $this->call('POST', route('api.checkout.webhooks.tabby'), [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_TABBY_SIGNATURE' => 'wrong',
    ], json_encode(['id' => 'pay-1', 'status' => 'closed']))->assertStatus(401);

    // unknown payment id: deliberate 404 so Tabby retries (docs-sanctioned)
    $this->call('POST', route('api.checkout.webhooks.tabby'), [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_TABBY_SIGNATURE' => 'tabby-secret',
    ], json_encode(['id' => 'pay-unknown', 'status' => 'closed']))->assertStatus(404);
});

it('verifies the Tamara notification-token JWT and asks for a retry on an unknown order', function () {
    config(['payment.gateways.tamara.notification_token' => '']);
    $this->postJson(route('api.checkout.webhooks.tamara'), ['order_id' => 'ord-1'])
        ->assertStatus(503);

    config(['payment.gateways.tamara.notification_token' => 'notification-token-with-enough-entropy']);

    $this->postJson(route('api.checkout.webhooks.tamara'), ['order_id' => 'ord-1'])->assertStatus(401);

    $token = JWT::encode(['exp' => time() + 300, 'iat' => time(), 'iss' => 'Tamara'], 'notification-token-with-enough-entropy', 'HS256');

    $this->postJson(route('api.checkout.webhooks.tamara').'?tamaraToken='.$token, [
        'order_id' => 'ord-unknown',
        'event_type' => 'order_approved',
    ])->assertStatus(404);
});

it('throttles provider deliveries at the documented per-IP budget', function () {
    // The project-wide disable_rate_limiting switch bypasses the route middleware in tests, so the registered
    // budget itself is asserted here: 20 attempts per minute, keyed by client IP.
    $limiter = RateLimiter::limiter('payment-webhook');
    $limits = $limiter(Request::create('/api/v1/checkout/webhooks/stripe', 'POST'));
    $limits = is_array($limits) ? $limits : [$limits];

    expect($limits)->toHaveCount(1)
        ->and($limits[0]->maxAttempts)->toBe(20)
        ->and($limits[0]->key)->toBe('127.0.0.1');
});
