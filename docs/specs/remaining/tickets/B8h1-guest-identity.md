# B8h1 — Guest identity foundation

Part of #134 (B8 orders, cart, refunds, invoices, shipments), sub-ticket of the B8h split (#165).

Guest checkout in legacy is a credential system of its own: an opaque HttpOnly cookie (browser) or an opaque
Bearer token (native mobile), both hashed at rest, with a double-submit CSRF token, an Origin allowlist, a
fail-closed rate-limit matrix and its own error envelope. B8h1 ports that whole foundation and the five
session-lifecycle routes. Everything else in B8h (cart, order reads, tracking, checkout) builds on it.

## Legacy surface (verbatim)

| Route | Legacy | Controller |
| --- | --- | --- |
| `POST /api/v1/guest/session` | `routes/api.php` 181-205 (`guest` group) | `Api\General\Guest\GuestSessionController::store` |
| `DELETE /api/v1/guest/session` | same group | `GuestSessionController::destroy` |
| `POST /api/v1/guest/mobile/session` | same group | `GuestMobileSessionController::store` |
| `POST /api/v1/guest/mobile/session/rotate` | same group | `GuestMobileSessionController::rotate` |
| `DELETE /api/v1/guest/mobile/session` | same group | `GuestMobileSessionController::destroy` |

Group middleware in legacy: `api` + `guest.origin`; each route then declares exactly ONE `GuestSurface` case
(`session_open`, `session_revoke`, `mobile_session`), which derives its limiter and its
identity / CSRF / cookie-refresh stack.

Read in full at port time: `app/Enums/GuestSurface.php` (127), `GuestCredentialDomain.php`, `GuestErrorCode.php`,
`app/Exceptions/GuestSessionRejection.php`, `app/Models/GuestIdentity.php` (60),
`app/Services/Guest/GuestCredentialService.php` (98), `GuestIdentityService.php` (413),
`GuestMobileSessionService.php` (89), `app/Http/Middleware/GuestOrigin.php` (109), `GuestSession.php` (44),
`GuestCsrf.php` (67), `GuestCookieRefresh.php` (41), `GuestRateLimit.php` (55), `EncryptCookies.php`,
`app/Providers/RateLimitServiceProvider.php`, `config/guest_checkout.php` (171), `config/cors.php`,
`resources/lang/{en,ar}/guest_checkout.php`, `app/Http/Kernel.php` 42-49 and 69-78 (group + alias names),
migrations `2026_11_11_000001_create_guest_checkout_schema.php` (211) and
`2026_11_16_000001_add_mobile_token_to_guest_identities.php` (50),
`app/Services/Guest/GuestOrderTokenService.php` (194), `app/Services/Tracking/TrackingAggregateService.php` (196).

## Ported

- `app/Enums/GuestSurface.php`, `GuestCredentialDomain.php`, `GuestErrorCode.php` — verbatim; `GuestSurface`
  keeps `limiter()`, `requiresIdentity()`, `enforcesCsrf()`, `refreshesCookie()` and the derived `middleware()`
  stack, so a new guest route is one route + one case.
- `app/Exceptions/GuestSessionRejection.php`, `app/Models/GuestIdentity.php` — verbatim, relations re-pointed at
  `Modules\Order\Models\Cart` / `Order`.
- `app/Services/Guest/GuestCredentialService.php`, `GuestIdentityService.php`, `GuestMobileSessionService.php` —
  verbatim. Keyed SHA-256 per credential domain (`browser`, `mobile`, `csrf`, `legacy`), 7-day retention,
  retention extended only by `extendRetention()` (genuine cart mutations), cookie re-queue without extension on
  the session endpoint.
- `app/Http/Middleware/GuestOrigin.php`, `GuestSession.php`, `GuestCsrf.php`, `GuestCookieRefresh.php` — verbatim.
  `GuestRateLimit.php` already existed in v2 from B8c.
- `app/Providers/RateLimitServiceProvider.php` — verbatim: the nine fail-closed guest limiters, the per-identity
  key (`guestKey()`), the per-IP 3x ceiling for `guest_checkout` / `guest_payment` / `guest_session`, and the
  per-token-hash ceiling for `guest_cancel_otp`.
- `Modules/Order/app/Http/Controllers/Guest/GuestSessionController.php`,
  `GuestMobileSessionController.php` — verbatim, extend `CoreController`, `apiResponse` envelope.
- `Modules/Order/routes/api.php`: `v1/guest` group (`api`, `guest.origin`) with the five session routes, each
  attaching its single `GuestSurface` case.
- `Modules/Order/database/migrations/2026_12_06_000009_create_guest_identity_tables.php`: `guest_identities`
  (unique `token_hash`, unique `mobile_token_hash`), `guest_idempotency_keys`, plus `carts.guest_id`
  (FK, unique, status index) and `carts.guest_expires_at` (indexed) that B8h2 needs. The `orders` guest columns
  already exist from B8c.
- `config/guest_checkout.php`, `config/cors.php`, `lang/{en,ar}/guest_checkout.php` — verbatim from legacy
  (replacing the one-key v2 stub), `lang/{en,ar}/tracking.php` — verbatim.
- `bootstrap/app.php`: aliases `guest.throttle`, `guest.csrf`, `guest.origin`, `guest.session`,
  `guest.cookie_refresh`; the `api` group gains `EncryptCookies` (prepended) and `AddQueuedCookiesToResponse`
  (appended), matching legacy `Kernel.php` 42-49.
- `bootstrap/providers.php`: `App\Providers\RateLimitServiceProvider` registered.
- `app/Exceptions/Handler.php`: the `GuestSessionRejection` branch before the `HttpException` branch plus the
  additive `code` key, so every guest rejection carries its `GuestErrorCode` in the envelope.
- `tests/Feature/Order/GuestIdentityTest.php` — 10 tests, 95 assertions.

## Deviations (numbered)

1. **Namespaces.** `Marvel\Database\Models\Order` → `Modules\Order\Models\Order`; controllers live in
   `Modules\Order\Http\Controllers\Guest`; `GuestIdentity` stays in `App\Models` (shared credential model, like
   the other cross-module models).
2. **Cookie transport on API routes.** Legacy `Kernel.php` applied `EncryptCookies` and
   `AddQueuedCookiesToResponse` to its `api` group; v2's `api` group had neither, so queued guest cookies were
   never attached to responses and incoming cookies never decrypted. Both are now on the v2 `api` group, and
   `app/Http/Middleware/EncryptCookies.php` is a verbatim port whose `$except` (plus an `isDisabled()` override
   driven by `GuestIdentityService::cookieName()` / `csrfCookieName()`) keeps `meem_guest` and
   `meem_guest_csrf` unencrypted for double-submit. Confidentiality is unchanged: HttpOnly + Secure +
   SameSite, and only a keyed hash is stored.
3. **Provider registration.** v2 has no legacy provider list; `RateLimitServiceProvider` is registered in
   `bootstrap/providers.php`.
4. **Migrations merged.** Legacy split the schema across `2026_11_11_000001` and `2026_11_16_000001`; v2 ships
   the final column set in one module migration. `orders` guest columns are already in the B8c order migration.
5. **Two B8h3 files land early.** `app/Services/Guest/GuestOrderTokenService.php` and
   `app/Services/Tracking/TrackingAggregateService.php` (plus `lang/{en,ar}/tracking.php`) are ported here
   because `RateLimitServiceProvider` references `GuestOrderTokenService::hash()` for the per-token OTP ceiling
   and CI runs PHPStan across the whole app. Their behavioral tests belong to B8h3; nothing in B8h1 calls them.
6. **`TrackingAggregateService::result()` removed.** Legacy keeps an unused private `result()` next to
   `terminalResult()`; PHPStan flags unused private methods. No behavior change.
7. **Guest responses are `Cache-Control: no-store, private`.** `GuestOrigin` sets `no-store` and the framework
   appends `private`; pinned in the test.
8. **Test transport.** JSON test requests carry cookies only with `withCredentials()`, and the two guest cookies
   are sent with `withUnencryptedCookie()` to emulate the browser (they are excepted from encryption). Both are
   test-harness facts, not runtime differences.

## Behaviour pinned by the tests

- `POST /guest/session` mints an identity, returns `data.guest.expires_at`, `data.csrf_token` and the cookie
  metadata (`path=/api`, `ttl_days=7`, `http_only=true`), and the raw credential appears in no JSON field.
- Re-opening the session with the credential re-queues both cookies without extending retention and without
  creating a second identity.
- `DELETE /guest/session` revokes idempotently and clears both cookies, including with no identity at all.
- A cookie-authenticated state change without a matching `X-CSRF-Token` is 419 `csrf_failed`, and a wrong header
  is 419 too; the identity survives both.
- `guest.origin` rejects an Origin outside `cors.allowed_origins` with 403 `origin_not_allowed`, accepts the
  exact allowed origin, and never lets `*` authorize guest traffic.
- Mobile: `POST /guest/mobile/session` returns 201 with a one-time Bearer token and no cookies; a usable
  credential re-presented is 409 `mobile_session_exists`; `rotate` kills the old token immediately; `DELETE`
  revokes the identity and clears `mobile_token_hash`.
- Cookie + Bearer presented together is 401 `credential_conflict`, never a silent pick.
- Credential hashes are domain-separated, and the nine guest limiters plus the surface stack are registered.

## Verification

- `pest tests/Feature/Order/GuestIdentityTest.php` — 10 passed, 95 assertions.
- Full suite locally: 1226 warnings (missing `.env` file notice), 0 failures except `EnvironmentTest`, which
  asserts PHP >= 8.5 and the local static PHP is 8.4 (CI runs 8.5).
- `phpstan analyse` (whole app, level 5): clean. `pint --test`: 979 files clean.
