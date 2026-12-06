# B8i2b — Order creation persistence

Part of #134, third ticket of the B8i order-creation chain (see `B8i-order-creation-chain.md`).

The engine that turns a cart plus a `CheckoutTotals` into a persisted order, its item snapshot, its shipping
breakdown and its analytics row. This is the door every later ticket (coupons B8i3, inventory B8i4, checkout
endpoints B8i5) writes through.

## Legacy surface (verbatim)

No routes. Services, model, event, migration:

- `app/Services/Checkout/OrderCreationService.php` (712) — `findPendingOrderForUser()`, `findPendingOrderForGuest()`,
  `createOrder()`, `updateOrder()`, `createOrderItems()`, `syncOrderItems()`, `updateTransactionAmount()`,
  `finalizeOrder()` plus the private currency/tax/pickup/analytics/breakdown helpers.
- `app/Services/Shipping/ShippingBreakdownService.php` (176) — `build()`, `validateAgainstOrder()`.
- `app/Models/OrderAnalytics.php` (81) and `database/migrations/2026_11_25_120000_create_order_analytics_table.php` (49).
- `app/Events/OrderCreated.php` (23) — `ShouldDispatchAfterCommit`.
- `app/Services/OrderFlow/OrderFlowService.php` — `columnsForNewOrder()` and `assignFlowToOrder()` (lines 431-479).

Read in full at port time: every file above, plus `App\DTOs\CheckoutTotals`, `App\DTOs\Tax\TaxBreakdown`,
`Modules\Currency` (`CurrencyService`, `CurrencyConversionService`, `CurrencyConversionResult`,
`CurrencyRateNotFoundException`, `Currency`), `App\Services\Payment\CurrencyPrecision`,
`App\Services\Pricing\ProductPricingService`, `Modules\Order\Models\{Order,Cart,CartItem,OrderProduct,Transaction}`,
`Modules\Product\Models\{Product,ProductVariant}`, `Modules\Shipping\Models\PickupLocation`, `App\Enums\ItemType`,
and the `orders` / `order_products` schema.

## Ported

- `Modules/Order/Services/OrderCreationService.php` — verbatim. The authoritative total is
  `finalTotal + productTax + orderTax + shipping + fastShipping`, rounded to the catalog currency exponent; every
  money column is written in the effective currency with the catalog value kept beside it; tax, currency and
  flow/guest/payment/fulfillment columns are written only when `Schema::hasColumn()` says they exist (rolling
  deploy guard); the flow columns ride the creation INSERT through `columnsForNewOrder()` and fail closed before
  any row is written; the initial `order_status_history` row and the analytics snapshot are best-effort.
- `app/Services/Shipping/ShippingBreakdownService.php` — verbatim, `VERSION = 1`, COD fee rejected, and
  components that do not reconcile to the shipping scalar fall back to the scalar (never inventing waivers).
- `Modules/Order/Models/OrderAnalytics.php` + `Modules/Order/database/migrations/2026_12_06_000015_create_order_analytics_table.php` —
  the GA4 identity snapshot with its one-time purchase/refund dispatch guards.
- `app/Events/OrderCreated.php` — verbatim, `ShouldDispatchAfterCommit` so listeners never fire inside an open
  checkout transaction.
- `Modules/Order/Services/OrderFlowService::columnsForNewOrder()` / `assignFlowToOrder()` — verbatim.
- `tests/Feature/Order/OrderCreationServiceTest.php` — 12 tests, 50 assertions.

## Deviations (numbered)

1. **Namespaces.** `App\Services\Checkout\OrderCreationService` → `Modules\Order\Services\OrderCreationService`;
   `App\Models\OrderAnalytics` → `Modules\Order\Models\OrderAnalytics`; `Marvel\Database\Models\{Cart,Order,Product,ProductVariant}`
   → `Modules\Order\Models\*` / `Modules\Product\Models\*`; `Marvel\Database\Models\PickupLocation` →
   `Modules\Shipping\Models\PickupLocation`; `Marvel\Services\Pricing\ProductPricingService` →
   `App\Services\Pricing\ProductPricingService`; `Marvel\Enums\ItemType` → `App\Enums\ItemType`;
   `App\Services\Currency\CurrencyService` and friends → `Modules\Currency\{Services,DTOs,Exceptions}\*`;
   `App\Services\General\PromotionService` → `Modules\Marketing\Services\PromotionService`;
   `App\Services\OrderFlow\OrderFlowService` → `Modules\Order\Services\OrderFlowService`. Inline fully-qualified
   names inside the class body were rewritten the same way; the expressions are untouched.
2. **Two model docblocks.** `Modules\Currency\Models\Currency` gained its `@property` block (including
   `decimal_places`) and `Modules\Shipping\Models\PickupLocation` gained `address`, `phone`, `email`, `latitude`,
   `longitude`, `working_hours` and `display_order`. Typing only, no behaviour change.
3. **`phpstan.neon` parity block.** The port keeps the legacy redundant guards (`if (! $order)` after `create()`,
   `?? null` on freshly computed values, nullsafe reads next to `??`, `$quantity > 0` after `max(1, …)`), so the
   file carries a scoped ignore list with the exact identifiers and its ticket reference, matching the pattern
   used by the K6a/K6b/K6c parity ports.

## Behaviour pinned by the tests

- A created order is `pending` / `payment-pending` / `fulfillment-pending`, carries the authoritative total
  (`100 + 20 + 5 = 125`), the effective `price`/`shipping_price` and a filled currency snapshot.
- Both tax components enter the total and are snapshotted (`order_tax_rate` included).
- A pickup order snapshots the location name, address, phone and `"lat,lng"` coordinates; a delivery order leaves
  them null.
- The GA4 snapshot is written once per order with the client id trimmed.
- Cart lines are snapshotted with per-line tax from `TaxBreakdown::lineTaxes`, the unit price derived from the line
  total, and `item_type`; legacy gift cart rows are skipped.
- Promotion gift descriptors become zero-priced lines.
- `updateOrder()` recomputes the total, refreshes the breakdown and keeps the coupon metadata from the DTO.
- Breakdown components that do not reconcile fall back to the shipping scalar; reconciled components keep their
  waivers and `total = base - waivers + fast`.
- `updateTransactionAmount()` rewrites the newest pending transaction to the order total.
- `findPendingOrderForUser()` returns the user's pending order and `findPendingOrderForGuest()` returns null when
  the id belongs to a registered customer.
- The created order carries `flow_id`, `shipping_type` and `current_status_id` from the creation INSERT.

## Not in this ticket

`OrderService` (totals assembly, `addItemsInOrder`, `calcInvoicePrice`) lands in B8i2c; `CouponOrchestrator` /
`CouponReservationService` in B8i3; `OrderReservationService` in B8i4; `GuestIdempotencyService` in B8i5;
`PaymentAttemptLifecycleService` up to the gateway call in B8i6. No route is attached yet, so route parity is
unchanged.

## Verification

- `pest tests/Feature/Order` — 163 passed, 988 assertions (whole order suite, including the new file).
- `phpstan analyse` (cold cache) and `pint`: clean.
