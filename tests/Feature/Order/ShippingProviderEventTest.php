<?php

// B9d1: the provider-event processor (legacy app/Services/Shipment/ShippingProviderEventProcessor.php,
// 452 lines) and its evidence/exception seams. The processor has no production caller in legacy either: it
// is the seam a worker drives, and these tests are the only driver, exactly as legacy.

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Order\Enums\ShipmentStatus;
use Modules\Order\Enums\Shipping\ProviderEventExceptionType;
use Modules\Order\Enums\Shipping\ShipmentExceptionStatus;
use Modules\Order\Models\Order;
use Modules\Order\Models\Shipment;
use Modules\Order\Models\ShipmentException;
use Modules\Order\Models\ShippingProviderEvent;
use Modules\Order\Models\ShippingWebhookEvent;
use Modules\Order\Services\Shipment\ShippingProviderEventProcessor;

uses(RefreshDatabase::class);

function spevConfigured(): void
{
    config([
        'shipping.default_provider' => 'null',
        'shipping.providers.null.modes.sandbox.enabled' => true,
        'shipping.providers.null.modes.sandbox.credentials' => ['api_key' => 'test-key'],
        'shipping.providers.null.modes.sandbox.status_map' => [
            'version' => 'v1',
            'statuses' => [
                'DELIVERED' => 'delivered',
                'IN_TRANSIT' => 'in_transit',
                'RETURNED' => 'returned',
                'LOST' => 'delivered',
            ],
        ],
    ]);
}

function spevOrder(): Order
{
    static $seq = 0;
    $seq++;

    return Order::create([
        'name' => 'Provider Event Owner '.$seq,
        'user_phone' => '+2011700000'.$seq,
        'user_email' => 'spev'.$seq.'@example.test',
        'price' => 100,
        'total_price' => 100,
        'shipping_price' => 0,
        'status' => 'pending',
    ]);
}

function spevShipment(string $status = 'picked_up', array $attributes = []): Shipment
{
    static $seq = 0;
    $seq++;

    return Shipment::create(array_merge([
        'order_id' => spevOrder()->id,
        'status' => $status,
        'provider_code' => 'null',
        'provider_mode' => 'sandbox',
        'provider_shipment_id' => 'SPEV-'.$seq,
    ], $attributes));
}

function spevWebhook(?Shipment $shipment, ?string $rawStatus, array $attributes = []): ShippingWebhookEvent
{
    static $seq = 0;
    $seq++;

    return ShippingWebhookEvent::create(array_merge([
        'provider_code' => 'null',
        'mode' => 'sandbox',
        'account_code' => 'null-local',
        'webhook_version' => 'v1',
        'event_key' => 'spev-event-'.$seq,
        'event_type' => 'shipment.status',
        'provider_shipment_ref' => $shipment?->provider_shipment_id,
        'shipment_id' => $shipment?->id,
        'match_status' => $shipment === null ? 'unmatched' : 'matched',
        'redacted_payload' => ['status' => $rawStatus],
        'raw_status' => $rawStatus,
        'status' => 'received',
        'received_at' => now(),
        'occurred_at' => now(),
    ], $attributes));
}

it('maps a provider status onto the canonical shipment and stamps the event applied', function () {
    spevConfigured();
    $shipment = spevShipment('picked_up');
    $webhook = spevWebhook($shipment, 'IN_TRANSIT');

    $event = app(ShippingProviderEventProcessor::class)->process($webhook);

    expect($event->mapped_status)->toBe('in_transit')
        ->and($event->mapping_version)->toBe('v1')
        ->and($event->applied_at)->not->toBeNull()
        ->and($event->payload_reference)->toBe('shipping_webhook_event:'.$webhook->id)
        ->and($shipment->fresh()->status)->toBe(ShipmentStatus::IN_TRANSIT->value)
        ->and(ShipmentException::count())->toBe(0);
});

it('opens an exception for a status the deployed map cannot translate and leaves the shipment alone', function () {
    spevConfigured();
    $shipment = spevShipment('picked_up');
    $webhook = spevWebhook($shipment, 'LOST');

    $event = app(ShippingProviderEventProcessor::class)->process($webhook);

    $exception = ShipmentException::query()->firstOrFail();

    expect($event->applied_at)->toBeNull()
        ->and($event->exception_classification)->toBe(ProviderEventExceptionType::LOST_OR_DAMAGED->value)
        ->and($exception->type)->toBe(ProviderEventExceptionType::LOST_OR_DAMAGED->value)
        ->and($exception->status)->toBe(ShipmentExceptionStatus::OPEN->value)
        ->and($exception->owner_team)->toBe('shipping-operations')
        ->and($exception->sla_due_at)->not->toBeNull()
        ->and($exception->notes)->toContain('raw_status=LOST')
        ->and($shipment->fresh()->status)->toBe('picked_up');
});

it('opens an unmatched exception when no shipment is attached', function () {
    spevConfigured();
    $webhook = spevWebhook(null, 'IN_TRANSIT');

    $event = app(ShippingProviderEventProcessor::class)->process($webhook);

    expect($event->exception_classification)->toBe(ProviderEventExceptionType::UNMATCHED_SHIPMENT->value)
        ->and($event->applied_at)->toBeNull()
        ->and(ShipmentException::query()->where('type', ProviderEventExceptionType::UNMATCHED_SHIPMENT->value)->exists())->toBeTrue();
});

it('records a mode mismatch instead of applying a transition', function () {
    spevConfigured();
    $shipment = spevShipment('picked_up', ['provider_mode' => 'production']);
    $webhook = spevWebhook($shipment, 'IN_TRANSIT');

    $event = app(ShippingProviderEventProcessor::class)->process($webhook);

    expect($event->exception_classification)->toBe(ProviderEventExceptionType::MODE_MISMATCH->value)
        ->and($event->applied_at)->toBeNull()
        ->and($shipment->fresh()->status)->toBe('picked_up')
        ->and(ShipmentException::query()->firstOrFail()->notes)->toContain('mode_mismatch=');
});

it('refuses to reverse a terminal shipment and opens an exception', function () {
    spevConfigured();
    $shipment = spevShipment('delivered');
    $webhook = spevWebhook($shipment, 'IN_TRANSIT');

    $event = app(ShippingProviderEventProcessor::class)->process($webhook);

    expect($event->exception_classification)->toBe(ProviderEventExceptionType::TERMINAL_STATE_REVERSAL->value)
        ->and($event->applied_at)->toBeNull()
        ->and($shipment->fresh()->status)->toBe('delivered');
});

it('records an invalid mapping for a transition the shipment lifecycle does not allow', function () {
    spevConfigured();
    $shipment = spevShipment('label_created');
    $webhook = spevWebhook($shipment, 'IN_TRANSIT');

    $event = app(ShippingProviderEventProcessor::class)->process($webhook);

    expect($event->exception_classification)->toBe(ProviderEventExceptionType::INVALID_MAPPING_CONFIG->value)
        ->and($event->applied_at)->toBeNull()
        ->and($shipment->fresh()->status)->toBe('label_created');
});

it('is idempotent on replay: one provider event, no second transition', function () {
    spevConfigured();
    $shipment = spevShipment('picked_up');
    $webhook = spevWebhook($shipment, 'IN_TRANSIT');
    $processor = app(ShippingProviderEventProcessor::class);

    $first = $processor->process($webhook);
    $second = $processor->process($webhook);

    expect($second->id)->toBe($first->id)
        ->and(ShippingProviderEvent::count())->toBe(1)
        ->and($shipment->fresh()->status)->toBe('in_transit');
});

it('applies a returned status while the unported return linker is skipped', function () {
    spevConfigured();
    $shipment = spevShipment('failed_delivery');
    $webhook = spevWebhook($shipment, 'RETURNED');

    $event = app(ShippingProviderEventProcessor::class)->process($webhook);

    expect($shipment->fresh()->status)->toBe(ShipmentStatus::RETURNED->value)
        ->and($event->applied_at)->not->toBeNull()
        ->and($event->exception_classification)->toBeNull();
});
