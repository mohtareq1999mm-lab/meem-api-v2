# Accounts routes — PARITY port, traced from legacy (owner confirmation pending)

Owner direction (2026-12-02): keep everything exactly as legacy works; fix each
problem later; what matters is the conversion into modules. So every legacy
route in this area is ported as-is, same URL, same function. No routes dropped.
Improvements from the grill decisions that change legacy behavior are moved to
Phase 2 (see parity.md) and are NOT implemented now.

Legacy URL prefix: all Marvel REST routes are served under `/api/v1`
(`packages/marvel/src/Providers/RestAPIServiceProvider.php` lines 29-33).
Source file unless noted: `packages/marvel/src/Rest/Routes.php`.
"Phase 2" notes name the deferred decision only; they change nothing now.

## Auth (16 legacy routes — all ported)

| Line | Method | URL | Controller@method | Middleware | Phase 2 note |
|---|---|---|---|---|---|
| 74 | POST | /api/v1/register | UserController@register | throttle:login, lang | ADR 0010 (phone+OTP registration) |
| 75 | POST | /api/v1/token | UserController@token | throttle:login, lang | ADR 0008 (token lifetimes) |
| 76 | POST | /api/v1/admin-login | UserController@adminToken | throttle:login, lang | ADR 0008, ADR 0014 (lockout) |
| 77 | GET | /api/v1/social/redirect | SocialController@redirectFromQuery | throttle:login, lang | ADR 0004 (Google only) |
| 78 | POST | /api/v1/social/exchange | SocialController@exchange | throttle:login, lang | ADR 0004 |
| 79 | GET | /api/v1/social/{provider} | SocialController@redirect | throttle:login, lang | ADR 0004 |
| 80 | GET | /api/v1/social/{provider}/callback | SocialController@callback | throttle:login, lang | ADR 0004 |
| 83 | POST | /api/v1/logout | UserController@logout | auth:sanctum, lang | — |
| 93 | POST | /api/v1/forget-password | UserController@forgetPassword | throttle:sensitive, lang | ADR 0011 (SMS OTP reset) |
| 94 | POST | /api/v1/verify-forget-password-token | UserController@verifyForgetPasswordToken | throttle:sensitive, lang | ADR 0011 |
| 95 | POST | /api/v1/reset-password | UserController@resetPassword | throttle:sensitive, lang | ADR 0007, ADR 0011 |
| 105 | POST | /api/v1/send-otp-code | UserController@sendUserOtp | throttle.failclosed:otp, lang | ADR 0006 (OTP rules) |
| 106 | POST | /api/v1/otp-login | UserController@otpLogin | throttle.failclosed:otp, lang | ADR 0006 |
| 110 | POST | /api/v1/change-password | UserController@changePassword | auth:sanctum, throttle:sensitive, lang | ADR 0007 |
| 113 | POST | /api/v1/update-contact | UserController@updateContact | auth:sanctum, throttle:sensitive, lang | — |
| 149 | GET | /api/v1/me | UserController@me | auth:sanctum, throttle:admin, lang | — |

## Addresses (5 legacy routes, line 114 `apiResource('address')`, auth:sanctum — all ported)

| Line | Method | URL | Controller@method |
|---|---|---|---|
| 114 | GET | /api/v1/address | AddressController@index |
| 114 | POST | /api/v1/address | AddressController@store |
| 114 | GET | /api/v1/address/{address} | AddressController@show |
| 114 | PUT/PATCH | /api/v1/address/{address} | AddressController@update |
| 114 | DELETE | /api/v1/address/{address} | AddressController@destroy |

## Admin user management (11 legacy routes, admin group: auth:sanctum, throttle:admin, lang — all ported)

| Line | Method | URL | Controller@method | Phase 2 note |
|---|---|---|---|---|
| 150 | POST | /api/v1/admin-users/add | UserController@adminAddUsers | ADR 0012 (role required) |
| 151 | PUT | /api/v1/admin-users/update-activation | UserController@adminUpdateActivationUsers | — |
| 152 | DELETE | /api/v1/admin-users/delete/{id} | UserController@adminDeleteUsers | — |
| 153 | PUT | /api/v1/admin-users/restore/{id} | UserController@adminRestoreUser | — |
| 154 | GET | /api/v1/admin-users/trashed | UserController@adminTrashedUsers | — |
| 155 | DELETE | /api/v1/admin-users/delete-forever/{id} | UserController@adminDeleteUsersForever | — |
| 388 | PATCH | /api/v1/users/block-user | UserController@banUser | — |
| 389 | PATCH | /api/v1/users/unblock-user | UserController@activeUser | — |
| 391 | GET | /api/v1/users | UserController@index | — |
| 391 | GET | /api/v1/users/{user} | UserController@show | — |
| 391 | PUT/PATCH | /api/v1/users/{user} | UserController@update | — |

## Roles and permissions (12 legacy routes, admin group — all ported, none dropped)

| Line | Method | URL | Controller@method | Phase 2 note |
|---|---|---|---|---|
| 350 | GET | /api/v1/roles | RoleAndPermissionController@getAllRoles | — |
| 351 | GET | /api/v1/roles/{id} | RoleAndPermissionController@showRole | — |
| 352 | POST | /api/v1/roles | RoleAndPermissionController@addRole | — |
| 353 | PUT | /api/v1/roles/{id} | RoleAndPermissionController@updateRole | — |
| 354 | DELETE | /api/v1/roles/{id} | RoleAndPermissionController@destroyRole | — |
| 355 | PATCH | /api/v1/users/{userId}/assign-role | RoleAndPermissionController@assignRole | — |
| 356 | PATCH | /api/v1/users/{userId}/remove-role | RoleAndPermissionController@removeRoleFromUser | — |
| 358 | GET | /api/v1/permissions | RoleAndPermissionController@getAllPermissions | — |
| 359 | POST | /api/v1/roles/{roleId}/permissions | RoleAndPermissionController@assignPermissionToRole | — |
| 360 | POST | /api/v1/users/{userId}/permissions | RoleAndPermissionController@givePermission | ADR 0012 would drop this — deferred, route STAYS |
| 361 | PUT | /api/v1/users/{userId}/permissions | RoleAndPermissionController@syncPermissions | ADR 0012 would drop this — deferred, route STAYS |
| 362 | DELETE | /api/v1/users/{userId}/permissions | RoleAndPermissionController@removePermission | ADR 0012 would drop this — deferred, route STAYS |

## Audit (1 legacy route, admin group — ported)

| Line | Method | URL | Controller@method | Phase 2 note |
|---|---|---|---|---|
| 143 | GET | /api/v1/logs/activity | ActivityLogController@index | ADR 0020 (redaction, retention, triggers, super-admin read) |

## Phase 2 routes (NOT in the parity port)

Required by deferred decisions, to be added only in Phase 2: logout-all,
device list, device delete, admin force-logout (ADR 0009); account deletion
request + confirm (ADR 0016).

## Totals

- Legacy routes traced in this area: **45** (Auth 16, Addresses 5, Admin user management 11, Roles/permissions 12, Audit 1)
- Ported as-is: **45 of 45**. Dropped: **0**. Added now: **0**.
- v2 parity total for this area: **45 endpoints**, same URLs and functions as legacy.

## Checked and not in this area (coverage proof)

Route loading in legacy happens only from `routes/api.php`, `routes/web.php`,
Marvel `Rest/Routes.php`, and Marvel `Rest/Channel.php` (broadcasting).
Checked, deliberately not in this area:

- `routes/api.php` lines 389-395 — `/api/v1/user/notification-preferences` (GET, PUT), `devices/register`, `devices/{deviceId}`, `notifications/history`: notification domain, later Notifications module.
- `routes/api.php` lines 319-320 — `/api/v1/general/device-tokens` (POST, DELETE, FCM push tokens): notification domain, later Notifications module.
- `routes/api.php` lines 407-414 — `/api/v1/representative/*`: delivery representative domain, later Shipping/WMS module.
- `Rest/Routes.php` line 65 — `Broadcast::routes()` (`/api/v1/broadcasting/auth`): framework broadcasting auth, provided by Reverb in v2, not an app endpoint.
- `Rest/Routes.php` lines 390, 392 — `users/make-admin` and `add-points` are commented out in legacy; not live routes, so parity keeps them absent (see parity.md note).
- `routes/web.php` — only the welcome page; nothing in scope.
- Guest order attach at first login (ADR 0017): the legacy behavior (cart merge at login) is ported; the new auto-attach behavior is Phase 2, no endpoint either way.
