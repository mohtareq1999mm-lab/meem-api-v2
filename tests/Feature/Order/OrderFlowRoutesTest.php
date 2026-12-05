<?php

// B8b: order statuses catalog, order flows, flow inputs and public flow discovery
// (legacy Rest/Routes.php 550-566, routes/api.php 141/144).

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\Order\Models\FlowInput;
use Modules\Order\Models\OrderFlow;
use Modules\Order\Models\OrderStatus;
use Modules\Users\Models\User;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

const OFL_ALL = [
    'order-statuses.index', 'order-statuses.show', 'order-statuses.update',
    'order-flows.index', 'order-flows.create', 'order-flows.show', 'order-flows.update',
    'order-flows.inputs.index', 'order-flows.inputs.create',
    'order-flow-inputs.update', 'order-flow-inputs.delete',
];

function oflAdmin(array $permissions = OFL_ALL): User
{
    $user = User::factory()->create(['type' => 'admin']);
    foreach ($permissions as $p) {
        Permission::findOrCreate($p, 'api');
        $user->givePermissionTo($p);
    }
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function oflStatusId(string $code): int
{
    return (int) OrderStatus::where('code', $code)->value('id');
}

it('publishes every active flow as a sanitized guest-safe definition', function () {
    $response = $this->getJson('/api/v1/general/order-flows/available')->assertOk();

    $response->assertJsonPath('message', __('message.MESSAGE.FLOW_DEFINITIONS_RETRIEVED'));

    $flows = $response->json('data.flows');
    expect($flows)->toHaveCount(2)
        ->and($flows[0]['code'])->toBe('local')
        ->and($flows[0]['name'])->toBe(['en' => 'Local Flow', 'ar' => null])
        ->and($flows[0]['statuses'][0]['code'])->toBe('pending')
        ->and($flows[1]['code'])->toBe('international');

    // Sanitized contract: no internal ids or admin flags.
    expect($flows[0])->not->toHaveKey('id')
        ->and($flows[0])->not->toHaveKey('is_active')
        ->and($flows[0])->not->toHaveKey('is_default');
});

it('resolves the default flow for a shipping type and fails closed on unknown types', function () {
    $this->getJson('/api/v1/general/order-flows/by-shipping-type/local')
        ->assertOk()
        ->assertJsonPath('data.code', 'local')
        ->assertJsonPath('message', __('message.MESSAGE.FLOW_DEFINITION_RETRIEVED'));

    $this->getJson('/api/v1/general/order-flows/by-shipping-type/moon')
        ->assertStatus(422)
        ->assertJsonPath('message', __('checkout.shipping_type_unsupported'))
        ->assertJsonPath('success', false);
});

it('rejects the admin flow routes without a token or permission', function () {
    $this->getJson('/api/v1/admin/order-statuses')->assertUnauthorized();
    $this->getJson('/api/v1/admin/order-flows')->assertUnauthorized();

    oflAdmin(['order-statuses.index']);
    $this->getJson('/api/v1/admin/order-statuses')->assertOk();
    $this->getJson('/api/v1/admin/order-flows')->assertForbidden();
});

it('lists, filters and shows the status catalog', function () {
    oflAdmin();

    $response = $this->getJson('/api/v1/admin/order-statuses')->assertOk();
    expect($response->json('data.meta.total'))->toBe(22)
        ->and($response->json('data.data.0.code'))->toBe('pending')
        ->and($response->json('data.data.0.name'))->toBe(['en' => 'Pending', 'ar' => null]);

    $filtered = $this->getJson('/api/v1/admin/order-statuses?search=customs')->assertOk();
    expect($filtered->json('data.meta.total'))->toBe(3);

    $this->getJson('/api/v1/admin/order-statuses?is_active=false')->assertOk()
        ->assertJsonPath('data.meta.total', 0);

    $this->getJson('/api/v1/admin/order-statuses/'.oflStatusId('pending'))
        ->assertOk()
        ->assertJsonPath('data.code', 'pending')
        ->assertJsonPath('message', __('message.MESSAGE.STATUS_RETRIEVED'));
});

it('updates a status name from a plain string and can deactivate it while no orders exist', function () {
    oflAdmin();
    $id = oflStatusId('packed');

    $this->putJson("/api/v1/admin/order-statuses/{$id}", ['name' => 'Packed v2'])
        ->assertOk()
        ->assertJsonPath('data.name.en', 'Packed v2')
        ->assertJsonPath('message', __('message.MESSAGE.STATUS_UPDATED'));

    $this->putJson("/api/v1/admin/order-statuses/{$id}", ['is_active' => false])
        ->assertOk()
        ->assertJsonPath('data.is_active', false);
});

it('lists flows and creates a custom flow with ordered statuses', function () {
    oflAdmin();

    $this->getJson('/api/v1/admin/order-flows')->assertOk()
        ->assertJsonPath('data.meta.total', 2)
        ->assertJsonPath('message', __('message.MESSAGE.FLOWS_RETRIEVED'));

    $response = $this->postJson('/api/v1/admin/order-flows', [
        'code' => 'express',
        'name' => ['en' => 'Express', 'ar' => 'سريع'],
        'shipping_type' => 'local',
        'status_ids' => [oflStatusId('pending'), oflStatusId('processing'), oflStatusId('delivered')],
    ]);

    $response->assertCreated()
        ->assertJsonPath('message', __('message.MESSAGE.FLOW_CREATED'))
        ->assertJsonPath('data.code', 'express')
        ->assertJsonPath('data.name.ar', 'سريع');

    $statuses = $response->json('data.statuses');
    expect(array_column($statuses, 'code'))->toBe(['pending', 'processing', 'delivered'])
        ->and(array_column($statuses, 'sort_order'))->toBe([1, 2, 3]);

    $this->getJson('/api/v1/admin/order-flows/'.$response->json('data.id'))
        ->assertOk()
        ->assertJsonPath('data.code', 'express')
        ->assertJsonPath('message', __('message.MESSAGE.FLOW_RETRIEVED'));
});

it('validates flow creation input', function () {
    oflAdmin();

    $this->postJson('/api/v1/admin/order-flows', [
        'code' => 'local',
        'name' => ['en' => 'Dup'],
        'shipping_type' => 'local',
        'status_ids' => [oflStatusId('pending')],
    ])->assertStatus(422)->assertJsonValidationErrors('code');

    $this->postJson('/api/v1/admin/order-flows', [
        'code' => 'moon-flow',
        'name' => ['en' => 'Moon'],
        'shipping_type' => 'moon',
        'status_ids' => [oflStatusId('pending')],
    ])->assertStatus(422)->assertJsonValidationErrors('shipping_type');

    $this->postJson('/api/v1/admin/order-flows', [
        'code' => 'ghost-flow',
        'name' => ['en' => 'Ghost'],
        'shipping_type' => 'local',
        'status_ids' => [999999],
    ])->assertStatus(422)->assertJsonValidationErrors('status_ids.0');
});

it('refuses to deactivate the last active flow of a shipping type', function () {
    oflAdmin();
    $local = OrderFlow::where('code', 'local')->first();

    $this->putJson("/api/v1/admin/order-flows/{$local->id}", ['is_active' => false])
        ->assertStatus(422)
        ->assertJsonPath('message', __('checkout.flow_deactivate_last_active'));

    expect($local->fresh()->is_active)->toBeTrue();
});

it('keeps exactly one default flow per shipping type', function () {
    oflAdmin();
    $local = OrderFlow::where('code', 'local')->first();

    $response = $this->postJson('/api/v1/admin/order-flows', [
        'code' => 'local-alt',
        'name' => ['en' => 'Local alt'],
        'shipping_type' => 'local',
        'is_default' => true,
        'status_ids' => [oflStatusId('pending'), oflStatusId('delivered')],
    ])->assertCreated();

    expect($local->fresh()->is_default)->toBeFalse()
        ->and((bool) $response->json('data.is_default'))->toBeTrue();
});

it('bulk-creates flow inputs with deterministic ordering and rejects duplicates', function () {
    oflAdmin();
    $local = OrderFlow::where('code', 'local')->first();

    $response = $this->postJson("/api/v1/admin/order-flows/{$local->id}/inputs", [
        'inputs' => [
            ['key' => 'national_id', 'label' => ['en' => 'National ID', 'ar' => 'الرقم القومي'], 'type' => 'text', 'required' => true],
            ['key' => 'notes', 'label' => ['en' => 'Notes'], 'type' => 'text'],
        ],
    ]);

    $response->assertCreated()->assertJsonPath('message', __('message.MESSAGE.FLOW_INPUT_CREATED'));

    $inputs = FlowInput::where('flow_id', $local->id)->orderBy('sort_order')->get();
    expect($inputs)->toHaveCount(2)
        ->and($inputs[0]->key)->toBe('national_id')
        ->and((int) $inputs[0]->sort_order)->toBe(1)
        ->and((int) $inputs[1]->sort_order)->toBe(2)
        ->and($inputs[1]->required_at)->toBe('checkout');

    $this->postJson("/api/v1/admin/order-flows/{$local->id}/inputs", [
        'inputs' => [
            ['key' => 'national_id', 'label' => ['en' => 'Dup'], 'type' => 'text'],
        ],
    ])->assertStatus(422);

    $this->postJson("/api/v1/admin/order-flows/{$local->id}/inputs", [
        'inputs' => [
            ['key' => 'a_one', 'label' => ['en' => 'A'], 'type' => 'text'],
            ['key' => 'a_one', 'label' => ['en' => 'B'], 'type' => 'text'],
        ],
    ])->assertStatus(422);

    expect(FlowInput::where('flow_id', $local->id)->count())->toBe(2);
});

it('lists, updates and deletes flow inputs and keeps the key immutable', function () {
    oflAdmin();
    $local = OrderFlow::where('code', 'local')->first();
    $input = FlowInput::create([
        'flow_id' => $local->id,
        'key' => 'zone',
        'label' => ['en' => 'Zone'],
        'type' => 'text',
        'required' => false,
        'required_at' => 'checkout',
        'sort_order' => 1,
    ]);

    $this->getJson("/api/v1/admin/order-flows/{$local->id}/inputs")->assertOk()
        ->assertJsonPath('message', __('message.MESSAGE.FLOW_INPUTS_RETRIEVED'))
        ->assertJsonPath('data.0.key', 'zone');

    $this->putJson("/api/v1/admin/order-flow-inputs/{$input->id}", ['key' => 'zone2'])
        ->assertStatus(422)
        ->assertJsonPath('message', __('checkout.flow_input_key_immutable'));

    $this->putJson("/api/v1/admin/order-flow-inputs/{$input->id}", ['label' => ['en' => 'Zone v2', 'ar' => 'منطقة']])
        ->assertOk()
        ->assertJsonPath('message', __('message.MESSAGE.FLOW_INPUT_UPDATED'))
        ->assertJsonPath('data.label.ar', 'منطقة');

    $this->deleteJson("/api/v1/admin/order-flow-inputs/{$input->id}")
        ->assertOk()
        ->assertJsonPath('message', __('message.MESSAGE.FLOW_INPUT_DELETED'));

    expect(FlowInput::count())->toBe(0);
});

it('shows the flow inputs on the flow detail payload', function () {
    oflAdmin();
    $local = OrderFlow::where('code', 'local')->first();
    FlowInput::create([
        'flow_id' => $local->id,
        'key' => 'code',
        'label' => ['en' => 'Code'],
        'type' => 'text',
        'required' => true,
        'required_at' => 'checkout',
        'sort_order' => 1,
    ]);

    $this->getJson("/api/v1/admin/order-flows/{$local->id}")
        ->assertOk()
        ->assertJsonPath('data.inputs.0.key', 'code');
});
