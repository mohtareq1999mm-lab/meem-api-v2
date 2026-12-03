# Module 2 ships as two modules: Geo and Currency

Status: accepted. The owner answered "اعمل نفس الي هناك وحدث" (do the same as the legacy there and update), relayed 2026-12-03 1:23 PM: option أ, legacy parity.

The owner asked for the next modules to be built "in the correct order, whatever the project needs first" (relayed 2026-12-03 12:58 PM) and, earlier, to always read the original project's files and pick what they support (relayed 2026-12-03 12:32 PM). The legacy source groups these routes in one admin block (`Rest/Routes.php` 223-257) but the code itself is two independent services: `Marvel\Http\Controllers\{Country,Governorate,City}Controller` over `packages/marvel` geo models, and `App\Http\Controllers\{Currency,CurrencyRate}Controller` over `app/Services/Currency/*` with its own provider stack. They share no model, table or service.

Options put to the owner:

- **أ. Two modules, `Geo` + `Currency` (agent pick, implemented).** Each module mirrors one legacy service boundary; the Geo module carries the three geo tables and their payloads, Currency carries currencies, rates, the Frankfurter provider and user preferences.
- ب. One `Localization` module holding both. Fewer module folders, but it mixes two unrelated service trees and would hold five controllers, two providers and ~10 models.
- ج. Three modules: `Geo`, `Currency`, `ExchangeRates`. Smallest modules, but currency rates are read by the currency service itself (`CurrencyService` → `CurrencyRateService`), so the split would create a cross-module dependency for no isolation gain.

Why أ: it follows the legacy service boundaries, keeps the 33 routes in two coherent specs, and leaves each module's parity gate small enough to prove. G1 (Geo scaffold + countries) is already shipped on this basis; picking ب or ج would move files, not rewrite behavior, so the cost of a different answer is contained to module layout.

Consequences:

- `Modules/Geo` owns `countries`, `governorates`, `cities` tables and the geo resources.
- `Modules/Currency` owns `currencies`, `currency_rates` and the `App\Services\Currency` ports.
- Both register under `/api/v1` with the legacy admin middleware stack.
