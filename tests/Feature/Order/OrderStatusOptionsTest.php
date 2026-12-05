<?php

// B8d: per-order available status transitions (legacy Rest/Routes.php line 216,
// Api\General\OrderStatusOptionsController). Read-only advisory surface: flow validity x granular
// target permission x active flags.

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\Order\Models\FlowInput;
use Modules\Order\Models\Order;
use Modules\Order\Models\OrderFlow;
use Modules\Order\Models\OrderStatus;
use Modules\Users\Models\User;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function ordoptUser(array $permissions = [], array $attributes = []): User
{
    $user = User::factory()->create(array_merge(['type' => 'admin'], $attributes));

    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission, 'api');
        $user->givePermissionTo($permission);
    }

    return $user;
}

/**
 * @param  array<string, mixed>  $attributes
 */
function ordoptOrder(?User $owner = null, array $attributes = []): Order
{
    static $seq = 0;
    $seq++;

    return Order::create(array_merge([
        'user_id' => ($owner ?? ordoptUser([], ['type' => 'customer']))->id,
        'name' => 'Options Owner '.$seq,
        'user_phone' => '+2011100000'.$seq,
        'user_email' => 'options'.$seq.'@example.test',
        'price' => 250,
        'total_price' => 250,
        'shipping_price' => 0,
        'status' => 'pending',
    ], $attributes));
}

/**
 * @return array<string, array<string, mixed>>
 */
function ordoptByCode(array $statuses): array
{
    $map = [];
    foreach ($statuses as $row) {
        $map[$row['code']] = $row;
    }

    return $map;
}

it('rejects an unauthenticated caller', function () {
    $order = ordoptOrder();

    $this->getJson("/api/v1/admin/orders/{$order->id}/statuses")->assertUnauthorized();
});

it('returns 404 for an unknown order and 403 for an unrelated caller', function () {
    Sanctum::actingAs(ordoptUser(['view-orders']), ['*'], 'sanctum');
    $this->getJson('/api/v1/admin/orders/999999/statuses')->assertNotFound();

    Sanctum::actingAs(ordoptUser([], ['type' => 'customer']), ['*'], 'sanctum');
    $order = ordoptOrder();
    $this->getJson("/api/v1/admin/orders/{$order->id}/statuses")->assertForbidden();
});

it('lets the order owner read the options with the current stage and flow', function () {
    $owner = ordoptUser([], ['type' => 'customer']);
    $order = ordoptOrder($owner);
    Sanctum::actingAs($owner, ['*'], 'sanctum');

    $response = $this->getJson("/api/v1/admin/orders/{$order->id}/statuses")->assertOk();

    $response->assertJsonPath('data.current_status.code', 'pending')
        ->assertJsonPath('data.current_status.name.en', 'Pending')
        ->assertJsonPath('data.flow.code', 'local')
        ->assertJsonPath('data.flow.shipping_type', 'local');

    $map = ordoptByCode($response->json('data.statuses'));

    expect(array_keys($map))->toBe([
        'processing', 'packed', 'shipped', 'out_for_delivery', 'delivered',
        'completed', 'cancelled', 'failed_delivery', 'returned',
    ])
        ->and($map['processing']['transition_allowed'])->toBeTrue()
        ->and($map['processing']['sort_order'])->toBe(2)
        ->and($map['packed']['transition_allowed'])->toBeFalse()
        ->and($map['packed']['reason'])->toBe('forbidden_transition')
        ->and($map['completed']['transition_allowed'])->toBeTrue()
        ->and($map['cancelled']['transition_allowed'])->toBeTrue()
        ->and($map['failed_delivery']['transition_allowed'])->toBeFalse()
        ->and($map['processing']['permission'])->toBe('change-order-status.processing')
        // The owner holds no granular permission, so nothing is allowed.
        ->and($map['processing']['permitted'])->toBeFalse()
        ->and($map['processing']['allowed'])->toBeFalse()
        ->and($map['processing']['reason'])->toBe('missing_permission');
});

it('intersects flow validity with the actor granular permissions', function () {
    Sanctum::actingAs(
        ordoptUser(['view-orders', 'change-order-status.processing']),
        ['*'],
        'sanctum'
    );
    $order = ordoptOrder();

    $map = ordoptByCode($this->getJson("/api/v1/admin/orders/{$order->id}/statuses")->json('data.statuses'));

    expect($map['processing']['permitted'])->toBeTrue()
        ->and($map['processing']['allowed'])->toBeTrue()
        ->and($map['processing']['reason'])->toBeNull()
        ->and($map['completed']['permitted'])->toBeFalse()
        ->and($map['completed']['allowed'])->toBeFalse()
        ->and($map['completed']['reason'])->toBe('missing_permission');
});

it('flags an inactive status and lists the inputs the transition requires', function () {
    Sanctum::actingAs(ordoptUser(['view-orders']), ['*'], 'sanctum');
    $order = ordoptOrder();
    $flow = OrderFlow::query()->find($order->flow_id);

    OrderStatus::query()->where('code', 'shipped')->update(['is_active' => false]);

    FlowInput::create([
        'flow_id' => $flow->id,
        'key' => 'zone',
        'label' => ['en' => 'Zone'],
        'type' => 'text',
        'required' => true,
        'required_at' => 'transition:packed',
        'sort_order' => 1,
    ]);

    $map = ordoptByCode($this->getJson("/api/v1/admin/orders/{$order->id}/statuses")->json('data.statuses'));

    expect($map['shipped']['transition_allowed'])->toBeFalse()
        ->and($map['shipped']['reason'])->toBe('inactive_status')
        ->and($map['packed']['requires_inputs'])->toBe(['zone'])
        ->and($map['processing']['requires_inputs'])->toBe([]);
});

it('advises from the current stage, not from pending', function () {
    Sanctum::actingAs(ordoptUser(['view-orders', 'change-order-status.packed']), ['*'], 'sanctum');
    $order = ordoptOrder();
    $order->forceFill(['status' => 'processing'])->save();

    $response = $this->getJson("/api/v1/admin/orders/{$order->id}/statuses")->assertOk();
    $map = ordoptByCode($response->json('data.statuses'));

    expect($response->json('data.current_status.code'))->toBe('processing')
        ->and($map['packed']['transition_allowed'])->toBeTrue()
        ->and($map['packed']['allowed'])->toBeTrue()
        ->and($map['shipped']['transition_allowed'])->toBeFalse()
        ->and($map)->not->toHaveKey('processing');
});
