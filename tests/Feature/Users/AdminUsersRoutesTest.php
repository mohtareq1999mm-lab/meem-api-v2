<?php

use App\Enums\Permission as P;
use App\Enums\Role as R;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\Users\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function admin(array $permissions = [], ?string $role = null): User
{
    $user = User::factory()->create(['type' => 'admin']);
    foreach ($permissions as $p) {
        Permission::findOrCreate($p, 'api');
        $user->givePermissionTo($p);
    }
    if ($role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'api'], ['display_name' => $role]);
        $user->assignRole($role);
    }
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function newAdminPayload(array $over = []): array
{
    return $over + [
        'name' => 'New Admin', 'email' => 'new.admin@example.com',
        'password' => 'secret1', 'password_confirmation' => 'secret1',
        'phone_number' => '01000000001',
    ];
}

// ---- auth matrix: every route 401 without token, 403 without its permission ----

it('rejects every admin-users and block route without a token', function () {
    $this->postJson('/api/v1/admin-users/add', [])->assertUnauthorized();
    $this->putJson('/api/v1/admin-users/update-activation', [])->assertUnauthorized();
    $this->deleteJson('/api/v1/admin-users/delete/1')->assertUnauthorized();
    $this->putJson('/api/v1/admin-users/restore/1')->assertUnauthorized();
    $this->getJson('/api/v1/admin-users/trashed')->assertUnauthorized();
    $this->deleteJson('/api/v1/admin-users/delete-forever/1')->assertUnauthorized();
    $this->patchJson('/api/v1/users/block-user')->assertUnauthorized();
    $this->patchJson('/api/v1/users/unblock-user')->assertUnauthorized();
});

it('rejects every admin-users route without the matching permission', function () {
    admin();

    $this->postJson('/api/v1/admin-users/add', newAdminPayload())->assertForbidden();
    $this->putJson('/api/v1/admin-users/update-activation', ['user_id' => 1])->assertForbidden();
    $this->deleteJson('/api/v1/admin-users/delete/1')->assertForbidden();
    $this->putJson('/api/v1/admin-users/restore/1')->assertForbidden();
    $this->getJson('/api/v1/admin-users/trashed')->assertForbidden();
    $this->deleteJson('/api/v1/admin-users/delete-forever/1')->assertForbidden();
    $this->patchJson('/api/v1/users/block-user', ['id' => 1])->assertForbidden();
    $this->patchJson('/api/v1/users/unblock-user', ['id' => 1])->assertForbidden();
});

// ---- POST admin-users/add ----

it('creates an admin with roles, inactive by default', function () {
    admin([P::CREATE_USER]);
    $role = Role::create(['name' => 'staff', 'display_name' => 'Staff', 'guard_name' => 'api']);

    $res = $this->postJson('/api/v1/admin-users/add', newAdminPayload(['roles' => [$role->id]]))->assertOk();

    $res->assertJsonPath('success', true)->assertJsonPath('data.type', 'admin')->assertJsonPath('data.is_active', 0);
    $user = User::where('email', 'new.admin@example.com')->first();
    expect($user->hasRole('staff'))->toBeTrue()->and($user->email_verified_at)->not->toBeNull();
});

it('creates an admin with is_active true and ignores unknown flags', function () {
    admin([P::CREATE_USER]);

    $this->postJson('/api/v1/admin-users/add', newAdminPayload(['is_active' => 1, 'roles' => []]))
        ->assertOk()->assertJsonPath('data.is_active', 1);
});

it('validates admin creation', function (array $over, string $field) {
    admin([P::CREATE_USER]);
    User::factory()->create(['email' => 'taken@example.com', 'phone_number' => '01999999999']);

    $payload = newAdminPayload($over);
    foreach ($over as $k => $v) {
        if ($v === null) {
            unset($payload[$k]);
        }
    }
    $this->postJson('/api/v1/admin-users/add', $payload)->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([
    'no name' => [['name' => null], 'name'],
    'no email' => [['email' => null], 'email'],
    'bad email' => [['email' => 'nope'], 'email'],
    'dup email' => [['email' => 'taken@example.com'], 'email'],
    'no password' => [['password' => null, 'password_confirmation' => null], 'password'],
    'short password' => [['password' => 'abc', 'password_confirmation' => 'abc'], 'password'],
    'no confirmation' => [['password_confirmation' => null], 'password'],
    'mismatch' => [['password_confirmation' => 'other1'], 'password'],
    'no phone' => [['phone_number' => null], 'phone_number'],
    'dup phone' => [['phone_number' => '01999999999'], 'phone_number'],
    'bad is_active' => [['is_active' => 5], 'is_active'],
    'missing role' => [['roles' => [9999]], 'roles.0'],
]);

// ---- PUT admin-users/update-activation ----

it('toggles activation and validates user_id', function () {
    admin([P::EDIT_USER]);
    $target = User::factory()->create(['is_active' => true]);

    $this->putJson('/api/v1/admin-users/update-activation', ['user_id' => $target->id])->assertOk();
    expect($target->fresh()->is_active)->toEqual(0);
    $this->putJson('/api/v1/admin-users/update-activation', ['user_id' => $target->id])->assertOk();
    expect($target->fresh()->is_active)->toEqual(1);
    $this->putJson('/api/v1/admin-users/update-activation', [])->assertUnprocessable();
    $this->putJson('/api/v1/admin-users/update-activation', ['user_id' => 99999])->assertUnprocessable();
});

it('refuses to toggle a super admin who is self (400)', function () {
    $me = admin([P::EDIT_USER], R::SUPER_ADMIN);

    $this->putJson('/api/v1/admin-users/update-activation', ['user_id' => $me->id])->assertStatus(400)->assertJsonPath('success', false);
});

it('keeps the legacy dead check: an inactive super admin can still be toggled, because is_active is int 0 and the guard compares === false', function () {
    admin([P::EDIT_USER], R::SUPER_ADMIN);
    $inactive = User::factory()->create(['is_active' => false]);
    $inactive->assignRole(R::SUPER_ADMIN);

    $this->putJson('/api/v1/admin-users/update-activation', ['user_id' => $inactive->id])->assertOk();
    expect($inactive->fresh()->is_active)->toEqual(1);
});

// ---- DELETE admin-users/delete/{id} ----

it('soft deletes a user, revoking tokens; refuses super admin and self; 404 when missing', function () {
    $me = admin([P::DELETE_USER]);
    $target = User::factory()->create();
    $target->createToken('t');
    $boss = User::factory()->create();
    Role::firstOrCreate(['name' => R::SUPER_ADMIN, 'guard_name' => 'api'], ['display_name' => 'x']);
    $boss->assignRole(R::SUPER_ADMIN);

    $this->deleteJson("/api/v1/admin-users/delete/{$target->id}")->assertOk();
    expect(User::find($target->id))->toBeNull()->and($target->tokens()->count())->toBe(0);
    $this->deleteJson("/api/v1/admin-users/delete/{$boss->id}")->assertStatus(400)->assertJsonPath('success', false);
    $this->deleteJson("/api/v1/admin-users/delete/{$me->id}")->assertStatus(400);
    $this->deleteJson('/api/v1/admin-users/delete/99999')->assertNotFound();
});

// ---- PUT restore, GET trashed, DELETE delete-forever ----

it('restores a trashed user, 400 when not trashed, 404 when missing', function () {
    admin([P::RESTORE_USER]);
    $gone = User::factory()->create();
    $gone->delete();
    $live = User::factory()->create();

    $this->putJson("/api/v1/admin-users/restore/{$gone->id}")->assertOk();
    expect(User::find($gone->id))->not->toBeNull();
    $this->putJson("/api/v1/admin-users/restore/{$live->id}")->assertStatus(400);
    $this->putJson('/api/v1/admin-users/restore/99999')->assertNotFound();
});

it('lists trashed users with meta-derived pagination keys', function () {
    admin([P::VIEW_USERS]);
    User::factory()->count(2)->create()->each->delete();

    $res = $this->getJson('/api/v1/admin-users/trashed?limit=1')->assertOk();

    expect(array_keys($res->json('data')))->toBe([
        'data', 'page', 'current_page', 'from', 'to', 'last_page', 'path', 'per_page',
        'total', 'next_page_url', 'prev_page_url', 'last_page_url', 'first_page_url',
    ])->and($res->json('data.total'))->toBe(2)
        ->and($res->json('data.per_page'))->toBe(1)
        ->and($res->json('data.data'))->toHaveCount(1);
});

it('force deletes including trashed; refuses super admin and self; 404 when missing', function () {
    $me = admin([P::DELETE_USER]);
    $gone = User::factory()->create();
    $gone->delete();

    $this->deleteJson("/api/v1/admin-users/delete-forever/{$gone->id}")->assertOk();
    expect(User::withTrashed()->find($gone->id))->toBeNull();
    $this->deleteJson("/api/v1/admin-users/delete-forever/{$me->id}")->assertStatus(400);
    $this->deleteJson('/api/v1/admin-users/delete-forever/99999')->assertNotFound();
});

// ---- PATCH users/block-user, unblock-user ----

it('blocks a user (tokens revoked) and unblocks; not self; route is not captured by users/{user}', function () {
    $me = admin([P::BAN_USER, P::ACTIVATE_USER]);
    $target = User::factory()->create(['is_active' => true]);
    $target->createToken('t');

    $this->patchJson('/api/v1/users/block-user', ['id' => $target->id])->assertOk();
    expect($target->fresh()->is_active)->toEqual(0)->and($target->tokens()->count())->toBe(0);
    $this->patchJson('/api/v1/users/unblock-user', ['id' => $target->id])->assertOk();
    expect($target->fresh()->is_active)->toEqual(1);
    $this->patchJson('/api/v1/users/block-user', ['id' => $me->id])->assertForbidden();
    $this->patchJson('/api/v1/users/unblock-user', ['id' => $me->id])->assertForbidden();
    $this->patchJson('/api/v1/users/block-user', ['id' => 99999])->assertNotFound();
});
