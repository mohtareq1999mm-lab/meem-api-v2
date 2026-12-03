# T10: Auth: social login (issue #15)

Status: implemented.

## What
Four legacy routes under `/api/v1`, in the `Auth` module (ADR 0018), inside the legacy `throttle:login` + `lang` group:

| Method | URL | Legacy route line |
|---|---|---|
| GET | `/api/v1/social/redirect` | 77 |
| POST | `/api/v1/social/exchange` | 78 |
| GET | `/api/v1/social/{provider}` | 79 |
| GET | `/api/v1/social/{provider}/callback` | 80 |

Route count after this ticket: 45 of 45.

## Legacy sources read

| Legacy | Lines | New file |
|---|---|---|
| `Http/Controllers/SocialController.php` | 1-318 | `Modules/Auth/app/Http/Controllers/SocialController.php` |
| `Http/Requests/SocialLoginExchangeRequest.php` | 1-20 | `Modules/Auth/app/Http/Requests/SocialLoginExchangeRequest.php` |
| `Database/Models/Provider.php` | 1-25 | `Modules/Users/app/Models/Provider.php` |
| `Database/Models/SocialLoginCode.php` | 1-30 | `Modules/Users/app/Models/SocialLoginCode.php` |
| `Database/Models/User.php` | 232-235 (`providers()`) | `Modules/Users/app/Models/User.php` |
| `database/migrations/2026_08_03_000001_create_providers_table.php` | 1-end | `Modules/Users/database/migrations/2026_12_03_130000_create_providers_table.php` |
| `database/migrations/2026_08_03_000002_create_social_login_codes_table.php` | 1-end | `Modules/Users/database/migrations/2026_12_03_130100_create_social_login_codes_table.php` |
| `packages/marvel/config/services.php` | 33-43 | `config/services.php` |
| `packages/marvel/config/shop.php` | 50-56 | `config/shop.php` |
| `Rest/Routes.php` | 73, 77-80 | `Modules/Auth/routes/api.php` |

## Deviations
- S49: `laravel/socialite` `^5.33` replaces legacy's `5.10.0`, which requires Guzzle ^6|^7 and cannot install beside
  Guzzle 8 (Laravel 13). Same major and the same API the ported controller uses (ADR 0033).
- S50: the controller lives in `Modules\Auth` and resolves the `PostAuthentication` contract (ADR 0029) instead of
  calling `App\Services\Customer\PostAuthenticationService` directly.
- S51: the legacy `shop.social_login` block is added to the existing `config/shop.php` (it already carries the
  keys `constants.php` reads); no existing key changes.
- S52: `SocialLoginCode` carries `@property` docblocks for Larastan, and `SocialController` has one PHPStan ignore
  for `stateless()`, which the Socialite contract does not declare but the runtime driver provides. Both are
  annotations only; no behavior changes.

## Legacy quirks pinned by tests
- Only `google` and `facebook` are accepted; anything else throws the legacy `PLEASE_LOGIN_USING_FACEBOOK_OR_GOOGLE`
  exception (500 through the handler).
- The callback URL is always the configured `services.{provider}.redirect`; a missing or non-string value fails
  safely with the generic social-login failure instead of a request-derived URL, and must be HTTPS in production.
- `type`/`state` decides the client: `mobile` gets JSON with the 64-char code, `web` (or anything unknown) is
  redirected to the frontend with `?code=`.
- Accounts are matched by provider identity first, then by email with `firstOrCreate` (marking the email verified),
  else created without an email. The provider row is written only when the identity is new.
- `exchange` never consumes the code: the same code can be exchanged repeatedly until `expires_at`, and an expired
  or unknown code answers 400 `Invalid or expired authorization code.` with `success: false`.
- The exchange response is not the ApiResponse envelope: `{success, message, token, token_type, user}`.
- An ineligible account (not an active customer) is rejected with the generic social-login failure before any
  provider identity or code is written.

## Tests
`tests/Feature/Auth/SocialLoginTest.php` (11 tests): redirect URL, the backwards-compatible alias, an unsupported
provider, an unconfigured callback URL, mobile callback (code + provider link), web callback redirect, reuse of a
known provider identity, exchange success and reuse, unknown code, expired code, and validation.

Line-by-line check: the controller and both models were copied from legacy and compared after Pint; only
namespaces, the contract call, the config file location and annotations differ.
