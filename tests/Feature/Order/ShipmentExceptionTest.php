<?php

// B9d1: the shipment-exception lifecycle (legacy app/Services/Shipment/ShipmentExceptionService.php, 131
// lines) and the manual webhook match correction (ShippingWebhookMatchCorrectionService.php, 114 lines).
// Neither has an HTTP surface in legacy; both are service seams driven by operators once an exception exists.

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Order\Enums\Shipping\ShipmentExceptionStatus;
use Modules\Order\Models\Order;
use Modules\Order\Models\Shipment;
use Modules\Order\Models\ShipmentException;
use Modules\Order\Models\ShippingProviderEvent;
use Modules\Order\Models\ShippingWebhookEvent;
use Modules\Order\Services\Shipment\ShipmentExceptionService;
use Modules\Order\Services\Shipment\ShippingWebhookMatchCorrectionService;
use Modules\Users\Models\User;
use Modules\Warehouse\Models\Fulfillment;
use Modules\Warehouse\Models\Warehouse;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function shexWarehouse(): Warehouse
{
    static $n = 0;
    $n++;

    return Warehouse::create([
        'code' => "SHEXW{$n}",
        'name' => "Exception warehouse {$n}",
        'is_default' => Warehouse::where('is_default', true)->doesntExist(),
    ]);
}

function shexOrder(): Order
{
    static $n = 0;
    $n++;

    return Order::create([
        'name' => 'Exception Owner '.$n,
        'user_phone' => '+2011800000'.$n,
        'user_email' => 'shex'.$n.'@example.test',
        'price' => 100,
        'total_price' => 100,
        'shipping_price' => 0,
        'status' => 'processing',
    ]);
}

function shexFulfillment(Warehouse $warehouse): Fulfillment
{
    static $n = 0;
    $n++;

    return Fulfillment::create([
        'order_id' => shexOrder()->id,
        'warehouse_id' => $warehouse->id,
        'warehouse_code' => $warehouse->code,
        'warehouse_name' => $warehouse->name,
        'fulfillment_number' => 'SHEX-'.$n,
        'status' => 'ready_to_ship',
        'priority' => 'normal',
    ]);
}

function shexShipment(?Fulfillment $fulfillment = null, array $attributes = []): Shipment
{
    return Shipment::create(array_merge([
        'order_id' => $fulfillment?->order_id ?? shexOrder()->id,
        'fulfillment_id' => $fulfillment?->id,
        'status' => 'picked_up',
        'provider_code' => 'null',
        'provider_mode' => 'sandbox',
    ], $attributes));
}

function shexUser(?int $warehouseId, array $permissions): User
{
    $user = User::factory()->create(['type' => 'admin', 'warehouse_id' => $warehouseId]);
    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission, 'api');
        $user->givePermissionTo($permission);
    }

    return $user;
}

function shexException(?Shipment $shipment, string $type = 'UNKNOWN_STATUS'): ShipmentException
{
    return ShipmentException::create([
        'shipment_id' => $shipment?->id,
        'type' => $type,
        'severity' => 'high',
        'status' => ShipmentExceptionStatus::OPEN->value,
        'notes' => 'diagnostic: carrier timeout at 10:00',
        'opened_at' => now(),
    ]);
}

function shexWebhook(?Shipment $shipment): ShippingWebhookEvent
{
    static $n = 0;
    $n++;

    return ShippingWebhookEvent::create([
        'provider_code' => 'null',
        'mode' => 'sandbox',
        'account_code' => 'null-local',
        'webhook_version' => 'v1',
        'event_key' => 'shex-event-'.$n,
        'event_type' => 'shipment.status',
        'shipment_id' => $shipment?->id,
        'match_status' => $shipment === null ? 'unmatched' : 'matched',
        'redacted_payload' => ['status' => 'IN_TRANSIT'],
        'raw_status' => 'IN_TRANSIT',
        'status' => 'received',
        'received_at' => now(),
        'occurred_at' => now(),
    ]);
}

it('walks an exception through investigating and resolved without touching the shipment', function () {
    $warehouse = shexWarehouse();
    $shipment = shexShipment(shexFulfillment($warehouse));
    $exception = shexException($shipment);
    $actor = shexUser((int) $warehouse->id, ['update-shipment']);
    $service = app(ShipmentExceptionService::class);

    $investigating = $service->markInvestigating($exception, $actor, 'checking with carrier');
    expect($investigating->status)->toBe(ShipmentExceptionStatus::INVESTIGATING->value)
        ->and($investigating->owner_id)->toBe($actor->id)
        ->and($investigating->notes)->toContain('diagnostic: carrier timeout at 10:00')
        ->and($investigating->notes)->toContain('[investigating] checking with carrier')
        ->and($shipment->fresh()->status)->toBe('picked_up');

    $resolved = $service->resolve($investigating, $actor, 'carrier confirmed delivery');
    expect($resolved->status)->toBe(ShipmentExceptionStatus::RESOLVED->value)
        ->and($resolved->resolved_by)->toBe($actor->id)
        ->and($resolved->resolved_at)->not->toBeNull()
        ->and($resolved->notes)->toContain('[resolved] carrier confirmed delivery')
        ->and($resolved->notes)->toContain('[investigating] checking with carrier')
        ->and($shipment->fresh()->status)->toBe('picked_up');
});

it('refuses an action without notes and refuses to reopen a resolved exception', function () {
    $warehouse = shexWarehouse();
    $shipment = shexShipment(shexFulfillment($warehouse));
    $actor = shexUser((int) $warehouse->id, ['update-shipment']);
    $service = app(ShipmentExceptionService::class);

    expect(fn () => $service->resolve(shexException($shipment), $actor, '   '))
        ->toThrow(DomainException::class, 'Notes are required for exception investigation actions.');

    $resolved = $service->resolve(shexException($shipment), $actor, 'closed');
    expect(fn () => $service->markInvestigating($resolved, $actor, 'again'))
        ->toThrow(DomainException::class);
});

it('hides a warehouse-scoped exception from an actor of another warehouse', function () {
    $warehouseA = shexWarehouse();
    $warehouseB = shexWarehouse();
    $exception = shexException(shexShipment(shexFulfillment($warehouseA)));
    $actor = shexUser((int) $warehouseB->id, ['update-shipment']);

    expect(fn () => app(ShipmentExceptionService::class)->markInvestigating($exception, $actor, 'checking'))
        ->toThrow(ModelNotFoundException::class);
});

it('lets a global manager take an unmatched exception and hides it from a warehouse-scoped actor', function () {
    $manager = shexUser(null, ['update-shipment', 'manage-warehouse']);
    $scoped = shexUser((int) shexWarehouse()->id, ['update-shipment']);
    $service = app(ShipmentExceptionService::class);

    expect(fn () => $service->markInvestigating(shexException(null, 'UNMATCHED_SHIPMENT'), $scoped, 'reviewing'))
        ->toThrow(ModelNotFoundException::class);

    $investigating = $service->markInvestigating(shexException(null, 'UNMATCHED_SHIPMENT'), $manager, 'reviewing inbox');
    expect($investigating->status)->toBe(ShipmentExceptionStatus::INVESTIGATING->value)
        ->and($investigating->owner_id)->toBe($manager->id);
});

it('attaches an unmatched webhook to a shipment and links its provider event', function () {
    $warehouse = shexWarehouse();
    $shipment = shexShipment(shexFulfillment($warehouse));
    $webhook = shexWebhook(null);
    $event = ShippingProviderEvent::create([
        'webhook_event_id' => $webhook->id,
        'shipment_id' => null,
        'provider_code' => 'null',
        'mode' => 'sandbox',
        'account_code' => 'null-local',
        'provider_event_key' => $webhook->event_key,
        'payload_reference' => 'shipping_webhook_event:'.$webhook->id,
        'payload_hash' => hash('sha256', 'x'),
    ]);
    $actor = shexUser((int) $warehouse->id, ['update-shipment']);

    $corrected = app(ShippingWebhookMatchCorrectionService::class)
        ->attachShipment($webhook, $shipment, $actor, 'same AWB, carrier typo');

    expect($corrected->shipment_id)->toBe($shipment->id)
        ->and($corrected->match_status->value)->toBe('matched_manual')
        ->and($corrected->match_notes)->toContain('manually matched by actor '.$actor->id)
        ->and($corrected->match_notes)->toContain('same AWB, carrier typo')
        ->and($event->fresh()->shipment_id)->toBe($shipment->id)
        ->and(ShippingProviderEvent::count())->toBe(1);
});

it('refuses a manual match across carrier boundaries and one without notes', function () {
    $warehouse = shexWarehouse();
    $shipment = shexShipment(shexFulfillment($warehouse), ['provider_code' => 'other']);
    $webhook = shexWebhook(null);
    $actor = shexUser((int) $warehouse->id, ['update-shipment']);
    $service = app(ShippingWebhookMatchCorrectionService::class);

    expect(fn () => $service->attachShipment($webhook, $shipment, $actor, '  '))
        ->toThrow(DomainException::class, 'Manual match notes are required.');

    expect(fn () => $service->attachShipment($webhook, $shipment, $actor, 'cross carrier'))
        ->toThrow(DomainException::class, 'Webhook provider does not match the target shipment provider.');

    expect($webhook->fresh()->shipment_id)->toBeNull()
        ->and($webhook->fresh()->match_status->value)->toBe('unmatched');
});
