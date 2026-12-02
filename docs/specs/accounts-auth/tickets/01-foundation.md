# T1: Foundation (issue #6)

Spec: issue #4. Blocks all other tickets.

## What
Four modules (Users, Auth, Access, Audit), the legacy tables for users, addresses, tokens, roles/permissions and media, the legacy response helper and notice translator, the `lang` middleware, and the throttle middleware with the `otp` limiter.

## Why
Every route ticket needs the same base: modules to put code in, the same tables, the same JSON shape and the same locale and throttle behavior as legacy (parity port, owner direction 2026-12-02).

## Alternatives considered
- One migration per legacy ALTER (users has 4 legacy migrations). Rejected: the new database starts empty, so one migration with the final schema gives the same table with less noise. Column list and keys are asserted by a test.
- Defining `login`, `sensitive`, `authenticated`, `admin` limiters (the draft of this ticket said "defined and enabled"). Rejected after reading the source: in legacy they are commented out. Parity means leaving them undefined. See deviation D3.

## Legacy sources read (file, lines) and where they went

| Legacy source | Lines read | New file | Result |
|---|---|---|---|
| `packages/marvel/src/Traits/ApiResponse.php` | 1-32 (all) | `app/Traits/ApiResponse.php` | identical logic; namespace `App\Traits`; calls `App\Support\NoticeTranslator` |
| `packages/marvel/src/Support/NoticeTranslator.php` | 1-93 (all) | `app/Support/NoticeTranslator.php` | identical logic |
| `app/Http/Middleware/CheckLangMiddleware.php` | 1-52 (all) | `app/Http/Middleware/CheckLangMiddleware.php` | identical logic; comments shortened |
| `app/Http/Middleware/PolicyThrottle.php` | 1-130 (all) | `app/Http/Middleware/PolicyThrottle.php` | identical logic |
| `app/Http/Middleware/BypassThrottle.php` | 1-20 | `app/Http/Middleware/BypassThrottle.php` | identical |
| `app/Http/Middleware/GuestRateLimit.php` | 1-75 | `app/Http/Middleware/GuestRateLimit.php` | identical |
| `app/Http/Kernel.php` | 55-82 (aliases) | `bootstrap/app.php` | aliases `throttle`, `throttle.failclosed`, `lang` |
| `app/Providers/AppServiceProvider.php` | 170-290 | `app/Providers/AppServiceProvider.php` | only the active `otp` limiter (lines 266-268) |
| `app/Providers/RouteServiceProvider.php` | 40-125 | none | `configureRateLimiting()` call is commented out in legacy (line 48), so nothing is ported |
| `config/app.php` | 52, 93, 107, 120 | `config/app.php` | `locale` ar, `supported_locales`, `disable_rate_limiting` |
| `packages/marvel/config/shop.php` | 33 | `config/shop.php` | `app_notice_domain` only |
| `resources/lang/{ar,en}/message.php` | ar 12, 702; en 253, 791 | `lang/{ar,en}/message.php` | only the keys the foundation uses |
| `resources/lang/{ar,en}/guest_checkout.php` | line 25 | `lang/{ar,en}/guest_checkout.php` | `rate_limited` only |
| `database/migrations/2014_10_12_000000_create_users_table.php` | 1-40 | `Modules/Users/.../create_users_table.php` | merged with the 3 later users migrations (D1) |
| `2026_09_06_114430_make_users_email_nullable.php` | 1-44 | same file | `email` nullable, still unique |
| `2026_09_23_000007_add_warehouse_to_users.php` | 1-26 | same file | `warehouse_id` without FK (D2) |
| `2026_09_22_100006_add_candidate_selection_indexes.php` | 10-38 | same file | users part only: index on `created_at` (customer_metrics part belongs to a later module) |
| `packages/marvel/database/migrations/2020_06_02_051901_create_marvel_tables.php` | 371-379 | `Modules/Users/.../create_address_table.php` | address table |
| `2026_09_28_000001_add_governorate_id_to_address_table.php` | 1-55 | same file | `governorate_id` + index, no FK (D2) |
| `packages/marvel/database/migrations/2020_04_17_194830_create_permission_tables.php` | 1-115 | `Modules/Access/.../create_permission_tables.php` | identical (includes `roles.display_name`); anonymous class |
| `packages/marvel/database/migrations/2020_10_26_163529_create_media_table.php` | 1-40 | `Modules/Users/.../create_media_table.php` | identical; anonymous class |
| `database/migrations/2019_12_14_000001_create_personal_access_tokens_table.php` | 19-30 | `Modules/Auth/.../create_personal_access_tokens_table.php` | identical |

## Deviations (every one)
- D1: users table is one migration with the final columns, not four. Same columns, same keys (test `SchemaTest`).
- D2: `users.warehouse_id` and `address.governorate_id` have no foreign key. The warehouses and governorates tables belong to later modules. The FKs are added when those modules are ported.
- D3: ticket text said limiters `login`, `sensitive`, `authenticated`, `admin` would be defined and enabled. Legacy has them commented out; only `otp` (3 per minute per IP) is active. With `DISABLE_RATE_LIMITING` true (the legacy default) the `throttle` alias lets everything through; with it false, routes naming an undefined limiter fail with an exception, as in legacy. Ported as is and covered by a test. Enabling real limits is Phase 2.
- D4: default Laravel migration for `password_reset_tokens` and `sessions` removed; legacy has neither (legacy uses `password_resets`, which is ported in the password-reset ticket). `.env.example` `SESSION_DRIVER` changed from `database` to `file` because the sessions table is gone.
- D5: `APP_LOCALE` default is `ar` as in legacy (`.env.example`, `config/app.php`, `phpunit.xml`).
- D6: Module scaffolding from nwidart trimmed (no views, assets, web routes, placeholder controllers).
- D7: `phpstan.neon` ignores two legacy-shaped findings (`function.alreadyNarrowedType` in CheckLangMiddleware, `trait.unused` for ApiResponse until controllers use it).
- D8: In legacy the in-process locale after an unsupported `lang` header equals whatever `App::setLocale` set earlier in the same process (Laravel writes it to config). One request per process hides this in php-fpm. Not changed.

## Test types used
- Feature (HTTP through real routes): `CheckLangMiddlewareTest`, `ThrottlePolicyTest`.
- Unit-level behavior of classes: `ApiResponseTest`, `NoticeTranslatorTest`.
- Database/migration: `SchemaTest`.
- Policy: throttle policy (bypass vs fail-closed) in `ThrottlePolicyTest`.
- Module registration: `ModulesTest`.
- Not applicable here: validation, integration with SMS/social, parity gate (later tickets).
