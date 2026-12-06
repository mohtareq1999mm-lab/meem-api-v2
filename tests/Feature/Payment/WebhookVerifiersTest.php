<?php

// B8i6e1: legacy webhook authenticity layer — app/Services/Payment/{Stripe,PayPal,Tap,Tabby,Tamara}WebhookVerifier.php
// and WebhookEventInbox.php, plus the payment_webhook_events table. No real keys, no network: every signature is
// generated locally with a test secret.

use App\Services\Payment\PayPalWebhookVerifier;
use App\Services\Payment\StripeWebhookVerifier;
use App\Services\Payment\TabbyWebhookVerifier;
use App\Services\Payment\TamaraWebhookVerifier;
use App\Services\Payment\TapWebhookVerifier;
use App\Services\Payment\WebhookEventInbox;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Stripe\Exception\SignatureVerificationException;

uses(RefreshDatabase::class);

class payWhFakePayPalClient
{
    public array $answers = [];

    public array $calls = [];

    public function __call(string $method, array $args): mixed
    {
        $this->calls[] = [$method, $args];

        return $this->answers[$method] ?? null;
    }
}

function payWhStripeHeader(string $payload, string $secret, ?int $timestamp = null): string
{
    $timestamp ??= time();

    return 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$payload, $secret);
}

function payWhTapHash(array $payload, string $secret): string
{
    $decimals = ['KWD' => 3, 'AED' => 2][$payload['currency']] ?? 2;
    $amount = number_format(round((float) $payload['amount'], $decimals), $decimals, '.', '');

    $toBeHashed = 'x_id'.$payload['id']
        .'x_amount'.$amount
        .'x_currency'.$payload['currency']
        .'x_gateway_reference'.($payload['reference']['gateway'] ?? '')
        .'x_payment_reference'.($payload['reference']['payment'] ?? '')
        .'x_status'.$payload['status']
        .'x_created'.($payload['transaction']['created'] ?? '');

    return hash_hmac('sha256', $toBeHashed, $secret);
}

it('verifies a Stripe signature through the SDK seam', function () {
    $payload = json_encode(['id' => 'evt_1', 'type' => 'checkout.session.completed']);
    $secret = 'whsec_test_1';

    $event = (new StripeWebhookVerifier)->construct($payload, payWhStripeHeader($payload, $secret), $secret);

    expect($event->id)->toBe('evt_1')->and($event->type)->toBe('checkout.session.completed');

    expect(fn () => (new StripeWebhookVerifier)->construct($payload, payWhStripeHeader($payload, 'whsec_other'), $secret))
        ->toThrow(SignatureVerificationException::class);
});

it('verifies a PayPal webhook through the SDK verify call and fails closed without a webhook id', function () {
    $client = new payWhFakePayPalClient;
    $verifier = new PayPalWebhookVerifier(fn () => $client);
    $transmission = [
        'auth_algo' => 'SHA256withRSA',
        'cert_url' => 'https://pp.test/cert',
        'transmission_id' => 'tx-1',
        'transmission_sig' => 'sig',
        'transmission_time' => '2026-12-01T00:00:00Z',
    ];

    config(['payment.gateways.paypal.webhook_id' => '']);
    expect(fn () => $verifier->verify($transmission, ['id' => 'WH-1']))->toThrow(RuntimeException::class);

    config(['payment.gateways.paypal.webhook_id' => 'WH-1']);
    $client->answers['verifyWebHook'] = ['verification_status' => 'SUCCESS'];
    expect($verifier->verify($transmission, ['id' => 'WH-1']))->toBeTrue()
        ->and($client->calls[0][1][0]['webhook_id'])->toBe('WH-1')
        ->and($client->calls[0][1][0]['webhook_event'])->toBe(['id' => 'WH-1']);

    $client->answers['verifyWebHook'] = ['verification_status' => 'FAILURE'];
    expect($verifier->verify($transmission, ['id' => 'WH-1']))->toBeFalse();

    $client->answers['verifyWebHook'] = 'not-an-array';
    expect($verifier->verify($transmission, ['id' => 'WH-1']))->toBeFalse();
});

it('verifies the Tap hashstring over the documented fields at the currency exponent', function () {
    $secret = 'sk_test_tap';
    $payload = [
        'id' => 'chg_1',
        'amount' => 10.5,
        'currency' => 'KWD',
        'status' => 'CAPTURED',
        'reference' => ['gateway' => 'gw-1', 'payment' => 'pay-1'],
        'transaction' => ['created' => '1700000000'],
    ];
    $verifier = new TapWebhookVerifier;

    expect($verifier->verify($payload, payWhTapHash($payload, $secret), $secret))->toBeTrue()
        // the amount is hashed at 3dp for KWD: 10.500
        ->and(payWhTapHash($payload, $secret))->toBe(hash_hmac('sha256', 'x_idchg_1x_amount10.500x_currencyKWDx_gateway_referencegw-1x_payment_referencepay-1x_statusCAPTUREDx_created1700000000', $secret))
        ->and($verifier->verify($payload, 'deadbeef', $secret))->toBeFalse()
        ->and($verifier->verify($payload, '', $secret))->toBeFalse()
        ->and($verifier->verify($payload, payWhTapHash($payload, $secret), ''))->toBeFalse()
        ->and($verifier->verify(['id' => '', 'amount' => 1, 'currency' => 'KWD', 'status' => 'x'], payWhTapHash($payload, $secret), $secret))->toBeFalse()
        ->and($verifier->verify(['id' => 'a', 'amount' => 'nope', 'currency' => 'KWD', 'status' => 'x'], 'h', $secret))->toBeFalse();

    // a payload missing the optional reference block hashes empty values, not nulls
    $bare = ['id' => 'chg_2', 'amount' => 5, 'currency' => 'AED', 'status' => 'DECLINED'];
    expect($verifier->verify($bare, payWhTapHash($bare, $secret), $secret))->toBeTrue();
});

it('verifies the Tabby shared header value exactly', function () {
    $verifier = new TabbyWebhookVerifier;

    expect($verifier->verify('secret-1', 'secret-1'))->toBeTrue()
        ->and($verifier->verify('secret-1', 'secret-2'))->toBeFalse()
        ->and($verifier->verify('', 'secret-1'))->toBeFalse()
        ->and($verifier->verify('secret-1', ''))->toBeFalse()
        ->and($verifier->verify(' secret-1', 'secret-1'))->toBeFalse();
});

it('verifies the Tamara notification token JWT across both delivery channels', function () {
    // HS256 requires a key of at least 32 bytes
    $secret = 'notification-token-1-with-enough-entropy';
    config(['payment.gateways.tamara.notification_token' => $secret]);
    $verifier = new TamaraWebhookVerifier;

    $token = JWT::encode(['exp' => time() + 300, 'iat' => time(), 'iss' => 'Tamara'], $secret, 'HS256');
    expect($verifier->verify($token, null))->toBeTrue()
        ->and($verifier->verify(null, $token))->toBeTrue()
        ->and($verifier->verify($token, $token))->toBeTrue();

    // both channels present but contradictory
    $other = JWT::encode(['exp' => time() + 300, 'iss' => 'Tamara'], $secret, 'HS256');
    expect($verifier->verify($token, $other))->toBeFalse();

    // expired, wrong secret, malformed, missing
    $expired = JWT::encode(['exp' => time() - 10, 'iss' => 'Tamara'], $secret, 'HS256');
    expect($verifier->verify($expired, null))->toBeFalse()
        ->and($verifier->verify(JWT::encode(['exp' => time() + 300], 'wrong-secret-that-is-long-enough-32b', 'HS256'), null))->toBeFalse()
        ->and($verifier->verify('not-a-jwt', null))->toBeFalse()
        ->and($verifier->verify(null, null))->toBeFalse();

    config(['payment.gateways.tamara.notification_token' => '']);
    expect($verifier->verify($token, null))->toBeFalse();
});

it('stores each accepted delivery once and tracks its processing state', function () {
    $inbox = new WebhookEventInbox;

    $stored = $inbox->store('stripe', 'evt_1', 'default', 'checkout.session.completed', 'cs_1', 'att-1', ['status' => 'paid']);

    expect($stored)->not->toBeNull()->and($stored->_virtual)->toBeFalse();

    $row = DB::table('payment_webhook_events')->first();
    expect($row->provider)->toBe('stripe')
        ->and($row->event_key)->toBe('evt_1')
        ->and($row->status)->toBe('received')
        ->and($row->attempts)->toBe(0)
        ->and(json_decode((string) $row->payload, true))->toBe(['status' => 'paid']);

    // identical replay is a no-op, a different key is a new row
    expect($inbox->store('stripe', 'evt_1'))->toBeNull()
        ->and($inbox->store('stripe', 'evt_2'))->not->toBeNull()
        ->and(DB::table('payment_webhook_events')->count())->toBe(2);

    $inbox->markProcessed($row->id);
    expect(DB::table('payment_webhook_events')->where('id', $row->id)->value('status'))->toBe('processed')
        ->and(DB::table('payment_webhook_events')->where('id', $row->id)->value('processed_at'))->not->toBeNull();
});

it('parks an event as dead once the processing retry ceiling is reached', function () {
    $inbox = new WebhookEventInbox;
    $stored = $inbox->store('tap', 'chg_1', null, 'CAPTURED', 'chg_1');

    for ($i = 1; $i <= WebhookEventInbox::MAX_ATTEMPTS; $i++) {
        $inbox->markFailed($stored->id, new RuntimeException('boom '.$i));
        $row = DB::table('payment_webhook_events')->where('id', $stored->id)->first();
        expect((int) $row->attempts)->toBe($i);
        expect($row->status)->toBe($i >= WebhookEventInbox::MAX_ATTEMPTS ? 'dead' : 'failed');
    }

    expect($row->last_error)->toBe('boom '.WebhookEventInbox::MAX_ATTEMPTS);

    // unknown / non-numeric ids are ignored, never fatal
    $inbox->markProcessed(null);
    $inbox->markFailed('not-a-number', 'x');
});

it('builds the documented scoped event fingerprint', function () {
    $same = WebhookEventInbox::fingerprint('tabby', '', 'pay-1', 'closed', 'CLOSED');
    expect($same)->toBe(WebhookEventInbox::fingerprint('tabby', '', 'pay-1', 'closed', 'CLOSED'))
        ->and($same)->toBe(WebhookEventInbox::fingerprint('tabby', 'default', 'pay-1', 'closed', 'CLOSED'))
        ->and($same)->not->toBe(WebhookEventInbox::fingerprint('tabby', '', 'pay-1', 'authorized', 'AUTHORIZED'))
        ->and($same)->not->toBe(WebhookEventInbox::fingerprint('tamara', '', 'pay-1', 'closed', 'CLOSED'))
        ->and($same)->toStartWith('fp:');
});
