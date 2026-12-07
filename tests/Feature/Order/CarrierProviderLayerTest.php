<?php

// B9c12: the carrier provider layer — legacy app/Services/Shipment/{CarrierGatewayFactory,
// CarrierStatusMapper, ProviderPollingCapabilityResolver, ProviderAssignmentService,
// ShipmentManualCorrectionService}.php and config/shipping.php, ported verbatim. The layer stays dark:
// config resolves the local `null`/`internal` providers by default and every unconfigured carrier fails
// closed with CarrierConfigurationException.

use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Modules\Order\Enums\ShipmentStatus;
use Modules\Order\Enums\Shipping\CarrierCapability;
use Modules\Order\Enums\Shipping\ProviderEventExceptionType;
use Modules\Order\Exceptions\CarrierConfigurationException;
use Modules\Order\Exceptions\ProviderOverrideConflictException;
use Modules\Order\Models\Order;
use Modules\Order\Models\Shipment;
use Modules\Order\Models\ShipmentManualCorrection;
use Modules\Order\Services\Shipment\CarrierGatewayFactory;
use Modules\Order\Services\Shipment\CarrierStatusMapper;
use Modules\Order\Services\Shipment\ProviderAssignmentService;
use Modules\Order\Services\Shipment\Providers\InternalDeliveryGateway;
use Modules\Order\Services\Shipment\ShipmentManualCorrectionService;
use Modules\Order\Services\ShipmentService;
use Modules\Order\ValueObjects\TransitionActor;
use Modules\Users\Models\User;

uses(RefreshDatabase::class);

/**
 * Deploy-shaped config for the local `null` provider: enabled sandbox block, one credential, a versioned
 * status map. Nothing here reaches a network — NullCarrierGateway has no capabilities.
 */
function cplConfigured(): void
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
                'LOST' => 'delivered',
            ],
        ],
    ]);
}

function cplOrder(array $attributes = []): Order
{
    static $seq = 0;
    $seq++;

    return Order::create(array_merge([
        'name' => 'Carrier Layer Owner '.$seq,
        'user_phone' => '+2011600000'.$seq,
        'user_email' => 'cpl'.$seq.'@example.test',
        'price' => 100,
        'total_price' => 100,
        'shipping_price' => 0,
        'status' => 'pending',
    ], $attributes));
}

function cplShipment(Order $order, array $attributes = []): Shipment
{
    return Shipment::create(array_merge([
        'order_id' => $order->id,
        'status' => ShipmentStatus::LABEL_CREATED->value,
    ], $attributes));
}

function cplAdmin(string $email = 'cpl-admin@example.test'): User
{
    static $seq = 0;
    $seq++;

    return User::factory()->create(['type' => 'admin', 'email' => $seq.'-'.$email]);
}

it('fails closed for a provider that deployment config does not define', function () {
    $factory = app(CarrierGatewayFactory::class);

    expect($factory->hasProvider('acme'))->toBeFalse();

    expect(fn () => $factory->make('acme'))
        ->toThrow(CarrierConfigurationException::class, 'Unknown carrier provider [acme]');
});

it('resolves the configured local provider with its mode, service level and mapping version', function () {
    cplConfigured();

    $assignment = app(ProviderAssignmentService::class)->resolve();

    expect($assignment['provider_code'])->toBe('null')
        ->and($assignment['service_level'])->toBe('standard')
        ->and($assignment['mapping_version'])->toBe('v1')
        ->and($assignment['provider_mode'])->toBe('sandbox');

    $factory = app(CarrierGatewayFactory::class);

    expect($factory->resolveMode('null'))->toBe('sandbox');

    $status = $factory->status('null');
    expect($status['provider'])->toBe('null')
        ->and($status['mode'])->toBe('sandbox')
        ->and($status['enabled'])->toBeTrue()
        ->and($status['verified_capabilities'])->toBe([])
        ->and($status['mapping_version_present'])->toBeTrue();
});

it('assigns the built-in internal provider by default and builds its local adapter', function () {
    // Shipped defaults: default_provider = internal, a local provider with no credentials and no
    // outbound calls. Assignment resolves and the internal adapter is the built-in local delivery
    // gateway (restored with the shipment service methods in B9c13); it still fails closed when a
    // call names no domain row instead of inventing one.
    expect(config('shipping.default_provider'))->toBe('internal');

    $assignment = app(ProviderAssignmentService::class)->resolve();

    expect($assignment['provider_code'])->toBe('internal')
        ->and($assignment['provider_mode'])->toBe('internal')
        ->and($assignment['service_level'])->toBe('standard');

    $gateway = app(CarrierGatewayFactory::class)->make('internal');

    expect($gateway)->toBeInstanceOf(InternalDeliveryGateway::class)
        ->and($gateway->context()->mode)->toBe('internal')
        ->and($gateway->capabilities())->toBe([CarrierCapability::CREATE_SHIPMENT, CarrierCapability::CANCEL_SHIPMENT]);

    expect(fn () => $gateway->createShipment([]))
        ->toThrow(InvalidArgumentException::class);
});

it('maps carrier statuses and keeps unknown and lost outcomes as exceptions', function () {
    cplConfigured();

    $mapper = app(CarrierStatusMapper::class);

    expect($mapper->mappingVersion('null', 'sandbox'))->toBe('v1');

    $delivered = $mapper->map('null', 'sandbox', 'delivered');
    expect($delivered->mappedStatus)->toBe(ShipmentStatus::DELIVERED)
        ->and($delivered->mappingVersion)->toBe('v1')
        ->and($delivered->exceptionType)->toBeNull();

    $lost = $mapper->map('null', 'sandbox', 'package_lost');
    expect($lost->mappedStatus)->toBeNull()
        ->and($lost->exceptionType)->toBe(ProviderEventExceptionType::LOST_OR_DAMAGED);

    $unknown = $mapper->map('null', 'sandbox', 'something_else');
    expect($unknown->mappedStatus)->toBeNull()
        ->and($unknown->exceptionType)->toBe(ProviderEventExceptionType::UNKNOWN_STATUS);

    // No registered map for this provider/mode pair: never a guessed status.
    $unregistered = $mapper->map('internal', 'internal', 'delivered');
    expect($unregistered->mappedStatus)->toBeNull()
        ->and($unregistered->exceptionType)->not->toBeNull();
});

it('requires an override reason and refuses to reassign a shipment that already has an AWB', function () {
    cplConfigured();

    $service = app(ProviderAssignmentService::class);
    $shipment = cplShipment(cplOrder(), ['tracking_number' => 'AWB-123']);

    expect(fn () => $service->override($shipment, 'null', '   '))
        ->toThrow(InvalidArgumentException::class);

    expect(fn () => $service->override($shipment, 'null', 'switch carrier', TransitionActor::system()))
        ->toThrow(ProviderOverrideConflictException::class);
});

it('records a manual correction row and moves the shipment status', function () {
    cplConfigured();

    $admin = cplAdmin();
    $shipment = cplShipment(cplOrder());

    $correction = app(ShipmentManualCorrectionService::class)
        ->correct($shipment->id, ShipmentStatus::PICKED_UP->value, 'carrier confirmed handoff', $admin->id);

    expect($correction)->toBeInstanceOf(ShipmentManualCorrection::class)
        ->and($correction->shipment_id)->toBe($shipment->id)
        ->and($correction->actor_id)->toBe($admin->id)
        ->and($correction->old_status)->toBe(ShipmentStatus::LABEL_CREATED->value)
        ->and($correction->new_status)->toBe(ShipmentStatus::PICKED_UP->value)
        ->and($correction->reason)->toBe('carrier confirmed handoff')
        ->and($correction->timeline_event_id)->not->toBeNull()
        ->and($shipment->fresh()->status)->toBe(ShipmentStatus::PICKED_UP->value);

    expect(app(ShipmentService::class)->find($shipment->id)->status)
        ->toBe(ShipmentStatus::PICKED_UP->value);
});
