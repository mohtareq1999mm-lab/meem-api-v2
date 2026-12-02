# T2: Users — current user and user list/show/update (issue #7)

Status: implemented (PR closes #7). T1b and T1c merged first.

## What
Four routes behaving exactly as legacy:

| Method | URL | Legacy route registration | Middleware |
|---|---|---|---|
| GET | `/api/v1/me` | `Rest/Routes.php:149` | auth:sanctum, throttle:admin, lang (group-level, verify at implementation) |
| GET | `/api/v1/users` | `Rest/Routes.php:391` (`apiResource('users')->except(['store','destroy'])`) | same group + permission:view-users |
| GET | `/api/v1/users/{user}` | same apiResource | same group + permission:view-users |
| PUT/PATCH | `/api/v1/users/{user}` | same apiResource | same group + permission:edit-user |

The custom PATCH routes `users/block-user` / `users/unblock-user` (`Routes.php:388-389`) deliberately precede the apiResource so single-segment PATCHes are not captured by `users/{user}`; they belong to T3, but T2 must keep this registration order.

## Why
First ticket that serves real account data. Everything else in the accounts module (admin management, addresses, auth flows) builds on the User model, repository and resource this ticket lands.

## Dependencies landed before this ticket
- T1 Foundation (merged): modules, users schema, apiResponse shape, lang/throttle middleware.
- T1b shared kernel (branch `feat/t1b-shared-kernel`): Handler, MarvelException, constants (`USERS_LISTED_SUCCESSFULLY`, `USER_FETCHED_SUCCESSFULLY`, `USER_UPDATED_SUCCESSFULLY`, `USER_PROFILE_RETRIEVED_SUCCESSFULLY`, `NOT_FOUND`, `NOT_AUTHORIZED`), ar/en catalogue, Role/Permission/UserType enums, Resource/RoleResource/PermissionResource, MediaManager trait, QueueName, VerifyEmailNotification.
- Package answers: prettus/l5-repository (A/B), bensampo/laravel-enum, spatie/laravel-one-time-passwords.

## Legacy sources read (line ranges verified 2026-12-02)

| Legacy source | Lines | New location | Notes |
|---|---|---|---|
| `Http/Controllers/UserController.php` constructor | 74-85 | Users module controller | permission middleware map; T2 ports only view-users (index, show) and edit-user (update) lines; the rest lands with their tickets |
| same, `index()` | 121-190 | same | full body incl. filters and pagination |
| same, `show()` | 242-254 | same | loads roles+permissions, address only when `type === 'user'` |
| same, `update()` | 280-298 | same | super-admin-or-self rule, throws `AuthorizationException(NOT_AUTHORIZED)` |
| same, `me()` | 352-368 | same | flattens first role to `$user->role`, unsets roles relation |
| `Rest/Routes.php` | 149, 386-391 | module routes | me route + apiResource + ordering comment |
| `Database/Repositories/UserRepository.php` | 1-101 | Users module repository | model(), boot() RequestCriteria, `$fieldSearchable`, `$dataArray` (name, email), updateUser() 76-101 (address upsert loop, image update, `$user->update($request->only($this->dataArray))`, reloads address) |
| `Http/Resources/UserResource.php` | 1-33 | Users module resource | 12 fields incl. `image` from `getFirstMediaUrl('user-image')`, permissions via `getPermissionsViaRoles()` |
| `Http/Requests/UserUpdateRequest.php` | 1-43 | Users module request | authorize() true; rules: name string max 255, email unique ignoring `$this->route('id')`, avatar image mimes max 2048, profile array, address array; failedValidation rethrows ValidationException |
| `Database/Models/User.php` | 1-384 | Users module model | scope decided separately (accounts-only relations vs full set) |

## Behavior notes that tests must pin
- `index()`: boolean query flags `users` / `admins` / `trash` / `active` / `in_active`; `limit` clamps 1-100 default 15; free `type` query param filters after the flags; `search` LIKEs name and email; order_by allowlist `created_at, name, email, id` (default created_at), sort asc/desc (default desc); response body carries both `page` and `current_page`, plus from/to/last_page/path/per_page/total/next/prev/last/first page urls. `with(['permissions'])` eager load. `onlyTrashed()` when trash flag. Any MarvelException inside becomes `MarvelException(NOT_FOUND)`.
- `show($id)`: findOrFail, loads roles+permissions always, address only for `type === 'user'`; MarvelException becomes NOT_FOUND.
- `update()`: super admin updates anyone; otherwise only self (`$request->user()->id == $id`); else `AuthorizationException(NOT_AUTHORIZED)`. MarvelException becomes NOT_FOUND.
- `me()`: unauthenticated (null user) throws `AuthorizationException(NOT_AUTHORIZED)`; MarvelException becomes NOT_AUTHORIZED. Response flattens the first role name onto `role` and unsets the roles relation before UserResource serializes.
- Repository `updateUser()`: address array upserts by `id` (else creates with `customer_id`), `image` file goes through `updateSingleImage` into the `user-image` collection on the `users` disk, then `$user->update($request->only(['name','email']))`, reloads address.
- Repository `boot()` swallows `RepositoryException` when pushing RequestCriteria (empty catch, port as-is).
- UserUpdateRequest: `authorize()` returns true; authorization lives in the controller, not the request. Email uniqueness ignores `$this->route('id')` — the route param name must stay `id`-compatible (apiResource default is `user`; legacy routes reference `id`, check binding at implementation and record the resolution).

## Open deviations to record during implementation
- Route-model binding: legacy `update`/`show` take `$id`, not a bound model; apiResource generates `{user}` — legacy reads the raw param. Port the raw-`$id` signature.
- Guard name: User model sets `$guard_name = 'api'` while legacy `config/auth.php` defines only the `web` guard (default guard `sanctum` per legacy auth.php:17) — verify which guard spatie resolves at runtime and record the answer.

## Test types (owner approved all types)
- Feature on real routes with the test database: happy path, 401, 403, 404, 422 per route.
- Filter/ordering/pagination matrix for `index()` (each flag, limit clamp, allowlist rejection, search).
- Policy/permission: view-users and edit-user enforced (403 without permission), super-admin-or-self on update.
- Validation: UserUpdateRequest rules incl. email-unique-ignore-self and avatar mimes.
- Unit: UserResource field shape incl. media URL and flattened `role` on `me()`.
- Integration: media upload through update with faked storage.
- Parity gate: routes file diff vs the table above; line-by-line check vs the legacy ranges listed, recorded here before the PR.

## Implemented

| Legacy | New file | Result |
|---|---|---|
| `UserController` 66-86, 121-190, 242-254, 280-298, 352-368 | `Modules/Users/app/Http/Controllers/UserController.php` | constructor keeps only the view-users / edit-user middleware lines for these routes; bodies copied; OA annotation blocks kept on show/update/me |
| `CoreController` 1-12 | `app/Http/Controllers/CoreController.php` | namespace swap |
| `UserRepository` 20-54, 76-100, 127-136 | `Modules/Users/app/Repositories/UserRepository.php` | thin Repository (ADR 0024); `boot()`/RequestCriteria/`$fieldSearchable` dropped |
| `UserResource` 1-33 | `Modules/Users/app/Http/Resources/UserResource.php` | namespace + imports only |
| `UserUpdateRequest` 1-43 | `Modules/Users/app/Http/Requests/UserUpdateRequest.php` | namespace swap + Pint |
| `Routes.php` 137, 149, 391 | `Modules/Users/routes/api.php` | `/api/v1`, auth:sanctum, throttle:admin, lang |
| `ShopServiceProvider` 124-125 | `bootstrap/app.php` | `role` and `permission` middleware aliases |

Deviations:
- S15: route names carry the module scaffold prefix `api.` (legacy had none). URLs, methods and middleware are identical.
- S16: `UserController` skips `WalletsTrait`/`UsersTrait` and the other methods until their tickets.
- S17: `phpstan.neon` ignores for the Resource magic properties in modules and the write-only `$applicationIsValid`.
- Legacy quirk pinned: `UserUpdateRequest` reads `route('id')` but the param is `{user}`, so the unique-email rule never ignores the user's own row (own email fails 422).

Tests: `tests/Feature/Users/UsersRoutesTest.php` (feature, validation, policy/permission, database): 401/403/404/422 per route, filters, search, limit clamp, ordering allowlist, pagination keys, super-admin-or-self, address upsert.

Line-by-line check: index/show/update/me bodies diffed against the legacy file after copy; only namespaces, imports and Pint style differ.

User model parity checklist: no new relations needed (`profile` is not touched by `updateUser`).
