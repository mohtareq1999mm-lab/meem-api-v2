<?php

// B9b: warehouse workflow (legacy Rest/Routes.php 614-623).

use App\Models\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Modules\Users\Models\User;
use Modules\Warehouse\Models\WarehouseWorkflowVersion;
use Modules\Warehouse\Services\WarehouseWorkflowService;
use Modules\Warehouse\Services\WarehouseWorkflowSwitchService;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function wwfAdmin(array $permissions = ['warehouse-workflow.show', 'warehouse-workflow.history', 'warehouse-workflow.publish', 'view-settings', 'update-settings']): User
{
    $user = User::factory()->create(['type' => 'admin']);
    foreach ($permissions as $p) {
        Permission::findOrCreate($p, 'api');
        $user->givePermissionTo($p);
    }
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function wwfSettings(array $options = []): Settings
{
    return Settings::create([
        'site_name' => ['en' => 'Meem', 'ar' => 'ميم'],
        'site_desc' => ['en' => 'Shop', 'ar' => 'متجر'],
        'site_email' => 'hello@meem.test',
        'options' => $options,
    ]);
}

it('requires a token and each route permission', function () {
    $this->getJson('/api/v1/admin/warehouse-workflow')->assertUnauthorized();
    wwfAdmin([]);
    $this->getJson('/api/v1/admin/warehouse-workflow')->assertForbidden();
    $this->getJson('/api/v1/admin/warehouse-workflow/history')->assertForbidden();
    $this->postJson('/api/v1/admin/warehouse-workflow/publish', [])->assertForbidden();
    $this->getJson('/api/v1/admin/warehouse-workflow/status')->assertForbidden();
    $this->putJson('/api/v1/admin/warehouse-workflow/status', ['workflow_enabled' => true])->assertForbidden();
});

it('shows legacy defaults before anything is published', function () {
    wwfAdmin();

    $this->getJson('/api/v1/admin/warehouse-workflow')
        ->assertOk()
        ->assertJsonPath('data.legacy', true)
        ->assertJsonPath('data.current', null)
        ->assertJsonPath('data.defaults.shipping_enabled', true);
});

it('publishes append-only versions and serves the latest as current', function () {
    $user = wwfAdmin();

    $this->postJson('/api/v1/admin/warehouse-workflow/publish', ['shipping_enabled' => false, 'notes' => 'no shipping yet'])
        ->assertCreated()
        ->assertJsonPath('data.shipping_enabled', false)
        ->assertJsonPath('data.created_by', $user->id)
        ->assertJsonPath('data.order_received_enabled', true);
    $this->postJson('/api/v1/admin/warehouse-workflow/publish', [])->assertCreated();

    $this->getJson('/api/v1/admin/warehouse-workflow')->assertOk()->assertJsonPath('data.version', 2)->assertJsonPath('data.shipping_enabled', true);

    $history = $this->getJson('/api/v1/admin/warehouse-workflow/history?per_page=1')->assertOk();
    expect(WarehouseWorkflowVersion::count())->toBe(2);
    expect($history->json('data.data.0.id') ?? $history->json('data.0.id'))->toBe(2);
});

it('rejects unsupported publish combinations', function () {
    wwfAdmin();

    $this->postJson('/api/v1/admin/warehouse-workflow/publish', ['order_received_enabled' => false])
        ->assertStatus(422)->assertJsonPath('message', __('wms.workflow.order_received_mandatory'));
    $this->postJson('/api/v1/admin/warehouse-workflow/publish', ['picking_enabled' => false])
        ->assertStatus(422)->assertJsonPath('message', __('wms.workflow.picking_cannot_be_disabled'));
    $this->postJson('/api/v1/admin/warehouse-workflow/publish', ['packing_enabled' => false])
        ->assertStatus(422)->assertJsonPath('message', __('wms.workflow.packing_cannot_be_disabled'));
    $this->postJson('/api/v1/admin/warehouse-workflow/publish', ['quality_check_enabled' => true])
        ->assertStatus(422)->assertJsonPath('message', __('wms.workflow.quality_check_not_supported'));
    $this->postJson('/api/v1/admin/warehouse-workflow/publish', ['shipping_enabled' => 'maybe'])->assertStatus(422);

    expect(WarehouseWorkflowVersion::count())->toBe(0);
});

it('keeps published versions immutable', function () {
    $version = WarehouseWorkflowVersion::create(['picking_enabled' => true, 'packing_enabled' => true, 'shipping_enabled' => true, 'order_received_enabled' => true]);

    expect(fn () => $version->update(['notes' => 'x']))->toThrow(RuntimeException::class);
    expect(fn () => $version->delete())->toThrow(RuntimeException::class);
});

it('gates shipments on the pinned version', function () {
    $service = new WarehouseWorkflowService;
    $off = WarehouseWorkflowVersion::create(['picking_enabled' => true, 'packing_enabled' => true, 'shipping_enabled' => false, 'order_received_enabled' => true]);

    expect($service->currentOrDefaults()['legacy'])->toBeFalse();
    expect($service->resolvePinnedVersionId())->toBe($off->id);
    // The fulfillments table is not ported yet: an unpinned fulfillment keeps the legacy default (shipping on).
    expect($service->isShippingEnabledForFulfillment((object) ['id' => 1]))->toBeTrue();
    // A pin that cannot be resolved fails closed, as in legacy.
    expect(fn () => $service->assertShipmentAllowedFor((object) ['id' => 1, 'warehouse_workflow_version_id' => $off->id]))->toThrow(RuntimeException::class);
});

it('reads and writes the runtime switch', function () {
    wwfAdmin();
    wwfSettings(['base_currency_code' => 'EGP']);

    $this->getJson('/api/v1/admin/warehouse-workflow/status')
        ->assertOk()
        ->assertJsonPath('data.effective_enabled', true)
        ->assertJsonPath('data.readable', true);

    $this->putJson('/api/v1/admin/warehouse-workflow/status', [])->assertStatus(422);
    $this->putJson('/api/v1/admin/warehouse-workflow/status', ['workflow_enabled' => false])
        ->assertOk()
        ->assertJsonPath('data.stored_enabled', false)
        ->assertJsonPath('data.effective_enabled', false);

    expect(Settings::first()->options)->toMatchArray(['base_currency_code' => 'EGP', 'warehouse' => ['workflow_enabled' => false]]);
    expect(fn () => app(WarehouseWorkflowSwitchService::class)->assertNewFulfillmentAllowed())->toThrow(RuntimeException::class, __('wms.workflow.switch_disabled'));
});

it('lets the deployment master override the admin toggle', function () {
    wwfSettings(['warehouse' => ['workflow_enabled' => true]]);
    Cache::forget(WarehouseWorkflowSwitchService::CACHE_KEY);
    config(['warehouse.workflow_enabled' => false]);

    $switch = app(WarehouseWorkflowSwitchService::class);
    expect($switch->isEnabled())->toBeFalse();
    expect($switch->describe())->toMatchArray(['config_enabled' => false, 'stored_enabled' => true, 'effective_enabled' => false]);
});

it('fails closed when the stored state is unreadable', function () {
    $switch = new class extends WarehouseWorkflowSwitchService
    {
        protected function fetchStoredState(): array
        {
            throw new RuntimeException('db down');
        }
    };
    Cache::forget(WarehouseWorkflowSwitchService::CACHE_KEY);

    expect($switch->isEnabled())->toBeFalse();
    expect(fn () => $switch->assertNewFulfillmentAllowed())->toThrow(RuntimeException::class, __('wms.workflow.switch_unreadable'));
    expect($switch->describe())->toMatchArray(['readable' => false, 'stored_enabled' => null, 'effective_enabled' => false]);
});
