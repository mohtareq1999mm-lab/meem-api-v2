<?php

namespace Modules\Access\Database\Seeders;

use App\Enums\Permission as PermissionEnum;
use App\Enums\Role as RoleEnum;
use Illuminate\Database\Seeder;
use Modules\Access\Models\Role;
use Spatie\Permission\Models\Permission;

// Parity port of the enum-driven core of legacy database/seeders/PermissionSeeder.php:
// the permission creation loop (legacy lines 722-742) and the role creation block
// (legacy lines 744-769).
//
// Deferred to their own module tickets, because they need code that does not exist in
// v2 yet: the finance role and its sets (`App\Support\FinanceAccess`, legacy lines 621,
// 690, 766-781), the WMS roles (`seedWarehouseRoles()`, legacy line 772), the order-flow
// status permissions (`ensureTargetStatusPermissions()`, legacy line 717), the per-role
// permission sets for owner/staff/customer/editor (legacy lines 785-801), the legacy extra
// `owner` role (legacy line 749, outside the Role enum) and the demo admin accounts
// (legacy lines 819-...).
class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        foreach (PermissionEnum::getValues() as $permission) {
            Permission::firstOrCreate([
                'name' => $permission,
                'guard_name' => 'api',
            ]);
        }

        $roles = [
            RoleEnum::SUPER_ADMIN => ['en' => 'Super Admin', 'ar' => 'مدير_النظام'],
            RoleEnum::STORE_OWNER => ['en' => 'Store Owner', 'ar' => 'مالك'],
            RoleEnum::STAFF => ['en' => 'Staff', 'ar' => 'موظف'],
            RoleEnum::CUSTOMER => ['en' => 'Customer', 'ar' => 'عميل'],
            RoleEnum::EDITOR => ['en' => 'Editor', 'ar' => 'محرر'],
        ];

        foreach ($roles as $name => $displayName) {
            Role::firstOrCreate(
                ['name' => $name, 'guard_name' => 'api'],
                ['display_name' => $displayName]
            );
        }

        // Legacy lines 781-782: the super admin holds every broadly delegable permission.
        // FinanceAccess::broadlyGrantablePermissions() is the full api set minus the COD
        // finance permissions; those do not exist yet, so the full set applies.
        Role::findByName(RoleEnum::SUPER_ADMIN, 'api')
            ->syncPermissions(Permission::where('guard_name', 'api')->get());
    }
}
