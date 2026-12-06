# B8i3a — Coupon reservations

Part of #134, first ticket of B8i3 (coupons at checkout) in the B8i order-creation chain
(see `B8i-order-creation-chain.md`).

A coupon is single-use-limited, so between "order created" and "payment settled" the coupon has to be held
somewhere. Legacy holds it in `coupon_reservations` with a 30-minute TTL. This ticket ports that authority; the
orchestrator that validates a coupon and the checkout door that calls both follow in B8i3b/B8i3c.

## Legacy surface (verbatim)

No routes. Model, migration, service:

- `app/Services/Coupon/CouponReservationService.php` (131) — `reserve()`, `consume()`, `release()`, `canReserve()`,
  `RESERVATION_TTL_MINUTES = 30`.
- `app/Models/CouponReservation.php` (47) — fillable + datetime casts + `coupon()` / `user()` / `order()`.
- `database/migrations/2026_08_31_120100_create_coupon_reservations_table.php` (all lines) — unique `order_id`
  (one reservation per order), index on `coupon_id` + `expires_at`, cascade deletes.

Read in full at port time: the three files above, plus `Modules\Marketing\Models\Coupon` (fillable, `limiter`,
`used`, `scopeValid`, `scopeByCode`), `Modules\Order\Models\Order`, `Modules\Users\Models\User`, and the v2
`lang/{en,ar}/checkout.php` catalogue.

## Ported

- `Modules/Marketing/Services/Coupon/CouponReservationService.php` — verbatim: the coupon row is locked, an
  existing reservation for the order is refreshed (idempotent, never double-counted), live reservations
  (`expires_at > now()`) count against `limiter`, `used + active` reaching the limiter throws
  `checkout.coupon_usage_limit_reached`, and the transaction is retried up to 3 times on deadlock.
  `consume()` and `release()` both delete the row; `canReserve()` is the read-only capacity probe.
- `Modules/Marketing/Models/CouponReservation.php` — verbatim.
- `Modules/Marketing/database/migrations/2026_12_06_000016_create_coupon_reservations_table.php` — same schema,
  guarded with `Schema::hasTable()` like the other v2 module migrations.
- `tests/Feature/Marketing/CouponReservationTest.php` — 8 tests, 21 assertions.

## Deviations (numbered)

1. **Namespaces.** `App\Services\Coupon\CouponReservationService` → `Modules\Marketing\Services\Coupon\CouponReservationService`;
   `App\Models\CouponReservation` → `Modules\Marketing\Models\CouponReservation`;
   `Marvel\Database\Models\{Coupon,Order,User}` → `Modules\Marketing\Models\Coupon`, `Modules\Order\Models\Order`,
   `Modules\Users\Models\User`. Expressions untouched.
2. **Migration guard.** The v2 module migrations are all re-runnable (`Schema::hasTable()` early return), so the
   port follows that house style; the legacy schema is unchanged.
3. **Message keys left as legacy.** `checkout.coupon_usage_limit_reached` and `checkout.coupon_not_found` are not in
   the legacy catalogue either, so they resolve to the raw key exactly as in legacy. They land with the checkout
   message catalogue in B8i5 instead of being invented here.

## Behaviour pinned by the tests

- Reserving writes one row for the order with a ~30-minute expiry, carrying the coupon, order and user ids.
- Reserving twice for the same order refreshes the existing row instead of creating a second one.
- A coupon already at its limiter throws, and nothing is written.
- A live reservation counts against the limiter: the second order is refused and `canReserve()` turns false.
- An expired reservation stops counting, and a new reservation is then accepted.
- A coupon with no limiter never refuses, however many reservations exist.
- `consume()` and `release()` both remove the row.
- A deleted coupon reports `canReserve()` false.

## Not in this ticket

`CouponOrchestrator` (validation by code / by model, targeting modes, claims) lands in B8i3b; `calcInvoicePrice()`
and `addItemsInOrder()` — which reserve through this service — land in B8i3c. No route is attached, so route parity
is unchanged.

## Verification

- `pest tests/Feature/Marketing/CouponReservationTest.php` — 8 passed, 21 assertions.
- `phpstan analyse` (cold cache) and `pint`: clean.
