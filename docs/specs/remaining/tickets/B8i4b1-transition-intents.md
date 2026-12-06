# B8i4b1 — Transition intents, legacy status mirror, observability

Part of #134, second ticket of B8i4b (the transition executor) in the B8i order-creation chain
(see `B8i-order-creation-chain.md`). The executor itself landed in B8d2b2 with four staff intents; the
completion/cancellation intents the engine calls were still missing.

## Legacy surface (verbatim)

`app/Services/Order/OrderTransitionService.php` (1,028 lines), read in full at port time, plus:

- `app/Services/Logging/OrderTrackingLogger.php` (82 lines)
- `app/Services/Metrics/OrderTrackingMetrics.php` (96 lines)
- `packages/marvel/src/Enums/OrderStatus.php` (all lines)

## Ported

- `Modules/Order/Services/OrderTransitionService.php` — the missing intents, verbatim in intent name, arguments,
  audit text and audit context: `completeFromGateway()` (no payment event, the callback owns it),
  `completeZeroValue()`, `completeManualPayment()` (`manual_mark_paid` context), `expireUnpaid()` (reaper: reason,
  `reservation_expires_at`, `orders:cancel-unpaid`, `skipPromotionDecrement`, `markPaymentFailed`), `cancelByGuest()`
  (possession proof + `guest_cancellation_link`, ORD-1 skip rule), `cancelByCustomer()`, `cancelAsSuperseded()`
  (`checkout-retry-supersede` + superseded id), `advanceFulfillment()` (`fulfillment-sync` + milestone), and
  `finalizePromotionUsageAfterPayment()` (the companion writer, delegated to the consequences seam).
- Legacy `order_status` mirror (deviation D4): every canonical transition re-stamps the prefixed column
  (`order-processing`, `order-completed`, ...) through `mapToLegacyOrderStatus()`; modern-only stages return null and
  leave the column untouched. Written with `withoutGlobalScopes()` like legacy.
- Observability: `App\Services\Logging\OrderTrackingLogger` and `App\Services\Metrics\OrderTrackingMetrics` ported
  at their legacy paths; the executor calls them after the history row inside the legacy try/catch, so logging can
  never break a transition.
- `Modules\Order\Enums\LegacyOrderStatus` — the legacy prefixed vocabulary (`Marvel\Enums\OrderStatus`).
- `tests/Feature/Order/OrderTransitionIntentsTest.php` — 12 tests, 48 assertions.

## Deviations (numbered)

1. **`OrderTrackingMetrics` store narrowing.** Legacy probed `method_exists(Cache::getStore(), 'getRedis')` and then
   called `Cache::getRedis()`; the port narrows the store to `Illuminate\Cache\RedisStore`. Same behaviour for the
   redis driver (listing and reset work) and for array/file stores (no metrics, as before), without a dynamic call
   that static analysis cannot follow.
2. **`Marvel\Enums\OrderStatus` → `Modules\Order\Enums\LegacyOrderStatus`.** Same nine constants and values,
   still extending BenSampo `Enum` (ADR 0025). The name says what the enum is for now: the `order_status` mirror,
   not the canonical lifecycle (that is `OrderFlowService::ALL_STATUS_CODES`).
3. **`finalizePromotionUsageAfterPayment()` delegates.** Legacy implements the increment, the F-06 limiter warning
   and the `promotion_consumed` stamp inline. In v2 the promotion domain sits behind
   `OrderTransitionConsequences::promotionUsageFinalized()` (B8d2b2 seam); the real implementation and its
   idempotency guard land in B8i4b2 with the rest of the domain wiring.

## Behaviour pinned by the tests

- `completeFromGateway()` completes an unpaid order (payment status, `paid_at`, transaction `paid`) and does not
  emit the payment-success consequence.
- `completeZeroValue()` lets a clerk without `payments.mark_paid` complete a zero-total order, and does emit it.
- `completeManualPayment()` writes `manual_mark_paid`, the method, the transaction id and the sanitized reason into
  the history row.
- `expireUnpaid()` cancels as payment-failed, records the reaper trigger and expiry, and never returns promotion
  usage.
- `cancelByGuest()` records the possession proof and never returns promotion usage (ORD-1), paid or not.
- `cancelByCustomer()` returns promotion usage for an unpaid order.
- `cancelAsSuperseded()` records the supersede trigger and skips the decrement.
- `advanceFulfillment()` writes `Status changed from pending to processing — Reason: Fulfillment progress: ...`.
- The legacy `order_status` column mirrors processing/completed and stays `order-completed` after a modern-only
  `delivered` transition.
- Every transition logs `Order status changed` with the `order_tracking` context and increments
  `metrics:order_status_change:{from}_to_{to}`.

## Not in this ticket

The domain consequences behind the seam (invoice, coupon consumption, promotion usage, inventory restore, coupon
reservation release, customer metrics, lifecycle events, fulfillment cascade) are B8i4b2. No route changes, so
route parity is unchanged.

## Verification

- `pest tests/Feature/Order` — 5 files, 209 passed (1,163 assertions; the warnings are the known local `.env`
  reads).
- `pint` on the touched paths: clean.
- `phpstan analyse` (cold cache): clean.
