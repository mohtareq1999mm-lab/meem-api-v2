<?php

use App\Enums\Permission as P;
use App\Enums\Role as R;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Access\Database\Seeders\PermissionSeeder;
use Modules\Access\Models\Role;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

it('creates one api permission per legacy enum value', function () {
    $this->seed(PermissionSeeder::class);

    expect(Permission::where('guard_name', 'api')->count())->toBe(count(array_unique(P::getValues())))
        ->and(Permission::where('name', P::VIEW_USERS)->where('guard_name', 'api')->exists())->toBeTrue()
        ->and(Permission::where('name', P::ADMIN_USERS_CREATE)->where('guard_name', 'api')->exists())->toBeTrue();
});

it('creates the five legacy roles with translated display names', function () {
    $this->seed(PermissionSeeder::class);

    $expected = [
        R::SUPER_ADMIN => ['en' => 'Super Admin', 'ar' => 'مدير_النظام'],
        R::STORE_OWNER => ['en' => 'Store Owner', 'ar' => 'مالك'],
        R::STAFF => ['en' => 'Staff', 'ar' => 'موظف'],
        R::CUSTOMER => ['en' => 'Customer', 'ar' => 'عميل'],
        R::EDITOR => ['en' => 'Editor', 'ar' => 'محرر'],
    ];

    expect(Role::where('guard_name', 'api')->count())->toBe(count($expected));

    foreach ($expected as $name => $displayName) {
        $role = Role::findByName($name, 'api');
        expect($role->getTranslation('display_name', 'en'))->toBe($displayName['en'])
            ->and($role->getTranslation('display_name', 'ar'))->toBe($displayName['ar']);
    }
});

it('gives the super admin every api permission and nothing to the other roles', function () {
    $this->seed(PermissionSeeder::class);

    $all = Permission::where('guard_name', 'api')->count();

    expect(Role::findByName(R::SUPER_ADMIN, 'api')->permissions)->toHaveCount($all)
        ->and(Role::findByName(R::STAFF, 'api')->permissions)->toHaveCount(0)
        ->and(Role::findByName(R::CUSTOMER, 'api')->permissions)->toHaveCount(0)
        ->and(Role::findByName(R::EDITOR, 'api')->permissions)->toHaveCount(0)
        ->and(Role::findByName(R::STORE_OWNER, 'api')->permissions)->toHaveCount(0);
});

it('is idempotent, so a second run changes nothing', function () {
    $this->seed(PermissionSeeder::class);
    $permissions = Permission::count();
    $roles = Role::count();

    $this->seed(PermissionSeeder::class);

    expect(Permission::count())->toBe($permissions)
        ->and(Role::count())->toBe($roles);
});
