# 0039. Drop HomeService from the plan

- Status: accepted
- Date: 2026-12-03
- Owner decision: "لا امسحو" (no, delete it) in reply to the HomeService question, relayed by main 5:42 PM

## Context

C1 needed `App\Services\General\HomeService::clearCache()` because the legacy
`CurrencyService::invalidatePriceCaches()` calls it after every currency write, and the class
did not exist in v2. The port therefore shipped a minimal HomeService (only `clearCache()`,
its cache-key constants and `activeCurrencyCodes()`) plus the `App\Enums\Channel` enum it
iterates — deviation S2 in the C1 ticket doc.

Tracing the legacy usage showed that the home layer is effectively dead on the public surface:
`HomeController::index()` has no route in the legacy app, only `GET /api/v1/general/nav-data`
is registered, and the aggregate payload is reachable only through internal calls.

The owner's answer to the question of what to do with HomeService is to delete it.

## Decision

- Remove `app/Services/General/HomeService.php` and `app/Enums/Channel.php` from v2.
- Remove the `HomeService::clearCache()` call and its import from
  `Modules/Currency/app/Services/CurrencyService.php`.
- Do not port HomeService, or any home aggregate payload, in a later module. If a home
  surface is ever built, it comes with its own cache invalidation and is not a port.

## Consequences

- Currency writes still invalidate every cache this module owns: `invalidatePriceCaches()`
  keeps its `HasCache` tag flush (`CURRENCIES`, `PRODUCTS`, the per-product-strategy tags and
  optionally `SETTINGS`) and `forgetRateCache()`.
- What is lost relative to legacy: a currency write no longer clears home-page cache keys.
  Nothing in v2 reads those keys, because the home layer does not exist, so there is nothing
  to clear. When a home surface is built it must subscribe to currency changes itself.
- `App\Enums\Channel` is removed with it; it existed in v2 only to serve `clearCache()`.
- The C1 deviation S2 is superseded by this ADR.

## Addendum (M10, 2026-12-05)

`GET v1/general/nav-data` is a live legacy route, so v2 serves it. Its logic lives in `App\Services\General\NavDataService`
(nav-bar cache key plus the category tree). No class or name `HomeService` is reintroduced and no home aggregate
payload is built. The first M10 merge briefly shipped this code under the old class name; the follow-up PR renamed it.
