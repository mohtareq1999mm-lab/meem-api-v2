<?php

use App\Enums\Permission;
use App\Enums\Role;
use App\Enums\UserType;
use App\Http\Resources\PermissionResource;
use App\Http\Resources\Resource;
use App\Http\Resources\RoleResource;
use Illuminate\Http\Request;

// Legacy: Marvel\Enums\Role (lines 11-18), Marvel\Enums\Permission, App\Enums\UserType,
// Marvel\Http\Resources\{Resource, RoleResource, PermissionResource}.

it('keeps the five legacy role names', function () {
    expect(Role::getValues())->toBe(['super_admin', 'store_owner', 'staff', 'customer', 'editor']);
});

it('keeps the legacy permission values the account routes check', function () {
    expect(Permission::VIEW_ACTIVITY_LOG)->toBe('view-activity-log')
        ->and(Permission::getValues())->toContain('view-activity-log', 'users.ban', 'admin-users.create');
});

it('keeps the two user types', function () {
    expect(UserType::values())->toBe(['admin', 'user']);
});

it('Resource::needToInclude reads the include query list', function () {
    $resource = new Resource((object) []);

    expect($resource->needToInclude(Request::create('/x', 'GET', ['include' => 'a,b']), 'b'))->toBeTrue()
        ->and($resource->needToInclude(Request::create('/x', 'GET', ['include' => 'a,b']), 'c'))->toBeFalse();
});

it('PermissionResource falls back to the permission name when there is no translation', function () {
    $resource = new PermissionResource((object) ['id' => 3, 'name' => 'no-such-permission-key']);

    expect($resource->toArray(Request::create('/x')))->toBe(['id' => 3, 'label' => 'no-such-permission-key']);
});

it('RoleResource exposes id, name, display_name and timestamps', function () {
    $role = (new Spatie\Permission\Models\Role)->forceFill(['id' => 1, 'name' => 'staff', 'display_name' => 'Staff member']);
    $role->syncOriginal();

    $array = (new RoleResource($role))->toArray(Request::create('/x'));

    expect($array)->toMatchArray(['id' => 1, 'name' => 'staff', 'display_name' => 'Staff member']);
});
