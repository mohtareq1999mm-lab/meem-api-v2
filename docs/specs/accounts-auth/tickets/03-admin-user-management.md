# T3: Users: admin user management (issue #8)

Status: implemented.

## What
Eight routes ported as-is, under `/api/v1`, group middleware auth:sanctum, throttle:admin, lang:

| Method | URL | Controller method | Permission middleware (constructor) |
|---|---|---|---|
| POST | admin-users/add | adminAddUsers | create-user |
| PUT | admin-users/update-activation | adminUpdateActivationUsers | edit-user |
| DELETE | admin-users/delete/{id} | adminDeleteUsers | delete-user |
| PUT | admin-users/restore/{id} | adminRestoreUser | restore-user |
| GET | admin-users/trashed | adminTrashedUsers | view-users |
| DELETE | admin-users/delete-forever/{id} | adminDeleteUsersForever | delete-user |
| PATCH | users/block-user | banUser | ban-user (also checked in the method) |
| PATCH | users/unblock-user | activeUser | activate-user (also checked in the method) |

block/unblock are registered before `apiResource('users')` as in legacy.

## Legacy sources read

| Legacy | Lines | New file |
|---|---|---|
| `UserController` constructor | 74-86 | `Modules/Users/app/Http/Controllers/UserController.php` (all permission lines except ADD_POINTS, which has no route in the 45) |
| `UserController` admin methods | 369-488 | same |
| `UserController` banUser/activeUser | 755-785 | same |
| `UserRepository::addUserWithRole` | 138-160 | `Modules/Users/app/Repositories/UserRepository.php` |
| `AdminCreateUserRequest` | 1-43 | `Modules/Users/app/Http/Requests/AdminCreateUserRequest.php` |
| `Rest/Routes.php` | 150-155, 388-389 | `Modules/Users/routes/api.php` |

## Deviations
- S18: `addUserWithRole` drops the `catch (ValidatorException)` (prettus class; the thin repository never throws it).
- No other changes besides namespaces, imports and Pint style.

## Legacy quirks pinned by tests
- `is_active` has no cast, so it is int 0/1 in JSON and in the model. The guard `$user->is_active === false` in `adminUpdateActivationUsers` is therefore never true: an inactive super admin can still be toggled. Only self-toggle returns 400.
- `admin-users/add` creates the admin inactive unless `is_active` is sent.
- Super admin and self cannot be deleted (400, success false), for soft and forever delete.

## Tests
`tests/Feature/Users/AdminUsersRoutesTest.php` (feature, validation, policy/permission, database): 401 and 403 per route, creation with roles, 12 validation cases, activation toggle, delete/restore/force delete, trashed pagination, block/unblock including self and 404.

Line-by-line check: copied methods compared with the legacy file after Pint; only quotes, namespaces and blank lines differ.

User model parity checklist: no new relations.
