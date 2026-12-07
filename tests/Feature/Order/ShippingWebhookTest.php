<?php

// B9c15: the carrier webhook boundary (legacy routes/api.php 163-168, CarrierWebhookVerifier, the trusted-proxy
// limiter, the durable inbox) and the polling surface that feeds the same inbox.

use App\Contracts\Shipping\ShippingProviderPoller;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Modules\Order\DTOs\Shipping\CarrierWebhookEvent;
use Modules\Order\Enums\ShipmentStatus;
use Modules\Order\Enums\Shipping\ShippingWebhookMatchStatus;
use Modules\Order\Enums\Shipping\ShippingWebhookStatus;
use Modules\Order\Models\Order;
use Modules\Order\Models\Shipment;
use Modules\Order\Models\ShippingPollCursor;
use Modules\Order\Models\ShippingWebhookEvent;
use Modules\Order\Services\Shipment\ShippingProviderPollingService;
use Modules\Order\Services\Shipment\ShippingWebhookInbox;

uses(RefreshDatabase::class);

/**
 * Deploy-shaped config for the local `null` provider plus the trusted-proxy boundary the limiter requires.
 * No secret here reaches a real provider; the `null` placeholder has no capabilities and no network.
 */
function shwhConfigured(): void
{
    config([
        'shipping.default_provider' => 'null',
        'shipping.providers.null.modes.sandbox.enabled' => true,
        'shipping.providers.null.modes.sandbox.credentials' => ['api_key' => 'test-key'],
        'shipping.providers.null.modes.sandbox.webhook' => ['secret' => 'webhook-secret', 'version' => 'v1'],
        'shipping.webhook_rate_limit.trusted_proxies' => ['127.0.0.1'],
        'shipping.webhook_rate_limit.max_attempts' => 60,
        'shipping.webhook_rate_limit.decay_seconds' => 60,
        'shipping.webhook_fingerprints.keys' => ['v1' => 'fingerprint-secret'],
    ]);
}

function shwhSignature(string $payload, string $secret = 'webhook-secret'): string
{
    return 'v1='.hash_hmac('sha256', $payload, $secret);
}

/** @param array<string,mixed> $body */
function shwhPost(array $body, ?string $signature = null)
{
    $payload = json_encode($body);
    $signature ??= shwhSignature($payload);

    return test()->call(
        'POST',
        '/api/v1/shipping/webhooks/null',
        [],
        [],
        [],
        ['REMOTE_ADDR' => '127.0.0.1', 'CONTENT_TYPE' => 'application/json', 'HTTP_X_SHIPPING_SIGNATURE' => $signature],
        $payload,
    );
}

function shwhShipment(array $attributes = []): Shipment
{
    static $seq = 0;
    $seq++;

    $order = Order::create([
        'name' => 'Webhook Owner '.$seq,
        'user_phone' => '+2011700000'.$seq,
        'user_email' => 'shwh'.$seq.'@example.test',
        'price' => 100,
        'total_price' => 100,
        'shipping_price' => 0,
        'status' => 'pending',
    ]);

    return Shipment::create(array_merge([
        'order_id' => $order->id,
        'status' => ShipmentStatus::LABEL_CREATED->value,
        'provider_code' => 'null',
        'provider_mode' => 'sandbox',
    ], $attributes));
}

it('accepts a signed delivery once and reports the replay as a duplicate', function () {
    shwhConfigured();

    $body = ['id' => 'evt-1', 'type' => 'shipment.updated', 'status' => 'IN_TRANSIT'];

    $first = shwhPost($body);
    $first->assertStatus(202);
    expect($first->json('data.event_id'))->toBe('evt-1');

    $row = ShippingWebhookEvent::sole();
    expect($row->event_key)->toBe('evt-1')
        ->and($row->status)->toBe(ShippingWebhookStatus::RECEIVED->value)
        ->and($row->mode)->toBe('sandbox')
        ->and($row->account_code)->toBe('null-local')
        ->and($row->redacted_payload)->toHaveKey('status');

    // The same provider event id is a successful no-op, never a second row.
    shwhPost($body)->assertStatus(200)->assertJsonPath('data.status', 'duplicate');
    expect(ShippingWebhookEvent::count())->toBe(1);
});

it('rejects a missing, malformed or wrong-secret signature without writing a row', function () {
    shwhConfigured();

    $body = ['id' => 'evt-2', 'type' => 'shipment.updated', 'status' => 'IN_TRANSIT'];
    $payload = json_encode($body);

    shwhPost($body, '')->assertStatus(401);
    shwhPost($body, 'v1=deadbeef')->assertStatus(401);
    shwhPost($body, shwhSignature($payload, 'wrong-secret'))->assertStatus(401);
    shwhPost($body, 'v2='.hash_hmac('sha256', $payload, 'webhook-secret'))->assertStatus(401);

    expect(ShippingWebhookEvent::count())->toBe(0);
});

it('rejects a signed body that is not a JSON object and an unconfigured provider', function () {
    shwhConfigured();

    $raw = 'not-json';
    test()->call(
        'POST',
        '/api/v1/shipping/webhooks/null',
        [], [], [],
        ['REMOTE_ADDR' => '127.0.0.1', 'CONTENT_TYPE' => 'application/json', 'HTTP_X_SHIPPING_SIGNATURE' => shwhSignature($raw)],
        $raw,
    )->assertStatus(422);

    $body = ['id' => 'evt-3'];
    $payload = json_encode($body);
    test()->call(
        'POST',
        '/api/v1/shipping/webhooks/acme',
        [], [], [],
        ['REMOTE_ADDR' => '127.0.0.1', 'CONTENT_TYPE' => 'application/json', 'HTTP_X_SHIPPING_SIGNATURE' => shwhSignature($payload)],
        $payload,
    )->assertStatus(503);

    expect(ShippingWebhookEvent::count())->toBe(0);
});

it('fails closed when the trusted proxy boundary is not configured', function () {
    shwhConfigured();
    config(['shipping.webhook_rate_limit.trusted_proxies' => []]);

    $body = ['id' => 'evt-4'];
    $payload = json_encode($body);

    test()->call(
        'POST',
        '/api/v1/shipping/webhooks/null',
        [], [], [],
        ['REMOTE_ADDR' => '127.0.0.1', 'CONTENT_TYPE' => 'application/json', 'HTTP_X_SHIPPING_SIGNATURE' => shwhSignature($payload)],
        $payload,
    )->assertStatus(503)->assertHeader('Retry-After');

    expect(ShippingWebhookEvent::count())->toBe(0);
});

it('rate limits a provider and source ip once the window is exhausted', function () {
    shwhConfigured();
    config(['shipping.webhook_rate_limit.max_attempts' => 1]);

    $body = ['id' => 'evt-5'];
    shwhPost($body)->assertStatus(202);

    $limited = shwhPost(['id' => 'evt-6']);
    $limited->assertStatus(429);
    expect($limited->headers->get('Retry-After'))->not->toBeNull();

    expect(ShippingWebhookEvent::count())->toBe(1);
});

it('matches an inbox row to its shipment by awb and leaves an unknown awb unmatched', function () {
    shwhConfigured();

    $shipment = shwhShipment(['tracking_number' => 'AWB-123']);

    shwhPost(['id' => 'evt-7', 'type' => 'shipment.updated', 'status' => 'IN_TRANSIT', 'awb' => 'AWB-123'])
        ->assertStatus(202);

    $matched = ShippingWebhookEvent::where('event_key', 'evt-7')->sole();
    expect($matched->shipment_id)->toBe($shipment->id)
        ->and($matched->match_status)->toBe(ShippingWebhookMatchStatus::MATCHED);

    shwhPost(['id' => 'evt-8', 'type' => 'shipment.updated', 'status' => 'IN_TRANSIT', 'awb' => 'AWB-UNKNOWN'])
        ->assertStatus(202);

    $unmatched = ShippingWebhookEvent::where('event_key', 'evt-8')->sole();
    expect($unmatched->shipment_id)->toBeNull()
        ->and($unmatched->match_status)->toBe(ShippingWebhookMatchStatus::UNMATCHED);
});

it('polls a bound poller into the inbox and advances the durable cursor', function () {
    shwhConfigured();
    Cache::flush();

    $shipment = shwhShipment(['tracking_number' => 'AWB-POLL']);

    $event = new CarrierWebhookEvent(
        'null',
        'sandbox',
        ['event' => 'poll-evt-1'],
        null,
        'redacted:poll-1',
        'poll-evt-1',
        'shipment.updated',
        'v1',
        'null-local',
        'AWB-POLL',
        now()->toImmutable(),
        ['status' => 'IN_TRANSIT', 'awb' => 'AWB-POLL'],
        null,
        'IN_TRANSIT',
        'AWB-POLL',
    );

    $poller = new class($event) implements ShippingProviderPoller
    {
        public function __construct(private readonly CarrierWebhookEvent $event) {}

        public int $calls = 0;

        public function poll(string $providerCode, string $mode, string $accountCode, ?string $cursor): object
        {
            $this->calls++;

            return (object) [
                'events' => $cursor === null ? [$this->event] : [],
                'nextCursor' => 'cursor-1',
                'hasMore' => false,
            ];
        }
    };

    $result = (new ShippingProviderPollingService(
        app(ShippingWebhookInbox::class),
        $poller,
    ))->poll('null', 'sandbox', 'null-local');

    expect($result->accepted)->toBe(1)
        ->and($result->duplicates)->toBe(0)
        ->and($result->errors)->toBe(0)
        ->and($result->cursor)->toBe('cursor-1');

    $row = ShippingWebhookEvent::where('event_key', 'poll-evt-1')->sole();
    expect($row->shipment_id)->toBe($shipment->id);

    $cursor = ShippingPollCursor::sole();
    expect($cursor->cursor)->toBe('cursor-1')
        ->and($cursor->last_error)->toBeNull();
});

it('fails the unbound poller closed and records the error on the cursor', function () {
    shwhConfigured();
    Cache::flush();

    $result = app(ShippingProviderPollingService::class)->poll('null', 'sandbox', 'null-local');

    expect($result->accepted)->toBe(0)
        ->and($result->errors)->toBe(1);

    expect(ShippingPollCursor::sole()->last_error)->toContain('No production ShippingProviderPoller is bound');
    expect(ShippingWebhookEvent::count())->toBe(0);
});
