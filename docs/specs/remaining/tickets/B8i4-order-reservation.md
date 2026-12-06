# B8i4 — Order inventory reservation

Part of #134, first ticket of B8i4 (inventory at checkout) in the B8i order-creation chain
(see `B8i-order-creation-chain.md`).

Between "order created" and "payment settled" the ordered stock must be held without being sold. Legacy owns that
lifecycle in one authority with a locked, idempotent state machine. This ticket ports it; the creation door that
calls it (`addItemsInOrder`) follows in B8i4b.

## Legacy surface (verbatim)

No routes. One service and one exception:

- `app/Services/Inventory/OrderReservationService.php` (233) — `hasPhysicalLines()`, `reserveForOrder()`,
  `commit()`, `release()`, `timeoutHoursFor()`, plus `run()`, `lockOrder()`, `aggregatePhysicalLines()`,
  `lockStockRow()` and `markReserved()`.
- `app/Exceptions/InsufficientStockException.php` (all lines).

Read in full at port time: both files, plus `Modules\Order\Models\{Order,OrderProduct}`,
`Modules\Product\Models\{Product,ProductVariant}`, `App\Enums\ItemType`, the `orders` / `order_products` schema
(inventory-state columns already exist) and `config/payment.php` (legacy timeout keys).

## Ported

- `Modules/Order/Services/OrderReservationService.php` — verbatim. `order_products` rows are the reservation
  source, aggregated per product/variant and sorted deterministically before locking, so validation and the second
  increment pass cannot be invalidated. `none → active` on reserve (with `inventory_reserved_at` and
  `reservation_expires_at`), `active → committed` on commit (stock down, reserved down, sold up), `active →
  released` on release. Each transition is a locked conditional claim, so a second call is a safe no-op. DIGITAL
  lines never touch physical counters. Every method joins the caller's transaction when one is open.
- `Modules/Order/Exceptions/InsufficientStockException.php` — verbatim (`InvalidArgumentException` subclass).
- `config/payment.php` — the timeout keys (`order_timeout_hours`, `cod_order_timeout_hours`) plus the legacy
  `default_gateway` / `default_currency` defaults.
- `tests/Feature/Order/OrderReservationServiceTest.php` — 9 tests, 32 assertions.

## Deviations (numbered)

1. **Namespaces.** `App\Services\Inventory\OrderReservationService` → `Modules\Order\Services\OrderReservationService`;
   `App\Exceptions\InsufficientStockException` → `Modules\Order\Exceptions\InsufficientStockException`;
   `Marvel\Database\Models\{Order,Product,ProductVariant}` → `Modules\Order\Models\Order`,
   `Modules\Product\Models\{Product,ProductVariant}`; `Marvel\Enums\ItemType` → `App\Enums\ItemType`.
2. **`config/payment.php` is partial on purpose.** Only the timeout keys land now. The legacy gateway block
   (myfatoorah / stripe / paypal / tap / tabby / tamara) names classes that do not exist in v2 yet, and the owner's
   decision on porting the gateway stack is still open, so that block belongs to the payment ticket.

## Behaviour pinned by the tests

- Reserving a three-unit physical line moves the order to `active`, stamps `inventory_reserved_at`, sets the
  window from `created_at` + 24h, and adds the reservation to the product counters.
- A COD order gets the 7-day window (`timeoutHoursFor()` and the stored expiry agree).
- A reservation the stock cannot cover throws `InsufficientStockException` with the legacy
  `cart.inventory.quantity_exceeds_stock` message and leaves both the order and the counters untouched.
- A digital-only order has no physical lines, still becomes `active`, and never touches counters.
- Two lines for the same product reserve one aggregated quantity.
- `commit()` deducts stock, releases the reservation and books `sold_quantity`, and a second call returns false
  without moving anything; `release()` is the mirror image.
- A pinned variant reserves and commits the variant counters, leaving the product counters alone.
- Re-reserving an already-active order is a no-op.

## Not in this ticket

`addItemsInOrder()` (the canonical creation door, including the COD/cashier commit-at-creation rule) is B8i4b and
also needs `OrderTransitionService::cancelAsSuperseded()`. No route is attached, so route parity is unchanged.

## Verification

- `pest tests/Feature/Order/OrderReservationServiceTest.php` — 9 passed, 32 assertions.
- `phpstan analyse` (cold cache) and `pint`: clean.
