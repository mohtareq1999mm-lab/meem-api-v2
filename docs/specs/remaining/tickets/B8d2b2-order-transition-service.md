# B8d2b2 — OrderTransitionService (the single status writer)

Part of #134 (B8 orders). No HTTP surface yet: the two PATCH endpoints land in B8d2c.

## Legacy surface

| Layer | Legacy file | Lines read |
| --- | --- | --- |
| Executor | `app/Services/Order/OrderTransitionService.php` | 1-900 in full (intents, `execute()`, mutation tail, coupon usage, fulfillment cascade, maps) |
| Flow provenance | `app/Services/OrderFlow/OrderFlowService.php::flowMetadata` | ~590-606 |

## Ported

- `Modules\Order\Services\OrderTransitionService` with the three staff intents `markDelivered`,
  `forceDeliver`, `transitionTo`, all funnelling into one `execute()`:
  - `DB::transaction` + `lockForUpdate` on the order row (returns `false` when the row vanished);
  - flow gate first (`allowsFlowTransition`, fail-closed) with `checkout.invalid_flow_transition`;
  - self-transition = successful no-op (no history, no consequences);
  - flow-input gate (`validateFlowValues` for `transition:<code>`) BEFORE any mutation;
  - F-1 payment authority: completing an unpaid order with `total_price > 0` needs `payments.mark_paid`
    (warning log + `message.ERROR.PERMISSION_MISSING_PERMISSIONS`);
  - delivery invariant for `delivered`, plus the audited force path (`update-order-status` + non-empty
    reason, `force_delivered` / `force_delivered_by` / `reason` in history metadata);
  - mirrors: `status`, `current_status_id`, `payment_status`/`paid_at`/`completed_at` on completion,
    `cancelled_at` on cancel, the opt-in payment-failed marker, and `fulfillment_status` through the
    `ALLOWED_FULFILLMENT_TRANSITIONS` map;
  - immutable history row via `Order::recordStatusChange` (notes `Status changed from X to Y` plus
    ` — Reason: …`, metadata = old/new payment + fulfillment, flow provenance, audit context), with every
    failure `report()`ed so history never blocks a valid transition;
  - latest transaction: `completed` ⇒ paid + `paid_at`, `cancelled` ⇒ failed;
  - consequences in legacy order: invoice on the first departure from `pending`, then (completion) coupon
    usage, promotion finalize, inventory commit, metrics; (cancel) inventory restore-vs-release keyed on
    `inventory_state`, promotion decrement only for unpaid cancels and not for the reaper's opt-out, coupon
    reservation release, fulfillment cascade; then the lifecycle events.
- `Modules\Order\Services\OrderTransitionConsequences` (interface) + `NullOrderTransitionConsequences`
  (default binding in `OrderServiceProvider::register()`).
- `OrderFlowService::flowMetadata()`.
- Tests `tests/Feature/Order/OrderTransitionTest.php` (10 tests, 48 assertions) with a recording
  consequences double that pins the hook order and the gating conditions.

## Deviations (numbered)

1. Every domain side effect lives behind `OrderTransitionConsequences` and is a no-op today, because the
   domains are unported: invoices (B8f), inventory reservation/restore (B9), coupons (B2 / #128),
   fulfillments and shipments, customer metrics. The executor keeps the decisions (which hook, in which
   order, under which condition), so swapping an implementation in changes no gate and no history row.
2. Lifecycle events (`OrderStatusChanged`, `OrderCancelled`, `OrderDelivered`, `PaymentSucceeded`) are the
   seam's `statusChanged` / `orderCancelled` / `orderDelivered` / `paymentSucceeded` hooks instead of new
   event classes: their listeners are the notification and timeline surfaces, which are their own ticket.
   `paymentSucceeded` keeps the legacy swallow-and-report guard.
3. The legacy `orders.order_status` mirror (`mapToLegacyOrderStatus`) is NOT written. v2 has no legacy
   Marvel readers and no `Marvel\Database\Enums\OrderStatus` to source the prefixed codes from; the column
   stays in the schema for import compatibility. Revisit if a legacy consumer ever appears.
4. `OrderTrackingLogger` / `OrderTrackingMetrics` are not ported (no logging/metrics service in v2 yet);
   both call sites are named here so the observability ticket can add them at the same two points.
5. Only the staff intents are ported (`markDelivered`, `forceDeliver`, `transitionTo`). The
   checkout/gateway/reaper intents (`completeFromGateway`, `completeZeroValue`, `completeManualPayment`,
   `expireUnpaid`, `cancelByGuest`, `cancelByCustomer`, `cancelByStaff`, `cancelAsSuperseded`,
   `advanceFulfillment`) land with the tickets that call them (payment gateway B11, the `orders:cancel-unpaid`
   reaper, checkout flows), so each caller is ported with its own authority rule instead of guessing now.
6. `recordStatusChange` defaults `changed_by` to the ambient user when the actor id is null; the executor
   passes the explicit actor id, so the ambient fallback only applies when the actor is system/gateway.
7. The `coupon_consumed` idempotency flag and the promotion-consumed flag are set by the coupon and
   promotion hooks, not by the executor: their writes belong to the domain that owns the counters.
