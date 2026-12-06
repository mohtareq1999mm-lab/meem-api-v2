<?php

// B8d2c: the two status-mutation endpoints (legacy packages/marvel/src/Rest/Routes.php lines 208-215,
// app/Http/Controllers/Api/General/OrderStatusBatchController and the OrderController::updateStatus adapter).
// One orchestrator, one pipeline: PATCH v1/admin/orders/status (one or many ids) and
// PATCH v1/admin/orders/{id}/status.

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\Order\Models\FlowInput;
use Modules\Order\Models\Order;
use Modules\Order\Models\OrderFlow;
use Modules\Users\Models\User;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function ordtrbUser(array $permissions = []): User
{
    static $seq = 0;
    $seq++;

    $user = User::factory()->create(['type' => 'admin', 'email' => 'ordtrb'.$seq.'@example.test']);

    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission, 'api');
        $user->givePermissionTo($permission);
    }

    return $user;
}

function ordtrbOrder(array $attributes = []): Order
{
    static $seq = 0;
    $seq++;

    return Order::create(array_merge([
        'name' => 'Batch Owner '.$seq,
        'user_phone' => '+2011500000'.$seq,
        'user_email' => 'ordtrbo'.$seq.'@example.test',
        'price' => 100,
        'total_price' => 100,
        'shipping_price' => 0,
        'status' => 'pending',
    ], $attributes));
}

function ordtrbActing(array $permissions): User
{
    $user = ordtrbUser($permissions);
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

it('rejects unauthenticated callers on both endpoints', function () {
    $order = ordtrbOrder();

    $this->patchJson('/api/v1/admin/orders/status', ['order_ids' => [$order->id], 'status' => 'processing'])
        ->assertUnauthorized();
    $this->patchJson("/api/v1/admin/orders/{$order->id}/status", ['status' => 'processing'])
        ->assertUnauthorized();
});

it('updates one or many orders and reports per-order outcomes', function () {
    ordtrbActing(['update-order-status', 'change-order-status.processing']);
    $first = ordtrbOrder();
    $second = ordtrbOrder();

    $response = $this->patchJson('/api/v1/admin/orders/status', [
        'order_ids' => [$first->id, $second->id, 999999],
        'status' => 'processing',
    ])->assertOk();

    $response->assertJsonPath('success', true)
        ->assertJsonPath('message', __('checkout.status_batch_partial', ['succeeded' => 2, 'total' => 3]))
        ->assertJsonPath('data.summary.total', 3)
        ->assertJsonPath('data.summary.succeeded', 2)
        ->assertJsonPath('data.summary.failed', 1)
        ->assertJsonPath('data.results.0.order_id', $first->id)
        ->assertJsonPath('data.results.0.status', 'processing')
        ->assertJsonPath('data.results.0.current_status.code', 'processing')
        ->assertJsonPath('data.results.2.success', false)
        ->assertJsonPath('data.results.2.error.code', 'order_not_found');

    expect($first->fresh()->status)->toBe('processing')
        ->and($second->fresh()->status)->toBe('processing');
});

it('reports a full success message when every order moves', function () {
    ordtrbActing(['update-order-status', 'change-order-status.processing']);
    $order = ordtrbOrder();

    $this->patchJson('/api/v1/admin/orders/status', [
        'order_ids' => [$order->id],
        'status' => 'processing',
    ])->assertOk()
        ->assertJsonPath('message', __('checkout.status_batch_updated'))
        ->assertJsonPath('data.summary.failed', 0);
});

it('fails only the orders whose granular target permission is missing', function () {
    ordtrbActing(['update-order-status']);
    $order = ordtrbOrder();

    $this->patchJson('/api/v1/admin/orders/status', [
        'order_ids' => [$order->id],
        'status' => 'processing',
    ])->assertOk()
        ->assertJsonPath('success', false)
        ->assertJsonPath('data.results.0.error.code', 'missing_permission')
        ->assertJsonPath('data.results.0.error.message', __('checkout.status_target_forbidden', ['status' => 'processing']));

    expect($order->fresh()->status)->toBe('pending');
});

it('keeps the payment-authority failure machine readable', function () {
    ordtrbActing(['update-order-status', 'change-order-status.completed']);
    $order = ordtrbOrder();

    $this->patchJson('/api/v1/admin/orders/status', [
        'order_ids' => [$order->id],
        'status' => 'completed',
    ])->assertOk()
        ->assertJsonPath('data.results.0.error.code', 'payment_permission_required')
        ->assertJsonPath('data.results.0.error.message', __('message.ERROR.PERMISSION_MISSING_PERMISSIONS'));

    expect($order->fresh()->status)->toBe('pending');
});

it('classifies flow-input failures as missing, unknown or invalid', function () {
    ordtrbActing(['update-order-status', 'change-order-status.processing', 'change-order-status.packed']);
    $order = ordtrbOrder();
    $flow = OrderFlow::query()->find($order->flow_id);

    FlowInput::create([
        'flow_id' => $flow->id,
        'key' => 'customs_reference',
        'label' => ['en' => 'Customs reference'],
        'type' => 'text',
        'required' => true,
        'required_at' => 'transition:processing',
        'sort_order' => 90,
        'is_active' => true,
    ]);
    FlowInput::create([
        'flow_id' => $flow->id,
        'key' => 'weight',
        'label' => ['en' => 'Weight'],
        'type' => 'number',
        'required' => false,
        'required_at' => 'checkout',
        'sort_order' => 91,
        'is_active' => true,
    ]);

    $missing = $this->patchJson('/api/v1/admin/orders/status', [
        'order_ids' => [$order->id],
        'status' => 'processing',
    ])->assertOk();

    $missing->assertJsonPath('data.results.0.error.code', 'missing_flow_input')
        ->assertJsonPath('data.results.0.error.details.errors.customs_reference.0', __('checkout.flow_input_required', ['key' => 'customs_reference']));

    $unknown = $this->patchJson('/api/v1/admin/orders/status', [
        'order_ids' => [$order->id],
        'status' => 'processing',
        'flow_values' => ['nope' => 'x'],
    ])->assertOk();

    $unknown->assertJsonPath('data.results.0.error.code', 'unknown_flow_input');

    $invalid = $this->patchJson('/api/v1/admin/orders/status', [
        'order_ids' => [$order->id],
        'status' => 'processing',
        'flow_values' => ['customs_reference' => 'REF-1', 'weight' => 'heavy'],
    ])->assertOk();

    $invalid->assertJsonPath('data.results.0.error.code', 'invalid_flow_input');
});

it('merges per-order flow values over the common ones', function () {
    ordtrbActing(['update-order-status', 'change-order-status.processing']);
    $withValues = ordtrbOrder();
    $withoutValues = ordtrbOrder();

    // Both orders resolve to the same seeded local flow, so the input is defined once.
    foreach ([$withValues] as $order) {
        $flow = OrderFlow::query()->find($order->flow_id);

        FlowInput::create([
            'flow_id' => $flow->id,
            'key' => 'customs_reference',
            'label' => ['en' => 'Customs reference'],
            'type' => 'text',
            'required' => true,
            'required_at' => 'transition:processing',
            'sort_order' => 95,
            'is_active' => true,
        ]);
    }

    $response = $this->patchJson('/api/v1/admin/orders/status', [
        'order_ids' => [$withValues->id, $withoutValues->id],
        'status' => 'processing',
        'flow_values_by_order' => [
            (string) $withValues->id => ['customs_reference' => 'REF-PER-ORDER'],
        ],
    ])->assertOk();

    $response->assertJsonPath('data.summary.succeeded', 1)
        ->assertJsonPath('data.summary.failed', 1)
        ->assertJsonPath('data.results.0.success', true)
        ->assertJsonPath('data.results.1.error.code', 'missing_flow_input');

    expect($withValues->fresh()->customs_reference)->toBe('REF-PER-ORDER')
        ->and($withoutValues->fresh()->status)->toBe('pending');
});

it('rejects malformed batch requests', function () {
    ordtrbActing(['update-order-status']);
    $order = ordtrbOrder();

    $this->patchJson('/api/v1/admin/orders/status', [
        'order_ids' => range(1, 51),
        'status' => 'processing',
    ])->assertStatus(422);

    $this->patchJson('/api/v1/admin/orders/status', [
        'order_ids' => [$order->id],
        'status' => 'not_a_status',
    ])->assertStatus(422);

    $this->patchJson('/api/v1/admin/orders/status', [
        'order_ids' => [$order->id],
        'status' => 'processing',
        'flow_values_by_order' => ['12345' => ['customs_reference' => 'x']],
    ])->assertStatus(422)
        ->assertJsonPath('errors.flow_values_by_order.0', __('checkout.flow_values_unknown_order', ['id' => '12345']));
});

it('answers the single-order endpoint with the transition payload', function () {
    ordtrbActing(['update-order-status', 'change-order-status.processing']);
    $order = ordtrbOrder();

    $this->patchJson("/api/v1/admin/orders/{$order->id}/status", ['status' => 'processing'])
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('message', __('message.MESSAGE.ORDER_STATUS_UPDATED_SUCCESSFULLY'))
        ->assertJsonPath('data.order_id', $order->id)
        ->assertJsonPath('data.status', 'processing')
        ->assertJsonPath('data.current_status.code', 'processing');
});

it('maps single-order failures to the legacy status codes', function () {
    ordtrbActing(['update-order-status']);

    $this->patchJson('/api/v1/admin/orders/999999/status', ['status' => 'processing'])
        ->assertNotFound();

    $order = ordtrbOrder();

    $this->patchJson("/api/v1/admin/orders/{$order->id}/status", ['status' => 'processing'])
        ->assertForbidden();

    // The granular permission row must exist: an unknown target permission reads as "not permitted" (403),
    // exactly as the legacy gate did.
    Sanctum::actingAs(
        ordtrbUser(['update-order-status', 'change-order-status.processing', 'change-order-status.shipped']),
        ['*'],
        'sanctum'
    );

    $this->patchJson("/api/v1/admin/orders/{$order->id}/status", ['status' => 'shipped'])
        ->assertStatus(422)
        ->assertJsonPath('message', __('checkout.invalid_flow_transition', ['from' => 'pending', 'to' => 'shipped']));
});
