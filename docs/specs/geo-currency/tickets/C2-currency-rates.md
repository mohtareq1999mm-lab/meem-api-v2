# C2: Currency rates (5 routes + Frankfurter sync)

Parity port of the legacy exchange-rate admin surface and its six-hourly sync command.

## What

- 5 routes: `GET/POST /currency-rates`, `GET/PUT/DELETE /currency-rates/{currency_rate}`.
- Manual rate writes: store upserts per currency + effective date and promotes a same-day rate to the currency's manual rate; update rewrites the row the same way; delete refuses to remove the only effective rate for a currency (409 `CANNOT_DELETE_CURRENCY_IN_USE`).
- Frankfurter sync: `currency:sync-rates {--dry-run}` on the ported `ExchangeRateSyncService` + `FrankfurterProvider` (both landed in C1), scheduled every six hours in UTC, `withoutOverlapping(60)`, `onOneServer()`, gated on `config('currency.exchange_api.enabled')`.

## Legacy sources and v2 targets (read 2026-12-03)

| Legacy source (`/tmp/catch`) | Lines | v2 target |
| --- | --- | --- |
| `packages/marvel/src/Rest/Routes.php` | 256-257 | `Modules/Currency/routes/api.php` (`currency-rates` apiResource, `whereNumber('currency_rate')`, per-route permissions) |
| `packages/marvel/src/Http/Controllers/CurrencyRateController.php` | 1-108 | `Modules/Currency/app/Http/Controllers/CurrencyRateController.php` |
| `app/Console/Commands/SyncCurrencyRates.php` | 1-68 | `app/Console/Commands/SyncCurrencyRates.php` |
| `app/Console/Kernel.php` | 93-98 | `routes/console.php` (`Schedule::command('currency:sync-rates')`) |

Supporting classes (`CurrencyRateService`, `ExchangeRateSyncService`, `FrankfurterProvider`, the two form requests, `CurrencyRateResource`) were ported in C1 and are used unchanged.

## Deviations

- **S6. Schedule registration moved to `routes/console.php`.** Legacy registers the command in `app/Console/Kernel.php`; Laravel 13 has no console kernel, so the same six-hourly/UTC/no-overlap/one-server/when-enabled chain lives in `routes/console.php`.
- **S7. `SyncCurrencyRates` resolves `Modules\Currency\Services\ExchangeRateSyncService`.** Legacy resolves `App\Services\Currency\ExchangeRateSyncService`; the module namespace is the only change.

## Pinned quirks (each has a test)

- `index` returns the same hand-built pagination envelope as currencies (inside `data`), clamps `limit` to 1..100, orders by `effective_date` desc then `id` desc, and eager-loads `currency`.
- `index` filters: `currency_id`, `effective_date` (exact day), `date_from` / `date_to` (range), `code` (through the currency relation).
- `store` and `update` answer **200**, not 201, and both write `source = manual`, `provider = null`.
- `store` upserts on (`currency_id`, `effective_date`) instead of failing on the unique index.
- A same-day write sets the currency's `rate_mode = manual`, `manual_rate` and `effective_rate_updated_at`.
- `destroy` maps the "only effective rate" guard to 409 `CANNOT_DELETE_CURRENCY_IN_USE`; older rates delete normally.
- `show` / `update` / `destroy` answer 404 `CURRENCY_RATE_NOT_FOUND` for an unknown id.

## Tests

`tests/Feature/Currency/CurrencyRateRoutesTest.php` — 18 tests / 65 assertions: 401 matrix, per-route 403 permission matrix, envelope + ordering + limit clamp, the four filters, show with currency + 404, store (200, upsert, same-day manual promotion), store validation (unknown currency, zero, negative, bad date), update + 404, delete guard 409 + older delete + 404.
