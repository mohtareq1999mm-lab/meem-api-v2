# C1: Currencies (8 routes)

Status: in progress. Decisions accepted by the owner 2026-12-03 1:23 PM ("اعمل نفس الي هناك وحدث" = do the same as the legacy there and update), legacy parity on all four open questions: Geo+Currency split (ADR 0034), HasCache/FrontendResource port (ADR 0035), orders migrations deferred (ADR 0036), legacy App\Audit wrapper ported (ADR 0037).

## What

`apiResource('currencies')` (5 routes) plus `POST currencies/{id}/set-base`, `POST currencies/{id}/set-catalog`, `PATCH currencies/{id}/rate-mode`, under `/api/v1` inside the legacy admin group (`auth:sanctum`, `throttle:admin`, `lang`).

Unlike geo, the legacy currency stack lives in the application tree, not in `packages/marvel`:

| Legacy | Lines | Notes |
|---|---|---|
| `app/Models/Currency.php` | 93 | soft deletes, translatable name/symbol/country_name, base/catalog flags, rate mode |
| `app/Models/CurrencyRate.php` | 35 | per-pair rates with provenance |
| `app/Services/Currency/CurrencyService.php` | 554 | store/update/delete, set base, set catalog, set rate mode |
| `app/Services/Currency/CurrencyConversionService.php` | 69 | conversion between currencies |
| `app/Services/Currency/CurrencyRateService.php` | 131 | rate lookup and storage |
| `app/Services/Currency/ExchangeRateSyncService.php` | 320 | provider sync |
| `app/Services/Currency/UserCurrencyPreferenceService.php` | 96 | per-user preference |
| `app/Services/Currency/Providers/FrankfurterProvider.php` | 230 | plain HTTP against `config('currency.*')` |
| `app/Exceptions/Currency*.php`, `ExchangeRate*.php` | 7 files | mapped to 409/422 by the controller |
| `app/Enums/RateMode.php`, `RateSource.php` | | rate mode and provenance |
| `app/Http/Requests/Currency/*` | 5 files | store/update/rate-mode/rate store+update |
| `packages/marvel/src/Http/Resources/Currency/*` | 3 files | CurrencyResource, CurrencyRateResource, CurrencyCollection |
| `packages/marvel/database/migrations/2026_08_10_000002_create_currencies_table.php` | | currencies table |
| `packages/marvel/database/migrations/2026_08_10_000003_create_currency_rates_table.php` | | currency_rates table |

## Full dependency map (read 2026-12-03)

The services pull in more of the legacy application tree than the controller shows:

| Dependency | Legacy | Why the currency stack needs it |
|---|---|---|
| `App\Audit\ActivityAuditService` | `app/Audit/ActivityAuditService.php` | currency writes are audited |
| `App\Audit\ActivityContext`, `ActivitySnapshot`, `ActivityRedactor`, `ActorResolver` | `app/Audit/*` | audit plumbing the service depends on |
| `App\Contracts\ExchangeRateProviderInterface` | `app/Contracts/ExchangeRateProviderInterface.php` | provider contract for the sync service |
| `App\DTOs\CurrencyConversionResult`, `ExchangeRateSnapshot` | `app/DTOs/*` | conversion and sync payloads |
| `App\Models\UserPreference` | `app/Models/UserPreference.php` + `2026_08_11_000002_create_user_preferences_table.php` | per-user currency preference |
| `Marvel\Database\Models\Settings` | `packages/marvel/src/Database/Models/Settings.php` | default/base currency settings |
| `config/currency.php` | `config/currency.php` | provider config, cache TTLs, sync window |

So C1 is not just the currency files: it brings the audit service (or a port of it), the provider contract, two DTOs, the user preferences model and table, the settings model, and the currency config. v2 has `spatie/laravel-activitylog` (ADR 0020) but not the legacy `App\Audit` wrapper. Owner decision (2026-12-03 1:23 PM): port the legacy `App\Audit` wrapper as-is (ADR 0037), so `app/Audit/*` and `App\Jobs\LogActivityJob` join the shared kernel with this ticket.

## Open dependency: three migrations touch the `orders` table

These legacy migrations add currency columns to tables v2 does not have yet (orders arrive in a much later module):

- `2026_08_10_000004_add_currency_columns_to_orders_table.php`
- `2026_08_11_000001_add_catalog_currency_code_to_orders_table.php`
- `2026_08_11_000003_add_currency_snapshot_columns_to_order_products_table.php`
- `2026_09_22_000001_add_legacy_currency_status_to_orders_table.php`

Also `2026_09_08_000004` and `2026_09_08_000005` add rate-sync and provenance columns to `currencies` / `currency_rates`, which is fine now.

Decision (owner answered 2026-12-03 1:23 PM: option أ, recorded in ADR 0036):

- **أ. Port the currencies and currency_rates migrations now, defer the four orders-table migrations to the orders module (chosen).** C1 and C2 stay self-contained and green; the orders module replays those four migrations against its own table when it lands.
- ب. Port all currency migrations now, creating a minimal `orders`/`order_products` table just to hold the columns. Fast to write, but it invents order schema outside the orders module and the orders port would then have to reconcile it.
- ج. Hold the whole currency module until the orders module is ported. Keeps ordering strict, but blocks 13 routes and the checkout pricing layer behind a much larger module.

## Quirks to pin (from the controller read)

- `index` clamps `limit` to 1..100, sorts by `sort_order` then `code`, and returns a hand-built pagination envelope (`data`, `page`, `current_page`, `from`, `to`, `last_page`, `path`, `per_page`, `total`, `next_page_url`, `prev_page_url`, `last_page_url`, `first_page_url`) inside `data`, not the framework's.
- `show`, `update`, `destroy`, `setBase`, `setCatalog`, `setRateMode` all use `withTrashed()`, so a soft-deleted currency is still reachable by id.
- `store` answers 200, not 201.
- `destroy` maps `CurrencyInUseException` to 409 with one of two distinct notices (base currency vs in use).
- `setBase` maps inactive → 422 `CURRENCY_INACTIVE`, missing rate → 422 `EXCHANGE_RATE_NOT_FOUND`, in-use → 409.
- `setRateMode` collapses four exception types into one 422 `EXCHANGE_RATE_NOT_FOUND`.

## Next step

Port in this order: enums + exceptions + models + the two safe migrations, then `CurrencyService` + `CurrencyConversionService` + `CurrencyRateService`, then requests/resources/controller, then tests.

## Port complete (2026-12-03)

Branch `c1-currencies`. Every file below was opened in `/tmp/catch` at port time; line ranges are the legacy file's full extent unless noted.

### Legacy sources and v2 targets

| Legacy source (`/tmp/catch`) | Lines | v2 target |
| --- | --- | --- |
| `packages/marvel/src/Rest/Routes.php` | 250-254 | `Modules/Currency/routes/api.php` (8 routes, admin group: `auth:sanctum`, `throttle:admin`, `lang`) |
| `packages/marvel/src/Http/Controllers/CurrencyController.php` | 1-199 | `Modules/Currency/app/Http/Controllers/CurrencyController.php` |
| `app/Models/Currency.php` | 1-93 | `Modules/Currency/app/Models/Currency.php` |
| `app/Models/CurrencyRate.php` | 1-35 | `Modules/Currency/app/Models/CurrencyRate.php` |
| `app/Models/UserPreference.php` | 1-25 | `Modules/Currency/app/Models/UserPreference.php` |
| `app/Enums/RateMode.php` | 1-9 | `Modules/Currency/app/Enums/RateMode.php` |
| `app/Enums/RateSource.php` | 1-10 | `Modules/Currency/app/Enums/RateSource.php` |
| `app/Services/Currency/CurrencyService.php` | 1-554 | `Modules/Currency/app/Services/CurrencyService.php` |
| `app/Services/Currency/CurrencyRateService.php` | 1-131 | `Modules/Currency/app/Services/CurrencyRateService.php` |
| `app/Services/Currency/CurrencyConversionService.php` | 1-69 | `Modules/Currency/app/Services/CurrencyConversionService.php` |
| `app/Services/Currency/ExchangeRateSyncService.php` | 1-320 | `Modules/Currency/app/Services/ExchangeRateSyncService.php` |
| `app/Services/Currency/UserCurrencyPreferenceService.php` | 1-96 | `Modules/Currency/app/Services/UserCurrencyPreferenceService.php` |
| `app/Services/Currency/Providers/FrankfurterProvider.php` | 1-230 | `Modules/Currency/app/Services/Providers/FrankfurterProvider.php` |
| `app/Contracts/ExchangeRateProviderInterface.php` | 1-15 | `Modules/Currency/app/Contracts/ExchangeRateProviderInterface.php` |
| `app/DTOs/CurrencyConversionResult.php` | 1-18 | `Modules/Currency/app/DTOs/CurrencyConversionResult.php` |
| `app/DTOs/ExchangeRateSnapshot.php` | 1-20 | `Modules/Currency/app/DTOs/ExchangeRateSnapshot.php` |
| `app/Exceptions/CurrencyInUseException.php` | 1-42 | `Modules/Currency/app/Exceptions/CurrencyInUseException.php` |
| `app/Exceptions/CurrencyInactiveException.php` | 1-15 | same name |
| `app/Exceptions/CurrencyMismatchException.php` | 1-13 | same name |
| `app/Exceptions/CurrencyRateNotFoundException.php` | 1-15 | same name |
| `app/Exceptions/ExchangeRateApiDisabledException.php` | 1-7 | same name |
| `app/Exceptions/ExchangeRateProviderException.php` | 1-9 | same name |
| `app/Exceptions/ExchangeRateValidationException.php` | 1-9 | same name |
| `app/Http/Requests/Currency/StoreCurrencyRequest.php` | 1-39 | `Modules/Currency/app/Http/Requests/StoreCurrencyRequest.php` |
| `app/Http/Requests/Currency/UpdateCurrencyRequest.php` | 1-31 | `Modules/Currency/app/Http/Requests/UpdateCurrencyRequest.php` |
| `app/Http/Requests/Currency/StoreCurrencyRateRequest.php` | 1-22 | `Modules/Currency/app/Http/Requests/StoreCurrencyRateRequest.php` |
| `app/Http/Requests/Currency/UpdateCurrencyRateRequest.php` | 1-20 | `Modules/Currency/app/Http/Requests/UpdateCurrencyRateRequest.php` |
| `app/Http/Requests/Currency/UpdateCurrencyRateModeRequest.php` | 1-37 | `Modules/Currency/app/Http/Requests/UpdateCurrencyRateModeRequest.php` |
| `packages/marvel/src/Http/Resources/Currency/CurrencyResource.php` | 1-38 | `Modules/Currency/app/Http/Resources/CurrencyResource.php` |
| `packages/marvel/src/Http/Resources/Currency/CurrencyCollection.php` | 1-35 | `Modules/Currency/app/Http/Resources/CurrencyCollection.php` |
| `packages/marvel/src/Http/Resources/Currency/CurrencyRateResource.php` | 1-28 | `Modules/Currency/app/Http/Resources/CurrencyRateResource.php` |
| `database/migrations/2026_08_10_000002_create_currencies_table.php` | 1-31 | `Modules/Currency/database/migrations/` |
| `database/migrations/2026_08_10_000003_create_currency_rates_table.php` | 1-27 | same |
| `database/migrations/2026_08_11_000002_create_user_preferences_table.php` | 1-28 | same |
| `database/migrations/2026_09_08_000004_add_rate_sync_fields_to_currencies_table.php` | 1-61 | same |
| `database/migrations/2026_09_08_000005_add_rate_provenance_to_currency_rates_table.php` | 1-23 | same |
| `app/Audit/{ActivityAuditService,ActivityContext,ActivityRedactor,ActivitySnapshot,ActorResolver}.php` | 1-183 / 1-82 / 1-69 / 1-75 / 1-43 | `app/Audit/` (ADR 0037) |
| `app/Jobs/LogActivityJob.php` | 1-27 | `app/Jobs/LogActivityJob.php` |
| `app/Services/Payment/CurrencyPrecision.php` | 1-60 | `app/Services/Payment/CurrencyPrecision.php` (legacy namespace kept) |
| `config/currency.php` | 1-33 | `config/currency.php` |

### Deviations (all deliberate, none change an HTTP contract)

- **S1. `app/Models/Settings.php` is minimal.** Legacy Settings carries extra accessors and relations for modules v2 does not have. The port keeps `options` (array cast) plus the two helpers the currency stack reads (`getOption`, `setOption`). Everything else returns with its module.
- **S2 (superseded 2026-12-03, see ADR 0039). `app/Services/General/HomeService.php` was minimal.** Legacy `HomeService::clearCache()` is called by `CurrencyService` after every currency write, so the class had to exist. Only `clearCache()`, its three key constants and `activeCurrencyCodes()` are ported (legacy lines 432-506, plus the `App\Enums\Channel` enum it iterates). The home-rendering methods depend on product/category/banner/coupon models that arrive later.

  **Update 2026-12-03 (later):** the owner removed HomeService from the plan entirely ("لا امسحو", relayed 5:42 PM). The class, its `App\Enums\Channel` dependency and the call in `CurrencyService::invalidatePriceCaches()` are deleted in ADR 0039. Currency writes still invalidate their own caches through the `HasCache` tag flush and `forgetRateCache()`; nothing in v2 reads home cache keys.
- **S3. `CurrencyService::hasFinancialOrders()` returns `false`.** Legacy queries `Order::` to refuse deleting a currency that orders depend on. Orders do not exist yet (ADR 0036), so the guard is inert and always allows the delete. It must be reconnected when the orders module lands, together with the four deferred migrations.
- **S4. `2026_12_03_000001_create_settings_table.php` is new.** Legacy already had a `settings` table from an earlier migration outside the currency stack; v2 had none, and `set-base` / `set-catalog` read `Settings::options`.
- **S5. Four orders-table currency migrations are deferred** (`2026_08_10_000004`, `2026_08_11_000001`, `2026_08_11_000003`, `2026_09_22_000001`). Owner decision, ADR 0036.

### Pinned quirks (each has a test)

- `index` returns a hand-built pagination envelope inside `data` (`data`, `page`, `current_page`, `from`, `to`, `last_page`, `path`, `per_page`, `total`, `next_page_url`, `prev_page_url`, `last_page_url`, `first_page_url`), not the framework's paginator.
- `index` clamps `limit` to 1..100 (500 → 100, 0 → 1) and orders by `sort_order` then `code`.
- `store` answers **200**, not 201.
- `store` upper-cases the submitted code.
- `show`, `update`, `destroy`, `setBase`, `setCatalog`, `setRateMode` all resolve through `withTrashed()`, so a soft-deleted currency is still reachable by id.
- `destroy` answers 409 for the base currency and 409 for a currency that has rates (two distinct notices).
- `setBase` maps inactive → 422, missing rate → 422, in-use → 409.
- `setCatalog` maps inactive → 422.
- `setRateMode` collapses four exception types into one 422 and requires `manual_rate` when `mode=manual`.
- Name/symbol/country fields come back as `{ar,en}` maps (the resource always translates, unlike the geo resources that only translate on `*.show`).
- `index` search runs `LIKE` over `code`, `numeric_code` and the extracted JSON fields. On MySQL the extracted JSON values are compared with a binary collation, so name/symbol/country matching is case-sensitive there while `code` stays case-insensitive; on sqlite everything matches case-insensitively. The port keeps the legacy expression as-is, so this difference is the legacy behaviour on MySQL.
- MySQL normalises JSON object key order in responses (`ar` before `en`); sqlite keeps insertion order. Tests compare translated maps order-insensitively.

### Tests

`tests/Feature/Currency/CurrencyRoutesTest.php` — 28 tests / 101 assertions: the 401 matrix, the per-route 403 permission matrix (8 routes × own permission), envelope and clamp, filters (code / is_active / sort_order / search), store + validation + duplicate code, show/update/delete with `withTrashed`, base and in-use delete conflicts, set-base and set-catalog success + inactive rejection, rate-mode validation and manual switch.

Full suite: **358 passed / 1291 assertions**, PHPStan level 5 clean, Pint clean (243 files). Route parity test now treats `Currency` as a spec module; `route:list --path=currencies` shows the 8 routes.

### What is left

C2 (currency rates, 5 routes + Frankfurter sync + scheduler) and G4 (parity gate: 33 routes + route table doc).
