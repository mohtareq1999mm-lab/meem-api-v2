# Accounts routes (draft, owner approval pending)

Total: 43 routes, all under `/api/v1`. Count produced by the script that generated this table.

By module: Access 7, Audit 1, Auth 18, Users 17

| # | Method | URL | Name | Limiter | Auth | Module |
|---|---|---|---|---|---|---|
| 1 | POST | /api/v1/auth/register | auth.register | login | none | Auth |
| 2 | POST | /api/v1/auth/phone/verify | auth.phone.verify | otp | none | Auth |
| 3 | POST | /api/v1/auth/phone/resend | auth.phone.resend | otp | none | Auth |
| 4 | POST | /api/v1/auth/login | auth.login | login | none | Auth |
| 5 | POST | /api/v1/auth/otp/send | auth.otp.send | otp | none | Auth |
| 6 | POST | /api/v1/auth/otp/login | auth.otp.login | otp | none | Auth |
| 7 | GET | /api/v1/auth/social/google/redirect | auth.social.redirect | login | none | Auth |
| 8 | GET | /api/v1/auth/social/google/callback | auth.social.callback | login | none | Auth |
| 9 | POST | /api/v1/auth/social/google/exchange | auth.social.exchange | login | none | Auth |
| 10 | POST | /api/v1/auth/password/forgot | auth.password.forgot | sensitive | none | Auth |
| 11 | POST | /api/v1/auth/password/verify-code | auth.password.verify | sensitive | none | Auth |
| 12 | POST | /api/v1/auth/password/reset | auth.password.reset | sensitive | none | Auth |
| 13 | POST | /api/v1/auth/logout | auth.logout | authenticated | token | Auth |
| 14 | POST | /api/v1/auth/logout-all | auth.logout_all | authenticated | token | Auth |
| 15 | GET | /api/v1/auth/devices | auth.devices.index | authenticated | token | Auth |
| 16 | DELETE | /api/v1/auth/devices/{id} | auth.devices.destroy | authenticated | token | Auth |
| 17 | POST | /api/v1/admin/auth/login | admin.auth.login | login | none | Auth |
| 18 | POST | /api/v1/admin/auth/logout | admin.auth.logout | admin | token (admin) | Auth |
| 19 | GET | /api/v1/me | me.show | authenticated | token | Users |
| 20 | PATCH | /api/v1/me | me.update | authenticated | token | Users |
| 21 | POST | /api/v1/me/phone/change | me.phone.change | sensitive | token | Users |
| 22 | POST | /api/v1/me/phone/confirm | me.phone.confirm | sensitive | token | Users |
| 23 | POST | /api/v1/me/email/change | me.email.change | sensitive | token | Users |
| 24 | POST | /api/v1/me/email/confirm | me.email.confirm | sensitive | token | Users |
| 25 | POST | /api/v1/me/password/change | me.password.change | sensitive | token | Users |
| 26 | POST | /api/v1/me/deletion/request | me.deletion.request | sensitive | token | Users |
| 27 | POST | /api/v1/me/deletion/cancel | me.deletion.cancel | otp | none (OTP) | Users |
| 28 | GET | /api/v1/admin/users | admin.users.index | admin | token + permission | Users |
| 29 | GET | /api/v1/admin/users/{id} | admin.users.show | admin | token + permission | Users |
| 30 | POST | /api/v1/admin/users | admin.users.store | admin | token + super admin | Users |
| 31 | PATCH | /api/v1/admin/users/{id} | admin.users.update | admin | token + permission | Users |
| 32 | POST | /api/v1/admin/users/{id}/disable | admin.users.disable | admin | token + permission | Users |
| 33 | POST | /api/v1/admin/users/{id}/enable | admin.users.enable | admin | token + permission | Users |
| 34 | POST | /api/v1/admin/users/{id}/force-logout | admin.users.force_logout | admin | token + permission | Users |
| 35 | DELETE | /api/v1/admin/users/{id} | admin.users.destroy | admin | token + super admin | Users |
| 36 | GET | /api/v1/admin/roles | admin.roles.index | admin | token + permission | Access |
| 37 | POST | /api/v1/admin/roles | admin.roles.store | admin | token + permission | Access |
| 38 | PATCH | /api/v1/admin/roles/{id} | admin.roles.update | admin | token + permission | Access |
| 39 | DELETE | /api/v1/admin/roles/{id} | admin.roles.destroy | admin | token + permission | Access |
| 40 | GET | /api/v1/admin/permissions | admin.permissions.index | admin | token + permission | Access |
| 41 | PUT | /api/v1/admin/roles/{id}/permissions | admin.roles.permissions | admin | token + permission | Access |
| 42 | PUT | /api/v1/admin/users/{id}/roles | admin.users.roles | admin | token + permission (super admin for super_admin role) | Access |
| 43 | GET | /api/v1/admin/audit-logs | admin.audit.index | admin | token + super admin | Audit |
