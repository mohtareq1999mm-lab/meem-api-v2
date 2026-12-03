# Module 2: Geo + Currency

Status: complete. G1-G4 and C1-C2 shipped (33/33 routes, parity gate green).

## Why this module comes next

The owner asked for the modules to be built "in the correct order, whatever the project needs first" (relayed 2026-12-03 12:58 PM). Reading the legacy dependency graph, Geo (countries → governorates → cities) is the root every other module hangs off:

- addresses already validate `governorate_id` against `governorates` (T4 shipped the rule; the table arrives here);
- shipping prices, fast shipping and checkout totals are keyed by governorate;
- products, shops and orders all reference a currency and a shipping destination;
- the legacy `Currency` services sit on the same layer as Geo (no product/order dependency), so they ship alongside.

Everything else in the legacy app (catalog, products, shops, coupons, orders) depends on this layer, so nothing else can be ported before it without inventing stand-ins.

## Module split

Two modules, `Geo` and `Currency` (ADR 0034, pending owner confirmation of the split asked 2026-12-03 12:59 PM):

- `Modules/Geo`: countries, governorates, cities.
- `Modules/Currency`: currencies, currency rates, exchange-rate sync, user currency preference.

## Route inventory (33 legacy routes)

Legacy sources: `packages/marvel/src/Rest/Routes.php` lines 223-235 (geo) and 250-257 (currency), all inside the legacy admin group `auth:sanctum + throttle:admin + lang` (line 137).

| Group | Legacy lines | Routes | Ticket |
|---|---|---|---|
| countries | 223-226 | 7 (apiResource 5 + `{id}/governorates` + `change-status`) | G1 |
| governorates | 228-232 | 8 (apiResource 5 + `change-status` + `{id}/fast-shipping` + `{id}/cities`) | G2 |
| cities | 234-235 | 5 (apiResource) | G3 |
| currencies | 250-254 | 8 (apiResource 5 + `set-base` + `set-catalog` + `rate-mode`) | C1 |
| currency-rates | 256-257 | 5 (apiResource) | C2 |
| **total** | | **33** | G4 parity gate |

## Tickets

| Ticket | Scope |
|---|---|
| G1 | Geo module scaffold, countries (7 routes), governorates + cities tables/models/resources needed by the country payload |
| G2 | Governorates (8 routes): CRUD, bulk status, fast shipping toggle, `{id}/cities` |
| G3 | Cities (5 routes) |
| C1 | Currency module scaffold, currencies (8 routes), `CurrencyService`, conversion |
| C2 | Currency rates (5 routes), `CurrencyRateService`, Frankfurter sync |
| G4 | Parity gate: 33/33 routes, route table doc, final proof |

## Permissions

All geo and currency permissions already exist in `app/Enums/Permission.php` (ported with module 1), so the enum-driven `PermissionSeeder` covers them with no change: `view-country`, `create-country`, `update-country`, `delete-country`, `view-governorate`, `create-governorate`, `update-governorate`, `delete-governorate`, `view-city`, `create-city`, `update-city`, `delete-city`, `view-currencies`, `create-currency`, `update-currency`, `delete-currency`, `set-base-currency`, `set-catalog-currency`, `view-exchange-rates`, `create-exchange-rate`, `update-exchange-rate`, `delete-exchange-rate`.

## Shared infrastructure ported with this module

The legacy geo controllers depend on two pieces of the legacy `app/` tree that v2 did not have yet (ADR 0035, pending owner confirmation asked 2026-12-03 1:03 PM):

- `App\Traits\HasCache` (legacy `app/Traits/HasCache.php`, 122 lines): `remember/forget/flush/flushTag` with a per-tag key registry fallback for stores without tag support.
- `App\Enums\FrontendResource` (legacy `app/Enums/FrontendResource.php`, 38 lines): the cache tag names.

Later modules (catalog, settings, sliders) use the same two, so they are ported once, as-is.

## Parity approach

Same as module 1: legacy file read at port time, legacy path + line ranges recorded per ticket, deviations numbered S<n>, legacy quirks pinned by tests, one PR per ticket, squash merge on green CI.
