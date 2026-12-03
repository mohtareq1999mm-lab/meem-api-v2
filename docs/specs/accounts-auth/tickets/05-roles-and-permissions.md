# T5: Access: roles and permissions (issue #10)

Status: implemented.

## What
The 12 legacy role and permission routes under `/api/v1`, in the legacy admin group
(`auth:sanctum` + `throttle:admin` + `lang`, legacy `Rest/Routes.php` line 137). Route count after this
ticket: 29 of 45.

| Method | URL | Method on controller |
|---|---|---|
| GET | `/api/v1/roles` | `getAllRoles` |
| GET | `/api/v1/roles/{id}` | `showRole` |
| POST | `/api/v1/roles` | `addRole` |
| PUT | `/api/v1/roles/{id}` | `updateRole` |
| DELETE | `/api/v1/roles/{id}` | `destroyRole` |
| PATCH | `/api/v1/users/{userId}/assign-role` | `assignRole` |
| PATCH | `/api/v1/users/{userId}/remove-role` | `removeRoleFromUser` |
| GET | `/api/v1/permissions` | `getAllPermissions` |
| POST | `/api/v1/roles/{roleId}/permissions` | `assignPermissionToRole` |
| POST | `/api/v1/users/{userId}/permissions` | `givePermission` |
| PUT | `/api/v1/users/{userId}/permissions` | `syncPermissions` |
| DELETE | `/api/v1/users/{userId}/permissions` | `removePermission` |

Authorization is the legacy split: role routes use `permission:` middleware, and the five permission routes
use `role:super_admin`.

## Legacy sources read

| Legacy | Lines | New file |
|---|---|---|
| `Http/Controllers/RoleAndPermissionController.php` | 1-346 | `Modules/Access/app/Http/Controllers/RoleAndPermissionController.php` |
| `Database/Models/Role.php` | 1-22 | `Modules/Access/app/Models/Role.php` |
| `Http/Resources/RoleResource.php` | 1-end | `app/Http/Resources/RoleResource.php` (already ported in T1) |
| `Http/Resources/PermissionResource.php` | 1-end | `app/Http/Resources/PermissionResource.php` (already ported in T1) |
| `config/permission.php` | `models` block | `config/permission.php` |
| `config/auth.php` | 38-52 | `config/auth.php` (guards) |
| `Rest/Routes.php` | 350-362 | `Modules/Access/routes/api.php` |
| `database/seeders/PermissionSeeder.php` | 722-742 (permission loop), 744-769 (roles), 781-782 (super admin grants) | `Modules/Access/database/seeders/PermissionSeeder.php` |
| `database/seeders/DatabaseSeeder.php` | 22-28 (baseline call) | `database/seeders/DatabaseSeeder.php` |
| `Enums/Permission.php`, `Enums/Role.php` | 1-end | `app/Enums/Permission.php`, `app/Enums/Role.php` (already ported in T1) |

## Packages added (owner decision, ADR 0027)
- `spatie/laravel-translatable` `^6.15`
- `codezero/laravel-unique-translation` `^4.3`

## Seeder
`Modules/Access/database/seeders/PermissionSeeder.php` reproduces the legacy baseline from the ported enums:
every `App\Enums\Permission` value becomes a `guard_name = api` permission, the five `App\Enums\Role` values
become roles with their legacy Arabic and English display names, and `super_admin` is synced with every api
permission. `database/seeders/DatabaseSeeder.php` calls it first, as legacy line 22 does.

Deferred to their module tickets, because they need code that does not exist in v2 yet (recorded in the
seeder's header comment): the finance role and `FinanceAccess` sets (legacy 621, 690, 766-781), the WMS roles
(`seedWarehouseRoles()`, 772), the order-flow status permissions (`ensureTargetStatusPermissions()`, 717), the
per-role permission sets for owner/staff/customer/editor (785-801), the extra `owner` role the legacy seeder
creates outside the `Role` enum (749), and the demo admin accounts (819-...).

## Deviations
- S21: the module split (ADR 0018) puts the controller and the `Role` model in `Modules/Access`, and the
  controller reaches the `User` model and `UserResource` through `Modules\Users`.
- S22: `config/auth.php` in v2 had only the `web` guard. Legacy lines 44-51 also define `api` and `sanctum`
  (both driver `sanctum`, provider `users`). `Role::users()` resolves the user model from the role's guard
  through `config('auth.guards.api.provider')`, so without the `api` guard `destroyRole` crashed with
  "Class name must be a valid object or a string" (500 instead of the legacy 409). The two guards are restored
  exactly as legacy; no route or middleware changed.
- S23: `config/permission.php` did not exist in v2, so spatie used its own `Role` model. It now exists with
  only the `models` block (legacy parity): `permission` is the spatie model, `role` is `Modules\Access\Models\Role`.
  The rest of the spatie config is merged from package defaults.
- S24: `Illuminate\Database\QueryException` is imported instead of written inline (Pint `ordered_imports`).
- S25: two static-analysis concessions, no behavior change: a `/** @var Role $role */` on `Role::findById()`
  (it returns the spatie contract) and a `/** @var User $user */` on `User::findOrFail()`; the magic `type`
  column read stays behind the existing `property.notFound` phpstan ignore, now extended to this controller.
- S26: the seeder ports the enum-driven core only (see Seeder above). The legacy file is 1166 lines and its
  remaining sections call `App\Support\FinanceAccess` and `App\Services\OrderFlow\OrderFlowService`, which do not
  exist in v2 yet; porting them here would mean inventing two services from other modules. Everything deferred is
  additive and idempotent, so a later module ticket can extend this seeder without changing what it does today.

## Legacy quirks pinned by tests
- `RoleResource` returns `getRawOriginal('display_name')`, so the API hands back the raw translation JSON
  string (`{"en":"Auditor","ar":"مراجع"}`), not the translated value. Pinned in
  `it returns display_name as the raw translation JSON string`.
- The five permission routes are gated by the `super_admin` **role**, not by a permission. A staff admin holding
  every role permission still gets 403. Pinned in `it keeps the five permission routes behind the super admin role`.
- `assignRole` uses `syncRoles`, so it **replaces** the user's roles instead of adding. Pinned in
  `it assigns roles to an admin, replacing existing ones`.
- `assignRole` refuses `type === 'user'` with 400 `CANNOT_ASSIGN_ROLE_TO_USER`, before any role work.
- SEC-004: a non-super-admin actor gets 403 on assigning or removing the `super_admin` role; a super admin
  holder may do both. Pinned in the two `super_admin` tests.
- `destroyRole` returns 409 `CANNOT_DELETE_ROLE_WITH_ASSIGNED_USERS` while the role has users, and the same 409
  from a `QueryException` (foreign key). A role with no users is deleted and the body carries no `data` key.
- `role_ids.*` / `permissions.*` use `exists` with `guard_name = api`, so a `web`-guard role or permission is a
  422 even though the row exists. Pinned in `it validates role_ids against api-guard roles only`.
- Unknown role or user ids become `MarvelException(NOT_FOUND)` → 404 `Not found` (Handler maps `NOT_FOUND`).
- `getAllRoles` keeps the legacy hand-built pagination envelope (`data.page`, `current_page`, `from`, `to`,
  `last_page`, `path`, `per_page`, `total`, `next_page_url`, `prev_page_url`, `last_page_url`, `first_page_url`),
  with `data.data` holding the items.
- `getAllPermissions` returns a flat array under `data` (the paginator collection resolves to its items), and the
  permission `label` is `permissions.<name>` when the language file has no entry, so it falls back to the name.
- `getAllRoles` search uses an ungrouped `orWhere`, exactly as legacy: `name LIKE ... OR display_name LIKE ...`.

## Tests
`tests/Feature/Access/RoleAndPermissionRoutesTest.php` (feature, validation, database): 401 for all 12 routes,
403 per route without its permission, 403 on the five permission routes for a non-super-admin, pagination
envelope, search filter, show with permissions, 404s, create with translations and derived name, raw
`display_name` JSON, unique-translation validation, update with self-ignore, delete 409/200/404, role assignment
(replace, customer 400, super_admin 403/200), `api`-guard validation, and give/sync/revoke of direct user
permissions.

`tests/Feature/Access/PermissionSeederTest.php` (database): one permission per enum value, the five roles with
their translations, super admin holding every api permission and the other roles holding none, and a second run
changing nothing.

Line-by-line check: the controller was copied from legacy and compared after Pint; only namespaces, imports,
docblocks and style differ.

User model parity checklist: no change in this ticket.
