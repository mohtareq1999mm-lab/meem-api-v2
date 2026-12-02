# T1c: User model, accounts relations only (issue #21)

Owner decision 2026-12-03 (option أ): port the legacy User model with accounts relations only. Each later module ticket adds its own relations and ticks the checklist below. Blocks T2-T12.

## What
`Modules\Users\Models\User` (legacy `Marvel\Database\Models\User`) plus `Address`, the `UserRolesUpdated` event, `UserFactory`, the `users` media disk, `config/media-library.php`, and `AUTH_MODEL` pointing to the new class. The scaffold `App\Models\User` is removed.

## Legacy sources read

| Legacy source | Lines | New file | Result |
|---|---|---|---|
| `packages/marvel/src/Database/Models/User.php` | 1-384 | `Modules/Users/app/Models/User.php` | traits, fillable, hidden, casts, appends, `order` global scope, role overrides, `email_verified`, verification notification, `address()`, `verifyOneTimePassword()`, broadcast channel, `user-image` collection copied; other relations deferred (checklist) |
| `packages/marvel/src/Database/Models/Address.php` | 1-45 | `Modules/Users/app/Models/Address.php` | namespace swap; `governorate()` deferred |
| `app/Events/UserRolesUpdated.php` | 1-12 | `app/Events/UserRolesUpdated.php` | namespace swap only |
| `database/factories/UserFactory.php` | all | `database/factories/UserFactory.php` | namespace swap only |
| `config/filesystems.php` `users` disk | 74-79 | `config/filesystems.php` | same disk |
| `config/media-library.php` | all | `config/media-library.php` | copied, Pint style only |

## Deviations
- S11: Pint reordered traits/imports in the model. No logic change.
- S12: `phpstan.neon` ignores three legacy-shaped findings for the User model (docblock array types, magic `type`, `method_exists` guard).
- S13: Namespace moved from `Marvel\Database\Models` to `Modules\Users\Models` (ADR 0018: Users owns the users table).
- S14: Legacy quirk pinned by a test: `syncRoles()` fires `UserRolesUpdated` twice because the trait calls the overridden `assignRole()`.

## User model parity checklist (running)
Legacy relation/method, owner ticket, status.

- [x] `address()` (T4 uses it)
- [ ] `profile()` (T2 update): Profile model and table
- [ ] `preference()`: UserPreference model and table
- [ ] `providers()` (T10 social login): Provider model and table
- [ ] `cart()`, `orders()`, `loadLastOrder()`, `conversations()`, `wallet()`, `refunds()`, `reviews()`, `questions()`: Orders/Cart/Wallet/Reviews modules
- [ ] `shops()`, `managed_shop()`, `follow_shops()`, `payment_gateways()`, `faqs()`, `terms_and_conditions()`: Shops/Content modules
- [ ] `coupons()`, `coupon()`, `couponUsages()`, `couponClaims()`, `metrics()`: Coupons/Analytics modules
- [ ] `warehouses()`: Fulfillment module
- [ ] `LogUserRolesUpdated` listener (audits the event): T11 Audit
- [ ] `Address::governorate()`: Governorates module

## Tests
`tests/Feature/Users/UserModelTest.php` (feature + database): fillable/hidden/appends/guard, email_verified, order scope, soft delete, address relation, role events, broadcast channel, media collection disk, OTP verify wrapper, Sanctum tokens.
