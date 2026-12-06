# B8i4b2 — Transition domain consequences and lifecycle events

Part of #134, third ticket of B8i4b (the transition executor) in the B8i order-creation chain
(see `B8i-order-creation-chain.md`). B8d2b2 built the executor with the side effects behind the
`OrderTransitionConsequences` seam and a null binding; this ticket ports the real domains and binds them.

## Legacy surface (verbatim)

`app/Services/Order/OrderTransitionService.php` (1,028 lines), read in full at port time, specifically:

- `execute()` completed branch (lines 552-602): invoice on leaving `pending`, coupon usage, promotion
  finalize, inventory commit, after-commit customer metrics + `Coupons\CustomerMetricsUpdated`.
- `execute()` cancelled branch (lines 604-663): transaction failed, restore-vs-release by inventory state,
  promotion decrement (Rule 17), coupon reservation release, fulfillment cascade.
- `execute()` events (lines 665-686): `OrderStatusChanged`, `OrderCancelled`, `OrderDelivered`,
  `PaymentSucceeded`.
- `recordCouponUsage()` + `revalidateAndReacquireReservation()` (lines 787-1027).
- `finalizePromotionUsageAfterPayment()` (lines 236-265).
- `cancelOpenFulfillmentsForOrder()` (lines 713-763).

Plus `app/Services/Inventory/InventoryRestoreService.php` (202), `app/Exceptions/CouponConsumptionException.php`
(33), `app/Events/{OrderStatusChanged,OrderCancelled,OrderDelivered,PaymentSucceeded,AssignedCouponConsumed}.php`
and `app/Events/Coupons/CustomerMetricsUpdated.php`.

## Ported

- `Modules/Order/Services/OrderDomainConsequences.php` — the production `OrderTransitionConsequences`, bound in
  `OrderServiceProvider` in place of the null implementation. Each hook is the legacy branch, moved without
  behaviour change: invoice (`Schema::hasTable('invoices')` guard, failures reported never blocking), coupon
  consumption (fail-closed), promotion finalize (idempotent guard, F-06 limiter warning, `promotion_consumed`
  stamp), inventory commit, restore-vs-release by `inventory_state` with the `inventory_restored_at`
  observability stamp, promotion decrement, coupon reservation release, after-commit customer metrics rebuild
  plus `CustomerMetricsUpdated`, and the four lifecycle events.
- `Modules/Marketing/Services/Coupon/CouponConsumptionService.php` — `consumeForOrder()` (legacy
  `recordCouponUsage`) and the private `revalidateAndReacquireReservation()`: canonical code lookup with
  `lockForUpdate`, POLICY 4 revalidation/reacquisition, assignment vs public single-use paths, the four
  fail-closed exceptions, `AssignedCouponConsumed` after commit, `coupon_consumed` stamp and the discovery cache
  invalidation.
- `Modules/Marketing/Exceptions/CouponConsumptionException.php` — verbatim, reason codes included.
- `Modules/Order/Services/InventoryRestoreService.php` — verbatim: committed→restored claim, per-line remainder
  after sellable returns, physical-only lines, stock/sold/in_stock recomputation, variant and product rows.
- `Modules/Order/Events/{OrderStatusChanged,OrderCancelled,OrderDelivered,PaymentSucceeded}.php`,
  `Modules/Marketing/Events/AssignedCouponConsumed.php`,
  `Modules/Marketing/Events/Coupons/CustomerMetricsUpdated.php` — verbatim, namespaces only.
- `tests/Feature/Order/OrderTransitionConsequencesTest.php` — 11 tests, 31 assertions.

## Deviations (numbered)

1. **Coupon consumption lives in Marketing, not on the executor.** Legacy kept `recordCouponUsage()` and
   `revalidateAndReacquireReservation()` as private methods on `OrderTransitionService`. v2's executor routes
   every domain side effect through `OrderTransitionConsequences` (B8d2b2 seam), so the two helpers moved to
   `CouponConsumptionService` unchanged and `couponUsageCommitted()` delegates to it. The fail-closed contract is
   identical: the exception still bubbles out of the executor's transaction.
2. **Fulfillment cascade is a documented seam.** `cancelOpenFulfillmentsForOrder()` needs the fulfillment domain
   (models, statuses, `FulfillmentService`, shipments), which is not ported. `fulfillmentsCancelled()` is
   table-guarded like `DeliveryCompletionInvariant::mayComplete()`: with no `fulfillments` table it is inert; if
   the table ever exists before the cascade lands it logs a warning naming the order, so nothing is silently
   claimed. The order cancel still commits.
3. **Customer metrics and `AssignedCouponConsumed` stay after-commit.** Both are deferred exactly as legacy
   (`DB::afterCommit`), so they cannot be asserted from transactional tests; the hooks and their guards are
   covered through the consequences recorder in `OrderTransitionTest` and the coupon rows in this ticket's tests.

## Behaviour pinned by the tests

- Completion commits coupon usage (`coupon_usages` row, `coupons.used`, `coupon_consumed`, reservation consumed).
- A missing coupon code fails closed: `CouponConsumptionException` and the order stays `pending`.
- An exhausted assignment quota fails closed with `REASON_QUOTA_EXHAUSTED`.
- Completion commits the inventory reservation (stock down, sold up, state `committed`).
- Cancelling a committed order restores stock (`restored`, `inventory_restored_at`), cancelling a reserved order
  releases the reservation.
- Cancellation releases the coupon reservation.
- Promotion usage is counted once and `promotion_consumed` is stamped on the repeat.
- `OrderStatusChanged` + `PaymentSucceeded` on completion, `OrderCancelled` on cancel, `OrderDelivered` on the
  force-deliver path.
- The invoice is requested exactly once, on the first transition away from `pending`.
- With no `fulfillments` table the cascade seam stays inert and the cancel still commits.

## Verification

- `pest tests/Feature/Order/OrderTransitionConsequencesTest.php` — 11 passed, 31 assertions.
- `pest tests/Feature/Order tests/Feature/Marketing` — 310 passed, 1,719 assertions.
- `pint` on the touched paths and `phpstan analyse` (cold cache): clean.
