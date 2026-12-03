<?php

use App\Enums\Permission as P;
use App\Enums\Role as R;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\Access\Models\Role;
use Modules\Users\Models\User;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function accessRole(string $name, array $display = ['en' => 'Staff']): Role
{
    $role = new Role;
    $role->name = $name;
    $role->setTranslations('display_name', $display);
    $role->guard_name = 'api';
    $role->save();

    return $role;
}

function accessAdmin(array $permissions = [], ?string $role = null): User
{
    $user = User::factory()->create(['type' => 'admin']);
    foreach ($permissions as $p) {
        Permission::findOrCreate($p, 'api');
        $user->givePermissionTo($p);
    }
    if ($role) {
        accessRole($role);
        $user->assignRole($role);
    }
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function accessSuperAdmin(): User
{
    return accessAdmin([], R::SUPER_ADMIN);
}

// ---- auth matrix ----

it('rejects every roles and permissions route without a token', function () {
    $this->getJson('/api/v1/roles')->assertUnauthorized();
    $this->getJson('/api/v1/roles/1')->assertUnauthorized();
    $this->postJson('/api/v1/roles', [])->assertUnauthorized();
    $this->putJson('/api/v1/roles/1', [])->assertUnauthorized();
    $this->deleteJson('/api/v1/roles/1')->assertUnauthorized();
    $this->patchJson('/api/v1/users/1/assign-role', [])->assertUnauthorized();
    $this->patchJson('/api/v1/users/1/remove-role', [])->assertUnauthorized();
    $this->getJson('/api/v1/permissions')->assertUnauthorized();
    $this->postJson('/api/v1/roles/1/permissions', [])->assertUnauthorized();
    $this->postJson('/api/v1/users/1/permissions', [])->assertUnauthorized();
    $this->putJson('/api/v1/users/1/permissions', [])->assertUnauthorized();
    $this->deleteJson('/api/v1/users/1/permissions')->assertUnauthorized();
});

it('rejects every role route without its matching permission', function () {
    accessAdmin();

    $this->getJson('/api/v1/roles')->assertForbidden();
    $this->getJson('/api/v1/roles/1')->assertForbidden();
    $this->postJson('/api/v1/roles', ['display_name' => ['en' => 'X']])->assertForbidden();
    $this->putJson('/api/v1/roles/1', ['display_name' => ['en' => 'X']])->assertForbidden();
    $this->deleteJson('/api/v1/roles/1')->assertForbidden();
    $this->patchJson('/api/v1/users/1/assign-role', ['role_ids' => [1]])->assertForbidden();
    $this->patchJson('/api/v1/users/1/remove-role', ['role_ids' => [1]])->assertForbidden();
});

it('keeps the five permission routes behind the super admin role', function () {
    // Role permissions present but no super_admin role: still forbidden (legacy role: middleware).
    accessAdmin([
        P::VIEW_ROLES, P::VIEW_ROLE, P::CREATE_ROLES, P::UPDATE_ROLES,
        P::DELETE_ROLES, P::ASSIGN_ROLE, P::REMOVE_ROLE,
    ]);

    $this->getJson('/api/v1/permissions')->assertForbidden();
    $this->postJson('/api/v1/roles/1/permissions', ['permissions' => [1]])->assertForbidden();
    $this->postJson('/api/v1/users/1/permissions', ['permissions' => [1]])->assertForbidden();
    $this->putJson('/api/v1/users/1/permissions', ['permissions' => [1]])->assertForbidden();
    $this->deleteJson('/api/v1/users/1/permissions', ['permissions' => [1]])->assertForbidden();
});

// ---- roles ----

it('lists roles paginated with the legacy pagination envelope', function () {
    accessAdmin([P::VIEW_ROLES]);
    accessRole('staff', ['en' => 'Staff']);
    accessRole('editor', ['en' => 'Editor']);

    $res = $this->getJson('/api/v1/roles?limit=1')->assertOk();

    $res->assertJsonPath('success', true)
        ->assertJsonPath('message', 'Roles fetched successfully')
        ->assertJsonPath('data.total', 2)
        ->assertJsonPath('data.per_page', 1)
        ->assertJsonPath('data.current_page', 1)
        ->assertJsonPath('data.last_page', 2)
        ->assertJsonPath('data.from', 1)
        ->assertJsonPath('data.to', 1);
    expect($res->json('data.data'))->toHaveCount(1);
});

it('filters roles by name or display_name with the legacy search parameter', function () {
    accessAdmin([P::VIEW_ROLES]);
    accessRole('staff', ['en' => 'Staff']);
    accessRole('editor', ['en' => 'Editor']);

    $res = $this->getJson('/api/v1/roles?search=edit')->assertOk();

    $res->assertJsonPath('data.total', 1);
    expect($res->json('data.data.0.name'))->toBe('editor');
});

it('shows a role with its permissions and 404s for an unknown id', function () {
    accessAdmin([P::VIEW_ROLE]);
    $role = accessRole('staff', ['en' => 'Staff']);
    $permission = Permission::findOrCreate(P::VIEW_USERS, 'api');
    $role->syncPermissions([$permission]);

    $res = $this->getJson("/api/v1/roles/{$role->id}")->assertOk();

    $res->assertJsonPath('success', true)
        ->assertJsonPath('message', 'Role fetched successfully')
        ->assertJsonPath('data.name', 'staff');
    expect($res->json('data.permissions.0.id'))->toBe($permission->id);

    $this->getJson('/api/v1/roles/99999')
        ->assertNotFound()
        ->assertJsonPath('message', 'Not found');
});

it('creates a role with translated display_name and a snake_case name from the en locale', function () {
    accessAdmin([P::CREATE_ROLES]);

    $res = $this->postJson('/api/v1/roles', [
        'display_name' => ['en' => 'Store Manager', 'ar' => 'مدير المتجر'],
    ])->assertOk();

    $res->assertJsonPath('success', true)
        ->assertJsonPath('message', 'Role added successfully')
        ->assertJsonPath('data.name', 'store_manager');

    $role = Role::findOrFail($res->json('data.id'));
    expect($role->getTranslation('display_name', 'en'))->toBe('Store Manager')
        ->and($role->getTranslation('display_name', 'ar'))->toBe('مدير المتجر')
        ->and($role->guard_name)->toBe('api');
});

it('returns display_name as the raw translation JSON string, as legacy RoleResource does', function () {
    accessAdmin([P::CREATE_ROLES]);

    $res = $this->postJson('/api/v1/roles', [
        'display_name' => ['en' => 'Auditor', 'ar' => 'مراجع'],
    ])->assertOk();

    expect(json_decode($res->json('data.display_name'), true))
        ->toBe(['en' => 'Auditor', 'ar' => 'مراجع']);
});

it('validates the role payload and rejects a display_name already used in any language', function () {
    accessAdmin([P::CREATE_ROLES]);
    accessRole('staff', ['en' => 'Staff', 'ar' => 'موظف']);

    $this->postJson('/api/v1/roles', [])->assertUnprocessable()->assertJsonValidationErrors(['display_name']);
    $this->postJson('/api/v1/roles', ['display_name' => 'Staff'])->assertUnprocessable();
    $this->postJson('/api/v1/roles', ['display_name' => ['en' => '']])->assertUnprocessable();
    $this->postJson('/api/v1/roles', ['display_name' => ['en' => 'Staff']])->assertUnprocessable();
    $this->postJson('/api/v1/roles', ['display_name' => ['ar' => 'موظف']])->assertUnprocessable();

    expect(Role::count())->toBe(1);
});

it('updates a role and ignores the role itself in the unique translation rule', function () {
    accessAdmin([P::UPDATE_ROLES]);
    $role = accessRole('staff', ['en' => 'Staff']);
    accessRole('editor', ['en' => 'Editor']);

    $res = $this->putJson("/api/v1/roles/{$role->id}", [
        'display_name' => ['en' => 'Staff Member', 'ar' => 'موظف'],
    ])->assertOk();

    $res->assertJsonPath('message', 'Role updated successfully')
        ->assertJsonPath('data.name', 'staff_member');
    expect($role->fresh()->getTranslation('display_name', 'en'))->toBe('Staff Member');

    // Same payload again: its own row is ignored, so it is not a duplicate.
    $this->putJson("/api/v1/roles/{$role->id}", [
        'display_name' => ['en' => 'Staff Member'],
    ])->assertOk();

    // Another role's display_name is still a duplicate.
    $this->putJson("/api/v1/roles/{$role->id}", [
        'display_name' => ['en' => 'Editor'],
    ])->assertUnprocessable();

    $this->putJson('/api/v1/roles/99999', ['display_name' => ['en' => 'Ghost']])->assertNotFound();
});

it('deletes an unassigned role and refuses one with assigned users', function () {
    accessAdmin([P::DELETE_ROLES]);
    $free = accessRole('editor', ['en' => 'Editor']);
    $used = accessRole('staff', ['en' => 'Staff']);
    $user = User::factory()->create(['type' => 'admin']);
    $user->assignRole('staff');

    $this->deleteJson("/api/v1/roles/{$used->id}")
        ->assertStatus(409)
        ->assertJsonPath('success', false)
        ->assertJsonPath('message', 'Cannot delete role with assigned users');

    $this->deleteJson("/api/v1/roles/{$free->id}")
        ->assertOk()
        ->assertJsonPath('message', 'Role deleted successfully')
        ->assertJsonMissingPath('data');

    expect(Role::find($free->id))->toBeNull()
        ->and(Role::find($used->id))->not->toBeNull();

    $this->deleteJson('/api/v1/roles/99999')->assertNotFound();
});

// ---- user roles ----

it('assigns roles to an admin, replacing existing ones', function () {
    accessAdmin([P::ASSIGN_ROLE]);
    accessRole('staff', ['en' => 'Staff']);
    $editor = accessRole('editor', ['en' => 'Editor']);
    $user = User::factory()->create(['type' => 'admin']);
    $user->assignRole('staff');

    $res = $this->patchJson("/api/v1/users/{$user->id}/assign-role", ['role_ids' => [$editor->id]])->assertOk();

    $res->assertJsonPath('message', 'Role assigned successfully')
        ->assertJsonPath('data.id', $user->id);
    expect($user->fresh()->getRoleNames()->all())->toBe(['editor']);
});

it('refuses to assign a role to a customer', function () {
    accessAdmin([P::ASSIGN_ROLE]);
    $staff = accessRole('staff', ['en' => 'Staff']);
    $customer = User::factory()->create(['type' => 'user']);

    $this->patchJson("/api/v1/users/{$customer->id}/assign-role", ['role_ids' => [$staff->id]])
        ->assertStatus(400)
        ->assertJsonPath('message', 'Cannot assign role to this user')
        ->assertJsonPath('success', false);
});

it('guards the super_admin role from non-super-admin actors on assign and remove', function () {
    accessAdmin([P::ASSIGN_ROLE, P::REMOVE_ROLE]);
    $super = accessRole(R::SUPER_ADMIN, ['en' => 'Super Admin']);
    $user = User::factory()->create(['type' => 'admin']);

    $this->patchJson("/api/v1/users/{$user->id}/assign-role", ['role_ids' => [$super->id]])
        ->assertForbidden()
        ->assertJsonPath('message', 'Cannot assign role to this user');

    $this->patchJson("/api/v1/users/{$user->id}/remove-role", ['role_ids' => [$super->id]])
        ->assertForbidden();
});

it('lets a super admin grant and revoke the super_admin role', function () {
    accessSuperAdmin();
    Permission::findOrCreate(P::ASSIGN_ROLE, 'api');
    Permission::findOrCreate(P::REMOVE_ROLE, 'api');
    auth()->user()->givePermissionTo([P::ASSIGN_ROLE, P::REMOVE_ROLE]);
    $super = Role::findByName(R::SUPER_ADMIN, 'api');
    $user = User::factory()->create(['type' => 'admin']);

    $this->patchJson("/api/v1/users/{$user->id}/assign-role", ['role_ids' => [$super->id]])
        ->assertOk();
    expect($user->fresh()->hasRole(R::SUPER_ADMIN))->toBeTrue();

    $this->patchJson("/api/v1/users/{$user->id}/remove-role", ['role_ids' => [$super->id]])
        ->assertOk()
        ->assertJsonPath('message', 'Role removed successfully');
    expect($user->fresh()->hasRole(R::SUPER_ADMIN))->toBeFalse();
});

it('validates role_ids against api-guard roles only', function () {
    accessAdmin([P::ASSIGN_ROLE]);
    $web = new Role;
    $web->name = 'web_only';
    $web->setTranslations('display_name', ['en' => 'Web only']);
    $web->guard_name = 'web';
    $web->save();
    $user = User::factory()->create(['type' => 'admin']);

    $this->patchJson("/api/v1/users/{$user->id}/assign-role", [])->assertUnprocessable();
    $this->patchJson("/api/v1/users/{$user->id}/assign-role", ['role_ids' => [$web->id]])->assertUnprocessable();
});

it('404s removing roles from an unknown user', function () {
    accessAdmin([P::REMOVE_ROLE]);
    $staff = accessRole('staff', ['en' => 'Staff']);

    $this->patchJson('/api/v1/users/99999/remove-role', ['role_ids' => [$staff->id]])->assertNotFound();
});

// ---- permissions ----

it('lists permissions for a super admin only', function () {
    accessSuperAdmin();
    Permission::findOrCreate(P::VIEW_USERS, 'api');

    $res = $this->getJson('/api/v1/permissions?limit=100')->assertOk();

    $res->assertJsonPath('success', true)
        ->assertJsonPath('message', 'Permissions fetched successfully');
    expect($res->json('data.0.label'))->toBe(P::VIEW_USERS);
});

it('syncs permissions onto a role', function () {
    accessSuperAdmin();
    $role = accessRole('staff', ['en' => 'Staff']);
    $a = Permission::findOrCreate(P::VIEW_USERS, 'api');
    $b = Permission::findOrCreate(P::EDIT_USER, 'api');

    $res = $this->postJson("/api/v1/roles/{$role->id}/permissions", ['permissions' => [$a->id, $b->id]])->assertOk();

    $res->assertJsonPath('message', 'Permission assigned successfully')
        ->assertJsonPath('data.id', $role->id);
    expect($role->fresh()->permissions->pluck('name')->sort()->values()->all())
        ->toBe(collect([P::EDIT_USER, P::VIEW_USERS])->sort()->values()->all());

    // Second call replaces the set (sync, not add).
    $this->postJson("/api/v1/roles/{$role->id}/permissions", ['permissions' => [$a->id]])->assertOk();
    expect($role->fresh()->permissions->pluck('name')->all())->toBe([P::VIEW_USERS]);

    $this->postJson('/api/v1/roles/99999/permissions', ['permissions' => [$a->id]])->assertNotFound();
    $this->postJson("/api/v1/roles/{$role->id}/permissions", ['permissions' => ['x']])->assertUnprocessable();
});

it('gives, syncs and revokes direct user permissions', function () {
    accessSuperAdmin();
    $a = Permission::findOrCreate(P::VIEW_USERS, 'api');
    $b = Permission::findOrCreate(P::EDIT_USER, 'api');
    $user = User::factory()->create(['type' => 'admin']);

    $this->postJson("/api/v1/users/{$user->id}/permissions", ['permissions' => [$a->id]])
        ->assertOk()
        ->assertJsonPath('message', 'Permission assigned successfully');
    expect($user->fresh()->getDirectPermissions()->pluck('name')->all())->toBe([P::VIEW_USERS]);

    $this->putJson("/api/v1/users/{$user->id}/permissions", ['permissions' => [$b->id]])->assertOk();
    expect($user->fresh()->getDirectPermissions()->pluck('name')->all())->toBe([P::EDIT_USER]);

    $this->deleteJson("/api/v1/users/{$user->id}/permissions", ['permissions' => [$b->id]])->assertOk();
    expect($user->fresh()->getDirectPermissions())->toHaveCount(0);

    $this->postJson('/api/v1/users/99999/permissions', ['permissions' => [$a->id]])->assertNotFound();
    $this->putJson("/api/v1/users/{$user->id}/permissions", [])->assertUnprocessable();
});
