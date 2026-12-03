# Currency orders-table migrations wait for the orders module

Status: accepted. The owner answered "اعمل نفس الي هناك وحدث" (do the same as the legacy there and update), relayed 2026-12-03 1:23 PM: option أ.

The legacy currency feature ships four migrations that add currency columns to tables v2 does not have yet:

- `2026_08_10_000004_add_currency_columns_to_orders_table.php`
- `2026_08_11_000001_add_catalog_currency_code_to_orders_table.php`
- `2026_08_11_000003_add_currency_snapshot_columns_to_order_products_table.php`
- `2026_09_22_000001_add_legacy_currency_status_to_orders_table.php`

Options put to the owner:

- **أ. Port `currencies` and `currency_rates` now; the orders module replays the four orders migrations when it lands (chosen).**
- ب. Create a minimal `orders` / `order_products` table now just to hold the columns.
- ج. Hold the whole currency module until orders is ported.

Why أ: the currency module stays self-contained and green, no order schema is invented outside the orders module, and the four migrations are additive so replaying them later is mechanical. The one place the deferral is visible is `CurrencyService::setBaseCurrency()`, which checks for completed+paid orders before changing the base currency; until the orders table exists that check has nothing to read, so the port keeps the guard but documents it as inert (no orders table, no financial orders).

Consequences:

- C1 ships `currencies`, `currency_rates` and `user_preferences` migrations only.
- The orders module owns the four orders-table migrations and the `Order` model they reference.
- A test pins that `setBaseCurrency` still works with no orders table present.
