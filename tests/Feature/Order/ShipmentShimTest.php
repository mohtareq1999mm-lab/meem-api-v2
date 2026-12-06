<?php

// B8g: the legacy shipment compatibility shim — legacy app/Http/Controllers/Api/ShipmentController.php
// (index, show, showByUuid, store, updateStatus, update), the ShipmentService surface it delegates to, and
// the six `shipments` routes (packages/marvel/src/Rest/Routes.php 491-497).

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\Order\Enums\ShipmentStatus;
use Modules\Order\Models\Order;
use Modules\Order\Models\OrderTrackingEvent;
use Modules\Order\Models\Shipment;
use Modules\Order\Services\ShipmentService;
use Modules\Users\Models\User;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function shpStaff(array $permissions = [], string $email = 'shp-staff@example.test'): User
{
    static $seq = 0;
    $seq++;

    $user = User::factory()->create([
        'type' => 'admin',
        'email' => $seq.'-'.$email,
    ]);

    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission, 'api');
        $user->givePermissionTo($permission);
    }

    return $user;
}

function shpActing(User $user): User
{
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function shpOrder(array $attributes = []): Order
{
    static $seq = 0;
    $seq++;

    return Order::create(array_merge([
        'name' => 'Shipment Owner '.$seq,
        'user_phone' => '+2011700000'.$seq,
        'user_email' => 'shp'.$seq.'@example.test',
        'price' => 100,
        'total_price' => 100,
        'shipping_price' => 0,
        'status' => 'pending',
    ], $attributes));
}

function shpShipment(Order $order, array $attributes = []): Shipment
{
    return Shipment::create(array_merge([
        'order_id' => $order->id,
        'status' => ShipmentStatus::PENDING->value,
    ], $attributes));
}

it('lists shipments with the legacy envelope, filters and capped pagination', function () {
    shpActing(shpStaff(['view-shipments']));

    $first = shpShipment(shpOrder());
    $second = shpShipment(shpOrder(), ['status' => 'delivered']);

    $response = $this->getJson('/api/v1/shipments');

    $response->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('status', 200)
        ->assertJsonPath('message', __('message.MESSAGE.FETCH_DATA_SUCCESSFULLY'));

    // The legacy shim embeds the paginator inside apiResponse's `data`, so the resource collection
    // serialises as a plain list of shipment rows (no pagination meta) — the legacy shape, preserved.
    $ids = collect($response->json('data'))->pluck('id')->sort()->values()->all();
    expect($ids)->toBe([$first->id, $second->id]);

    $filtered = $this->getJson('/api/v1/shipments?status=delivered')->assertOk()->json('data');
    expect($filtered)->toHaveCount(1)
        ->and($filtered[0]['id'])->toBe($second->id);

    $byOrder = $this->getJson('/api/v1/shipments?order_id='.$first->order_id)->assertOk()->json('data');
    expect($byOrder)->toHaveCount(1)
        ->and($byOrder[0]['id'])->toBe($first->id);

    // The legacy controller floors `limit` at 1 and the service caps the page at 100.
    expect($this->getJson('/api/v1/shipments?limit=0')->assertOk()->json('data'))->toHaveCount(1)
        ->and(app(ShipmentService::class)->list([], 500)->perPage())->toBe(100);
});

it('shows a shipment by id and by uuid, and 404s on a miss', function () {
    shpActing(shpStaff(['view-shipment']));
    $shipment = shpShipment(shpOrder());

    $this->getJson('/api/v1/shipments/'.$shipment->id)
        ->assertOk()
        ->assertJsonPath('data.id', $shipment->id)
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.uuid', $shipment->uuid);

    $this->getJson('/api/v1/shipments/uuid/'.$shipment->uuid)
        ->assertOk()
        ->assertJsonPath('data.id', $shipment->id);

    // whereUuid: a non-uuid segment never reaches the controller.
    $this->getJson('/api/v1/shipments/uuid/not-a-uuid')->assertNotFound();
    $this->getJson('/api/v1/shipments/999999')->assertNotFound();
});

it('creates a shipment as pending and mirrors it onto the order', function () {
    shpActing(shpStaff(['create-shipment']));
    $order = shpOrder();

    $response = $this->postJson('/api/v1/shipments', [
        'order_id' => $order->id,
        'tracking_number' => 'TRK-1001',
        'courier' => 'aramex',
        'shipping_cost' => 25.5,
        'destination_address' => ['city' => 'Giza'],
        'items' => [['sku' => 'SKU-1', 'qty' => 1]],
    ]);

    $response->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonPath('message', __('message.MESSAGE.SHIPMENT_CREATED_SUCCESSFULLY'))
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.tracking_number', 'TRK-1001')
        ->assertJsonPath('data.courier', 'aramex')
        ->assertJsonPath('data.shipping_cost', 25.5)
        ->assertJsonPath('data.uuid', fn ($uuid) => is_string($uuid) && $uuid !== '');

    $fresh = $order->fresh();
    expect($fresh->shipment_status)->toBe('pending')
        ->and($fresh->tracking_number)->toBe('TRK-1001')
        ->and($fresh->courier_name)->toBe('aramex')
        ->and($fresh->status)->toBe('pending');

    // A client-supplied carrier identity is never stored (B8g deviation 4).
    expect(Shipment::query()->latest('id')->first()->provider_shipment_id)->toBeNull();
});

it('validates the shipment create payload and the tracking-number uniqueness', function () {
    shpActing(shpStaff(['create-shipment']));

    $this->postJson('/api/v1/shipments', [])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['order_id']);

    $this->postJson('/api/v1/shipments', ['order_id' => 424242])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['order_id']);

    $order = shpOrder();
    shpShipment($order, ['tracking_number' => 'TRK-DUP']);

    $this->postJson('/api/v1/shipments', ['order_id' => $order->id, 'tracking_number' => 'TRK-DUP'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['tracking_number']);
});

it('walks the shipment DAG, writes the canonical timeline and keeps the order mirror in step', function () {
    $staff = shpActing(shpStaff(['update-shipment']));
    $order = shpOrder();
    $shipment = shpShipment($order);

    $this->putJson('/api/v1/shipments/'.$shipment->id.'/status', ['status' => 'label_created'])
        ->assertOk()
        ->assertJsonPath('data.status', 'label_created');

    $timeline = OrderTrackingEvent::query()->latest('id')->first();
    expect($timeline->order_id)->toBe($order->id)
        ->and($timeline->shipment_id)->toBe($shipment->id)
        ->and($timeline->event_type)->toBe('shipment.status_changed')
        ->and($timeline->old_status)->toBe('pending')
        ->and($timeline->new_status)->toBe('label_created')
        ->and($timeline->customer_visible)->toBeFalse()
        ->and($timeline->customer_label_key)->toBe('tracking.shipment.label_created')
        ->and($timeline->actor_name)->toBe($staff->name)
        ->and($timeline->source)->toBe('direct')
        ->and($order->fresh()->shipment_status)->toBe('label_created');

    $this->putJson('/api/v1/shipments/'.$shipment->id.'/status', ['status' => 'picked_up', 'notes' => 'handed to courier'])
        ->assertOk();

    $pickedUp = $shipment->fresh();
    expect($pickedUp->shipped_at)->not->toBeNull()
        ->and($pickedUp->notes)->toBe('handed to courier')
        ->and(OrderTrackingEvent::query()->latest('id')->first()->customer_visible)->toBeTrue();

    foreach (['in_transit', 'out_for_delivery', 'delivered'] as $status) {
        $this->putJson('/api/v1/shipments/'.$shipment->id.'/status', ['status' => $status])->assertOk();
    }

    $delivered = $shipment->fresh();
    $mirrored = $order->fresh();

    expect($delivered->delivered_at)->not->toBeNull()
        ->and($mirrored->shipment_status)->toBe('delivered')
        ->and($mirrored->actual_delivery_at)->not->toBeNull();
});

it('refuses an illegal shipment transition with 422 and leaves the row untouched', function () {
    shpActing(shpStaff(['update-shipment']));
    $order = shpOrder();
    $shipment = shpShipment($order);

    $this->putJson('/api/v1/shipments/'.$shipment->id.'/status', ['status' => 'delivered'])
        ->assertStatus(422)
        ->assertJsonPath('success', false)
        ->assertJsonPath('message', __('wms.shipment.transition', [
            'shipment' => $shipment->id,
            'from' => 'pending',
            'to' => 'delivered',
        ]));

    expect($shipment->fresh()->status)->toBe('pending')
        ->and(OrderTrackingEvent::query()->count())->toBe(0)
        ->and($order->fresh()->shipment_status)->toBeNull();

    $this->putJson('/api/v1/shipments/'.$shipment->id.'/status', ['status' => 'shipped'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['status']);
});

it('updates the mutable shipment fields and re-syncs the order mirror', function () {
    shpActing(shpStaff(['update-shipment']));
    $order = shpOrder();
    $shipment = shpShipment($order);

    $this->putJson('/api/v1/shipments/'.$shipment->id, [
        'tracking_number' => 'TRK-2002',
        'courier' => 'bosta',
        'notes' => 'fragile',
        'shipping_cost' => 30,
    ])
        ->assertOk()
        ->assertJsonPath('message', __('message.MESSAGE.SHIPMENT_UPDATED_SUCCESSFULLY'))
        ->assertJsonPath('data.tracking_number', 'TRK-2002')
        ->assertJsonPath('data.courier', 'bosta')
        ->assertJsonPath('data.shipping_cost', fn ($value) => (float) $value === 30.0);

    $mirrored = $order->fresh();
    expect($mirrored->tracking_number)->toBe('TRK-2002')
        ->and($mirrored->courier_name)->toBe('bosta')
        ->and($mirrored->shipment_status)->toBe('pending');
});

it('refuses transition-owned fields on the generic update path', function () {
    $order = shpOrder();
    $shipment = shpShipment($order);

    expect(fn () => app(ShipmentService::class)->update($shipment->id, ['status' => 'delivered']))
        ->toThrow(InvalidArgumentException::class, __('wms.shipment.field_locked', ['field' => 'status']));

    expect($shipment->fresh()->status)->toBe('pending');
});

it('gates every shipment route on its legacy permission and on authentication', function () {
    $order = shpOrder();
    $shipment = shpShipment($order);

    $this->getJson('/api/v1/shipments')->assertUnauthorized();

    shpActing(shpStaff());

    $this->getJson('/api/v1/shipments')->assertForbidden();
    $this->getJson('/api/v1/shipments/'.$shipment->id)->assertForbidden();
    $this->getJson('/api/v1/shipments/uuid/'.$shipment->uuid)->assertForbidden();
    $this->postJson('/api/v1/shipments', ['order_id' => $order->id])->assertForbidden();
    $this->putJson('/api/v1/shipments/'.$shipment->id.'/status', ['status' => 'label_created'])->assertForbidden();
    $this->putJson('/api/v1/shipments/'.$shipment->id, ['courier' => 'x'])->assertForbidden();
});

it('keeps the legacy order-mirror aggregate for several shipments', function () {
    shpActing(shpStaff(['update-shipment']));
    $order = shpOrder();

    $delivered = shpShipment($order, ['status' => 'delivered', 'delivered_at' => now()->subDay()]);
    $outstanding = shpShipment($order, ['status' => 'in_transit']);

    app(ShipmentService::class)->syncOrderMirror($outstanding->fresh());

    $mirrored = $order->fresh();
    expect($mirrored->shipment_status)->toBe('in_transit')
        ->and($mirrored->actual_delivery_at)->toBeNull();

    // A cancelled row never decides the aggregate while an outstanding one exists.
    $outstanding->update(['status' => 'cancelled']);
    app(ShipmentService::class)->syncOrderMirror($outstanding->fresh());

    expect($order->fresh()->shipment_status)->toBe('delivered')
        ->and($order->fresh()->actual_delivery_at)->not->toBeNull();

    expect($delivered->fresh()->status)->toBe('delivered');
});
