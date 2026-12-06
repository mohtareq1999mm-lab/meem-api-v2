<?php

// B8g: the legacy admin order-shipment shim — legacy app/Http/Controllers/Api/Admin/ShipmentController.php
// (show, updateStatus) and its two routes (packages/marvel/src/Rest/Routes.php 534-535).

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\Order\Models\Order;
use Modules\Order\Models\OrderTrackingEvent;
use Modules\Users\Models\User;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function shpadmStaff(array $permissions = [], string $email = 'shpadm-staff@example.test'): User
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

function shpadmActing(User $user): User
{
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function shpadmOrder(array $attributes = []): Order
{
    static $seq = 0;
    $seq++;

    return Order::create(array_merge([
        'name' => 'Shipment Admin Owner '.$seq,
        'user_phone' => '+2011800000'.$seq,
        'user_email' => 'shpadm'.$seq.'@example.test',
        'price' => 100,
        'total_price' => 100,
        'shipping_price' => 0,
        'status' => 'processing',
    ], $attributes));
}

it('returns the legacy order shipment envelope', function () {
    shpadmActing(shpadmStaff(['orders.shipment.show']));
    $order = shpadmOrder([
        'shipment_status' => 'in_transit',
        'tracking_number' => 'TRK-9',
        'courier_name' => 'bosta',
    ]);

    $this->getJson('/api/v1/admin/orders/'.$order->id.'/shipment')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.order_id', $order->id)
        ->assertJsonPath('data.shipment_status', 'in_transit')
        ->assertJsonPath('data.tracking_number', 'TRK-9')
        ->assertJsonPath('data.courier_name', 'bosta')
        ->assertJsonPath('data.estimated_delivery_at', null)
        ->assertJsonPath('data.actual_delivery_at', null);
});

it('answers 404 with the legacy message for an unknown order', function () {
    shpadmActing(shpadmStaff(['orders.shipment.show']));

    $this->getJson('/api/v1/admin/orders/999999/shipment')
        ->assertNotFound()
        ->assertJsonPath('success', false)
        ->assertJsonPath('message', __('message.ERROR.ORDER_NOT_FOUND'));
});

it('writes the canonical timeline and the order mirror for a status update', function () {
    shpadmActing(shpadmStaff(['orders.shipment.update-status']));
    $order = shpadmOrder();

    $this->postJson('/api/v1/admin/orders/'.$order->id.'/shipment/update-status', [
        'status' => 'picked_up',
        'tracking_number' => 'TRK-77',
        'courier_name' => 'aramex',
        'location_data' => ['city' => 'Cairo'],
        'estimated_delivery_at' => '2026-12-20T10:00:00+02:00',
        'notes' => 'picked up at hub',
    ])
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('message', __('message.MESSAGE.SHIPMENT_STATUS_UPDATED_SUCCESSFULLY'))
        ->assertJsonPath('data.order_id', $order->id)
        ->assertJsonPath('data.shipment_status', 'picked_up')
        ->assertJsonPath('data.tracking_number', 'TRK-77');

    $timeline = OrderTrackingEvent::query()->latest('id')->first();
    expect($timeline->order_id)->toBe($order->id)
        ->and($timeline->shipment_id)->toBeNull()
        ->and($timeline->event_type)->toBe('shipment.status_changed')
        ->and($timeline->old_status)->toBe('pending')
        ->and($timeline->new_status)->toBe('picked_up')
        ->and($timeline->source)->toBe('admin')
        ->and($timeline->customer_visible)->toBeTrue()
        ->and($timeline->metadata['tracking_number'])->toBe('TRK-77')
        ->and($timeline->metadata['courier_name'])->toBe('aramex')
        ->and($timeline->metadata['location_data'])->toBe(['city' => 'Cairo']);

    $fresh = $order->fresh();
    expect($fresh->shipment_status)->toBe('picked_up')
        ->and($fresh->tracking_number)->toBe('TRK-77')
        ->and($fresh->courier_name)->toBe('aramex')
        ->and($fresh->estimated_delivery_at)->not->toBeNull()
        ->and($fresh->actual_delivery_at)->toBeNull();

    $this->postJson('/api/v1/admin/orders/'.$order->id.'/shipment/update-status', [
        'status' => 'delivered',
    ])->assertOk();

    expect($order->fresh()->actual_delivery_at)->not->toBeNull()
        ->and($order->fresh()->shipment_status)->toBe('delivered');
});

it('validates the legacy status allow-list', function () {
    shpadmActing(shpadmStaff(['orders.shipment.update-status']));
    $order = shpadmOrder();

    // `delayed` is a real ShipmentStatus but is not in this legacy endpoint's allow-list.
    $this->postJson('/api/v1/admin/orders/'.$order->id.'/shipment/update-status', ['status' => 'delayed'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['status']);

    $this->postJson('/api/v1/admin/orders/'.$order->id.'/shipment/update-status', [])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['status']);

    expect(OrderTrackingEvent::query()->count())->toBe(0);
});

it('answers 500 with the legacy message when the order does not exist', function () {
    shpadmActing(shpadmStaff(['orders.shipment.update-status']));

    $this->postJson('/api/v1/admin/orders/999999/shipment/update-status', ['status' => 'picked_up'])
        ->assertStatus(500)
        ->assertJsonPath('success', false)
        ->assertJsonPath('message', __('message.ERROR.SHIPMENT_STATUS_UPDATE_FAILED'));
});

it('gates both admin order shipment routes on their legacy permission', function () {
    $order = shpadmOrder();

    $this->getJson('/api/v1/admin/orders/'.$order->id.'/shipment')->assertUnauthorized();

    shpadmActing(shpadmStaff());

    $this->getJson('/api/v1/admin/orders/'.$order->id.'/shipment')->assertForbidden();
    $this->postJson('/api/v1/admin/orders/'.$order->id.'/shipment/update-status', ['status' => 'picked_up'])
        ->assertForbidden();
});
