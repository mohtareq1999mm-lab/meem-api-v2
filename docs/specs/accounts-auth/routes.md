# Accounts routes — traced from legacy code (owner approval pending)

Every legacy route in the auth / users / roles area, traced one by one from the
legacy source, with its file and line. Status:

- **KEEP** — carried to v2 unchanged (cross-cutting rules still apply: envelope per ADR 0021, named limiters + `lang` header per ADR 0022).
- **CHANGED** — kept, but modified by a recorded owner decision (ADR number named).
- **DROPPED** — removed by a recorded owner decision.
- **NEW** — does not exist in legacy; required by a recorded owner decision. Nothing else was added.

Legacy URL prefix: all Marvel REST routes are served under `/api/v1`
(`packages/marvel/src/Providers/RestAPIServiceProvider.php` lines 29-33).
Source file unless noted: `packages/marvel/src/Rest/Routes.php`.

## Auth (16 legacy routes)

| Line | Method | Legacy URL | Controller@method | Legacy middleware | Status |
|---|---|---|---|---|---|
| 74 | POST | /api/v1/register | UserController@register | throttle:login, lang | CHANGED — ADR 0010 (phone required, OTP-verified before first login, email optional) |
| 75 | POST | /api/v1/token | UserController@token | throttle:login, lang | CHANGED — ADR 0003 (customers only), ADR 0008 (30-day token) |
| 76 | POST | /api/v1/admin-login | UserController@adminToken | throttle:login, lang | CHANGED — ADR 0003 (separate admin login), ADR 0008 (12 h token), ADR 0014 (lockout 5 tries / 15 min + 10/min per IP) |
| 77 | GET | /api/v1/social/redirect | SocialController@redirectFromQuery | throttle:login, lang | CHANGED — ADR 0004 (Google only) |
| 78 | POST | /api/v1/social/exchange | SocialController@exchange | throttle:login, lang | CHANGED — ADR 0004 (Google only) |
| 79 | GET | /api/v1/social/{provider} | SocialController@redirect | throttle:login, lang | CHANGED — ADR 0004 ({provider} limited to `google`; Facebook dropped) |
| 80 | GET | /api/v1/social/{provider}/callback | SocialController@callback | throttle:login, lang | CHANGED — ADR 0004 (Google only) |
| 83 | POST | /api/v1/logout | UserController@logout | auth:sanctum, lang | KEEP (this device; ADR 0009) |
| 93 | POST | /api/v1/forget-password | UserController@forgetPassword | throttle:sensitive, lang | CHANGED — ADR 0011 (SMS OTP, or verified email if present) |
| 94 | POST | /api/v1/verify-forget-password-token | UserController@verifyForgetPasswordToken | throttle:sensitive, lang | CHANGED — ADR 0011 |
| 95 | POST | /api/v1/reset-password | UserController@resetPassword | throttle:sensitive, lang | CHANGED — ADR 0011, ADR 0007 (min 6) |
| 105 | POST | /api/v1/send-otp-code | UserController@sendUserOtp | throttle.failclosed:otp, lang | CHANGED — ADR 0006 (6 digits, 5 min expiry, 5 tries then 15 min lock, always-success on send) |
| 106 | POST | /api/v1/otp-login | UserController@otpLogin | throttle.failclosed:otp, lang | CHANGED — ADR 0006 (7-day OTP-login token) |
| 110 | POST | /api/v1/change-password | UserController@changePassword | auth:sanctum, throttle:sensitive, lang | KEEP (password policy ADR 0007) |
| 113 | POST | /api/v1/update-contact | UserController@updateContact | auth:sanctum, throttle:sensitive, lang | KEEP |
| 149 | GET | /api/v1/me | UserController@me | auth:sanctum, throttle:admin, lang | KEEP |

## Addresses (5 legacy routes, line 114 `apiResource('address')`, auth:sanctum)

| Line | Method | Legacy URL | Controller@method | Status |
|---|---|---|---|---|
| 114 | GET | /api/v1/address | AddressController@index | KEEP |
| 114 | POST | /api/v1/address | AddressController@store | KEEP |
| 114 | GET | /api/v1/address/{address} | AddressController@show | KEEP |
| 114 | PUT/PATCH | /api/v1/address/{address} | AddressController@update | KEEP |
| 114 | DELETE | /api/v1/address/{address} | AddressController@destroy | KEEP |

## Admin user management (11 legacy routes, admin group: auth:sanctum, throttle:admin, lang)

| Line | Method | Legacy URL | Controller@method | Status |
|---|---|---|---|---|
| 150 | POST | /api/v1/admin-users/add | UserController@adminAddUsers | CHANGED — ADR 0012 (super admin only, role required, no customer conversion) |
| 151 | PUT | /api/v1/admin-users/update-activation | UserController@adminUpdateActivationUsers | KEEP |
| 152 | DELETE | /api/v1/admin-users/delete/{id} | UserController@adminDeleteUsers | KEEP |
| 153 | PUT | /api/v1/admin-users/restore/{id} | UserController@adminRestoreUser | KEEP |
| 154 | GET | /api/v1/admin-users/trashed | UserController@adminTrashedUsers | KEEP |
| 155 | DELETE | /api/v1/admin-users/delete-forever/{id} | UserController@adminDeleteUsersForever | KEEP |
| 388 | PATCH | /api/v1/users/block-user | UserController@banUser | KEEP |
| 389 | PATCH | /api/v1/users/unblock-user | UserController@activeUser | KEEP |
| 391 | GET | /api/v1/users | UserController@index | KEEP |
| 391 | GET | /api/v1/users/{user} | UserController@show | KEEP |
| 391 | PUT/PATCH | /api/v1/users/{user} | UserController@update | KEEP |

## Roles and permissions (12 legacy routes, admin group)

| Line | Method | Legacy URL | Controller@method | Status |
|---|---|---|---|---|
| 350 | GET | /api/v1/roles | RoleAndPermissionController@getAllRoles | KEEP |
| 351 | GET | /api/v1/roles/{id} | RoleAndPermissionController@showRole | KEEP |
| 352 | POST | /api/v1/roles | RoleAndPermissionController@addRole | KEEP |
| 353 | PUT | /api/v1/roles/{id} | RoleAndPermissionController@updateRole | KEEP |
| 354 | DELETE | /api/v1/roles/{id} | RoleAndPermissionController@destroyRole | KEEP |
| 355 | PATCH | /api/v1/users/{userId}/assign-role | RoleAndPermissionController@assignRole | KEEP |
| 356 | PATCH | /api/v1/users/{userId}/remove-role | RoleAndPermissionController@removeRoleFromUser | KEEP |
| 358 | GET | /api/v1/permissions | RoleAndPermissionController@getAllPermissions | KEEP |
| 359 | POST | /api/v1/roles/{roleId}/permissions | RoleAndPermissionController@assignPermissionToRole | KEEP |
| 360 | POST | /api/v1/users/{userId}/permissions | RoleAndPermissionController@givePermission | DROPPED — ADR 0012 (permissions only through roles, never direct) |
| 361 | PUT | /api/v1/users/{userId}/permissions | RoleAndPermissionController@syncPermissions | DROPPED — ADR 0012 |
| 362 | DELETE | /api/v1/users/{userId}/permissions | RoleAndPermissionController@removePermission | DROPPED — ADR 0012 |

## Audit (1 legacy route, admin group)

| Line | Method | Legacy URL | Controller@method | Status |
|---|---|---|---|---|
| 143 | GET | /api/v1/logs/activity | ActivityLogController@index | CHANGED — ADR 0020 (super-admin read only, redaction, 12-month retention) |

## NEW routes required by owner decisions (6)

| Method | URL | Required by |
|---|---|---|
| POST | /api/v1/logout-all | ADR 0009 (logout all devices) |
| GET | /api/v1/devices | ADR 0009 (device list) |
| DELETE | /api/v1/devices/{id} | ADR 0009 (logout one specific device) |
| POST | /api/v1/admin-users/{id}/force-logout | ADR 0009 (admin force-logout) |
| POST | /api/v1/me/deletion/request | ADR 0016 (self-delete: sends OTP) |
| POST | /api/v1/me/deletion/confirm | ADR 0016 (confirm OTP, 30-day grace starts) |

## Totals

- Legacy routes traced in this area: **45** (Auth 16, Addresses 5, Admin user management 11, Roles/permissions 12, Audit 1)
- KEEP 28, CHANGED 14, DROPPED 3
- NEW (decision-required): 6
- **v2 total for this area: 42 + 6 = 48**

## Checked and not in this area (coverage proof)

Route loading in legacy happens only from `routes/api.php`, `routes/web.php`,
Marvel `Rest/Routes.php`, and Marvel `Rest/Channel.php` (broadcasting).
Checked, deliberately not ported here:

- `routes/api.php` lines 389-395 — `/api/v1/user/notification-preferences` (GET, PUT), `devices/register`, `devices/{deviceId}`, `notifications/history`: notification domain, later Notifications module.
- `routes/api.php` lines 319-320 — `/api/v1/general/device-tokens` (POST, DELETE, FCM push tokens): notification domain, later Notifications module.
- `routes/api.php` lines 407-414 — `/api/v1/representative/*`: delivery representative domain, later Shipping/WMS module.
- `Rest/Routes.php` line 65 — `Broadcast::routes()` (`/api/v1/broadcasting/auth`): framework broadcasting auth, provided by Reverb in v2, not an app endpoint.
- `Rest/Routes.php` lines 390, 392 — `users/make-admin` and `add-points` are commented out; they are not routes. Points belong to the later Loyalty module (ADR 0015).
- `routes/web.php` — only the welcome page; nothing in scope.
- Guest order attach at first login (ADR 0017) is login behavior inside existing endpoints, not a new route.
