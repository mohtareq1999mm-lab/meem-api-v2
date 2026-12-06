<?php

// B8g: during-fulfillment order cancellation — legacy
// app/Http/Controllers/Api/Admin/Wms/OrderCancellationController.php and its route
// (packages/marvel/src/Rest/Routes.php 539). The only order writer is OrderTransitionService::cancelByStaff().

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\Order\Models\Order;
use Modules\Order\Models\OrderStatusHistory;
use Modules\Users\Models\User;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function ordcanStaff(array $permissions = [], string $email = 'ordcan-staff@example.test'): User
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

function ordcanActing(User $user): User
{
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function ordcanOrder(array $attributes = []): Order
{
    static $seq = 0;
    $seq++;

    return Order::create(array_merge([
        'name' => 'Cancel Owner '.$seq,
        'user_phone' => '+2011900000'.$seq,
        'user_email' => 'ordcan'.$seq.'@example.test',
        'price' => 100,
        'total_price' => 100,
        'shipping_price' => 0,
        'status' => 'pending',
    ], $attributes));
}

it('cancels an order through the single order-status writer', function () {
    ordcanActing(ordcanStaff(['order.cancel-during-fulfillment', 'manage-warehouse']));
    $order = ordcanOrder();

    $this->postJson('/api/v1/admin/orders/'.$order->id.'/cancel', ['reason' => 'customer asked'])
        ->assertOk()
        ->assertJsonPath('status', 200)
        ->assertJsonPath('success', true)
        ->assertJsonPath('message', __('wms.order.cancelled'))
        ->assertJsonPath('data.order_id', $order->id)
        ->assertJsonPath('data.status', 'cancelled')
        ->assertJsonPath('data.fulfillments', []);

    $fresh = $order->fresh();
    expect($fresh->status)->toBe('cancelled')
        ->and($fresh->cancelled_at)->not->toBeNull()
        ->and($fresh->fulfillment_status)->toBe('cancelled');

    $history = OrderStatusHistory::query()->where('order_id', $order->id)->latest('id')->first();
    expect($history->old_status)->toBe('pending')
        ->and($history->new_status)->toBe('cancelled')
        ->and($history->notes)->toContain('customer asked');
});

it('requires the legacy reason field', function () {
    ordcanActing(ordcanStaff(['order.cancel-during-fulfillment', 'manage-warehouse']));
    $order = ordcanOrder();

    $this->postJson('/api/v1/admin/orders/'.$order->id.'/cancel', [])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['reason']);

    expect($order->fresh()->status)->toBe('pending');
});

it('refuses a cancellation the order flow does not allow', function () {
    ordcanActing(ordcanStaff(['order.cancel-during-fulfillment', 'manage-warehouse']));
    $order = ordcanOrder(['status' => 'delivered']);

    $this->postJson('/api/v1/admin/orders/'.$order->id.'/cancel', ['reason' => 'late request'])
        ->assertStatus(422);

    expect($order->fresh()->status)->toBe('delivered');
});

it('keeps the legacy fail-closed warehouse scope for a non-global actor', function () {
    // No manage-warehouse: with no fulfillment rows the legacy distinct-warehouse read is empty, which the
    // adapter refuses (B8g deviation 8).
    ordcanActing(ordcanStaff(['order.cancel-during-fulfillment']));
    $order = ordcanOrder();

    $this->postJson('/api/v1/admin/orders/'.$order->id.'/cancel', ['reason' => 'scope test'])
        ->assertForbidden();

    expect($order->fresh()->status)->toBe('pending');
});

it('gates the route on order.cancel-during-fulfillment', function () {
    $order = ordcanOrder();

    $this->postJson('/api/v1/admin/orders/'.$order->id.'/cancel', ['reason' => 'x'])->assertUnauthorized();

    ordcanActing(ordcanStaff(['manage-warehouse']));

    $this->postJson('/api/v1/admin/orders/'.$order->id.'/cancel', ['reason' => 'x'])->assertForbidden();

    expect($order->fresh()->status)->toBe('pending');
});
