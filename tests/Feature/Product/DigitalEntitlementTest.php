<?php

// K6e: admin digital-entitlement management ported from legacy
// packages/marvel/src/Http/Controllers/DigitalEntitlementController.php,
// App\Services\Digital\DigitalEntitlementService, DigitalFulfillmentService::revoke,
// DigitalEntitlementLimitRequest, DigitalEntitlementResource and Rest/Routes.php lines 291-296
// (docs/specs/catalog/tickets/K6e-digital-entitlements.md).

use App\Enums\Permission as P;
use App\Models\DigitalEntitlement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\Users\Models\User;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function entitlementAdmin(array $permissions = []): User
{
    $user = User::factory()->create(['type' => 'admin']);
    foreach ($permissions as $p) {
        Permission::findOrCreate($p, 'api');
        $user->givePermissionTo($p);
    }
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function entitlementAccess(): array
{
    return [P::MANAGE_DIGITAL_ACCESS, P::VIEW_ORDERS];
}

function entitlementRow(array $overrides = []): DigitalEntitlement
{
    static $n = 0;
    $n++;

    return DigitalEntitlement::create(array_merge([
        'order_id' => 1000 + $n,
        'order_product_id' => 5000 + $n,
        'user_id' => User::factory()->create()->id,
        'status' => DigitalEntitlement::STATUS_DELIVERED,
        'delivered_at' => now()->subDay(),
        'download_count' => 2,
    ], $overrides));
}

it('guards the entitlement routes with authentication and permissions', function () {
    $row = entitlementRow();

    $this->getJson('/api/v1/digital-entitlements')->assertUnauthorized();
    $this->getJson("/api/v1/digital-entitlements/{$row->uuid}")->assertUnauthorized();
    $this->patchJson("/api/v1/digital-entitlements/{$row->uuid}/limit", ['limit' => 2])->assertUnauthorized();
    $this->postJson("/api/v1/digital-entitlements/{$row->uuid}/revoke")->assertUnauthorized();
    $this->postJson("/api/v1/digital-entitlements/{$row->uuid}/restore")->assertUnauthorized();

    entitlementAdmin();

    $this->getJson('/api/v1/digital-entitlements')->assertForbidden();
    $this->getJson("/api/v1/digital-entitlements/{$row->uuid}")->assertForbidden();
    $this->patchJson("/api/v1/digital-entitlements/{$row->uuid}/limit", ['limit' => 2])->assertForbidden();
    $this->postJson("/api/v1/digital-entitlements/{$row->uuid}/revoke")->assertForbidden();
    $this->postJson("/api/v1/digital-entitlements/{$row->uuid}/restore")->assertForbidden();

    // Legacy quirk pinned: index/show are also gated on view-orders by the controller constructor,
    // so manage-digital-access alone cannot read the list.
    entitlementAdmin([P::MANAGE_DIGITAL_ACCESS]);
    $this->getJson('/api/v1/digital-entitlements')->assertForbidden();
    $this->getJson("/api/v1/digital-entitlements/{$row->uuid}")->assertForbidden();
    $this->patchJson("/api/v1/digital-entitlements/{$row->uuid}/limit", ['limit' => 2])->assertOk();
});

it('paginates entitlements with the legacy meta envelope', function () {
    entitlementAdmin(entitlementAccess());
    $first = entitlementRow();
    $second = entitlementRow();

    $this->getJson('/api/v1/digital-entitlements?per_page=1')
        ->assertOk()
        ->assertJsonPath('data.meta.current_page', 1)
        ->assertJsonPath('data.meta.last_page', 2)
        ->assertJsonPath('data.meta.per_page', 1)
        ->assertJsonPath('data.meta.total', 2)
        ->assertJsonPath('data.data.0.uuid', $second->uuid)
        ->assertJsonCount(1, 'data.data');

    expect($first->uuid)->not->toBe($second->uuid);
});

it('filters entitlements by uuid, status, order, user and pins the legacy search quirk', function () {
    entitlementAdmin(entitlementAccess());
    $target = entitlementRow([
        'status' => DigitalEntitlement::STATUS_REVOKED,
        'revoked_at' => now(),
        'uuid' => '11111111-1111-1111-1111-111111111111',
    ]);
    entitlementRow(['uuid' => '22222222-2222-2222-2222-222222222222']);

    $this->getJson("/api/v1/digital-entitlements?uuid={$target->uuid}")
        ->assertOk()->assertJsonCount(1, 'data.data')
        ->assertJsonPath('data.data.0.uuid', $target->uuid);

    $this->getJson('/api/v1/digital-entitlements?status=revoked')
        ->assertOk()->assertJsonCount(1, 'data.data');

    $this->getJson("/api/v1/digital-entitlements?order_id={$target->order_id}")
        ->assertOk()->assertJsonCount(1, 'data.data');

    $this->getJson("/api/v1/digital-entitlements?user_id={$target->user_id}")
        ->assertOk()->assertJsonCount(1, 'data.data');

    // Legacy quirk kept: the search closure is handed the boolean `when` condition instead of the
    // term, so the LIKE pattern is always "%1%" and the typed term is ignored.
    $this->getJson('/api/v1/digital-entitlements?search=nothing-matches-this')
        ->assertOk()->assertJsonCount(1, 'data.data')
        ->assertJsonPath('data.data.0.uuid', $target->uuid);
});

it('shows one entitlement with its user and hides the order product block', function () {
    entitlementAdmin(entitlementAccess());
    $row = entitlementRow();

    $this->getJson("/api/v1/digital-entitlements/{$row->uuid}")
        ->assertOk()
        ->assertJsonPath('data.uuid', $row->uuid)
        ->assertJsonPath('data.status', 'delivered')
        ->assertJsonPath('data.download_limit', 5)
        ->assertJsonPath('data.unlimited', false)
        ->assertJsonPath('data.download_count', 2)
        ->assertJsonPath('data.order_id', $row->order_id)
        ->assertJsonPath('data.order_product_id', $row->order_product_id)
        ->assertJsonPath('data.user.id', $row->user_id)
        ->assertJsonMissingPath('data.product');

    $this->getJson('/api/v1/digital-entitlements/'.fake()->uuid())->assertNotFound();
    $this->getJson('/api/v1/digital-entitlements/not-a-uuid')->assertNotFound();
});

it('sets the download limit and maps the unlimited sentinel', function () {
    entitlementAdmin(entitlementAccess());
    $row = entitlementRow(['download_limit' => 7]);

    $this->patchJson("/api/v1/digital-entitlements/{$row->uuid}/limit", ['limit' => 3])
        ->assertOk()
        ->assertJsonPath('data.previous_limit', 7)
        ->assertJsonPath('data.download_limit', 3)
        ->assertJsonPath('data.unlimited', false);

    expect($row->fresh()->download_limit)->toBe(3);

    $this->patchJson("/api/v1/digital-entitlements/{$row->uuid}/limit", ['limit' => 0])
        ->assertOk()
        ->assertJsonPath('data.previous_limit', 3)
        ->assertJsonPath('data.download_limit', 0)
        ->assertJsonPath('data.unlimited', true);

    // Omitting the key also means unlimited.
    $this->patchJson("/api/v1/digital-entitlements/{$row->uuid}/limit", [])
        ->assertOk()
        ->assertJsonPath('data.download_limit', 0)
        ->assertJsonPath('data.unlimited', true);

    expect($row->fresh()->download_limit)->toBe(0);

    $this->patchJson("/api/v1/digital-entitlements/{$row->uuid}/limit", ['limit' => -1])
        ->assertStatus(422);
});

it('revokes and restores an entitlement idempotently', function () {
    entitlementAdmin(entitlementAccess());
    $row = entitlementRow();

    $this->postJson("/api/v1/digital-entitlements/{$row->uuid}/revoke")
        ->assertOk()
        ->assertJsonPath('data.status', 'revoked');

    $row->refresh();
    expect($row->status)->toBe('revoked')
        ->and($row->revoked_at)->not->toBeNull();
    $revokedAt = $row->revoked_at->toIso8601String();

    // Idempotent: a second revoke keeps the original timestamp.
    $this->postJson("/api/v1/digital-entitlements/{$row->uuid}/revoke")->assertOk();
    expect($row->fresh()->revoked_at->toIso8601String())->toBe($revokedAt);

    $this->postJson("/api/v1/digital-entitlements/{$row->uuid}/restore")
        ->assertOk()
        ->assertJsonPath('data.status', 'delivered')
        ->assertJsonPath('data.revoked_at', null);

    expect($row->fresh()->revoked_at)->toBeNull();

    // Restoring a delivered row is a no-op.
    $this->postJson("/api/v1/digital-entitlements/{$row->uuid}/restore")
        ->assertOk()
        ->assertJsonPath('data.status', 'delivered');
});

it('audits limit changes, revokes and restores under the digital-entitlements log', function () {
    $actor = entitlementAdmin(entitlementAccess());
    $row = entitlementRow();

    $this->patchJson("/api/v1/digital-entitlements/{$row->uuid}/limit", ['limit' => 4])->assertOk();
    $this->postJson("/api/v1/digital-entitlements/{$row->uuid}/revoke")->assertOk();
    $this->postJson("/api/v1/digital-entitlements/{$row->uuid}/restore")->assertOk();

    $activities = Activity::query()->where('log_name', 'digital-entitlements')->orderBy('id')->get();

    expect($activities)->toHaveCount(3)
        ->and($activities->pluck('event')->all())->toBe([
            'digital.entitlement.limit_changed',
            'digital.entitlement.revoked',
            'digital.entitlement.restored',
        ])
        ->and($activities->pluck('subject_id')->unique()->all())->toBe([$row->id])
        ->and($activities->pluck('causer_id')->unique()->all())->toBe([$actor->id]);

    // Legacy quirk kept: the dotted event name does not match the activity.digital_entitlement_*
    // translation keys, so the description stays the raw translation key.
    expect($activities->first()->description)->toBe('activity.digital.entitlement.limit_changed');
});
