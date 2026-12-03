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
