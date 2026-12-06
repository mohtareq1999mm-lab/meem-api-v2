# B8i6f — customer payment callbacks and the online checkout seam

Part of #134 (B8i6). Legacy source: `app/Http/Controllers/Api/General/OrderController.php`, read in full at port
time — `checkoutCallback` (352-700), `checkoutErrorCallback` (702-955), and the shared private helpers
`paymentReference` (946-977), `getCallbackType` (979-996), `isLifecycleAttempt` (143-153), `uxOnlyProbeResponse`
(155-176), `isTestGatewayBypassAllowed` (998-1027). Routes: legacy `routes/api.php` 146-147.

## What was ported

`Modules\Order\Http\Controllers\CheckoutCallbackController` — both callbacks verbatim, plus their helpers:

- **Reference resolution** — `paymentId` first, then `tap_id` (Tap redirect), then `payment_id` (Tabby HPP), then
  `order_id` / `orderId` (Tamara's lowest-precedence fallbacks). Missing or unsafe references answer 400
  `MISSING_PAYMENT_ID`; an unknown `type` answers 400 `INVALID_PAYMENT_METHOD`.
- **Gateway resolution** — `myfatoorah` unless the transaction names its own `payment_method`, through the factory
  (so disabled gateways still verify existing payments and factory mocks keep intercepting).
- **PM-7** — a lifecycle attempt (a transaction carrying `dispatch_reference`) never captures and never completes:
  the redirect answers a read-only probe (`status` + `redirect: ux_only`), or `pending`/`ux_only` when the adapter
  has no probe contract.
- **Verification and completion** — `verifyPayment()`, re-resolution of the transaction by the verified id,
  `OrderTrackingLogger`/`OrderTrackingMetrics` verification counters, then canonical completion through
  `PaymentCompletionService::completeLocked()` inside `DB::transaction` with row locks. The controller keeps the
  txn lookup, the unknown-order fail-safe (B4), the mismatch fail-closed marking (`PaymentMismatchException`),
  the coupon-blocked handling (`CouponConsumptionException`: stamp `_coupon_blocked_at`/`_coupon_blocked_reason`,
  rotate the idempotency token, `PaymentFailed`), the `PaymentSucceeded` event on a fresh completion, and the
  mobile-vs-redirect response split.
- **Redirects** — `config('app.app_url_frontend') . '/' . locale . '/payment/{success,failed}'`, with the legacy
  `array_filter(..., fn ($v) => $v !== null)` query building.
- **`isTestGatewayBypassAllowed()`** — the B5 test-gateway bypass: every configured MyFatoorah base URL (payment
  tree and legacy services tree) must point at `apitest`, the explicit `payment.test_gateway_bypass_enabled` flag
  must be on, and the environment must be local/testing.

Routes (`Modules/Order/routes/api.php`): `GET|POST v1/checkout/callback` and `v1/checkout/error-callback`, public,
`throttle:payment-callback` (20/min per IP, already registered by B8i6e3), names `api.checkout.callback` and
`api.checkout.errorCallback`.

Config: `config/app.php` gains `app_url_frontend` (`APP_URL_FRONTEND`, default `http://localhost`), matching legacy
config/app.php line 66. Without it the callback redirects would point at the API host.

## Online checkout seam switched on

`CheckoutController::checkout()` now runs the legacy online branch (legacy lines 245-262):

1. `CurrencyPrecision::roundForCurrency((float) $order->total_price, currencyResolver->forOrder($order))`.
2. `<= 0` → `completeZeroValueOnlineOrder()` (D-05): `ZeroValueOrderCompletionService::assertSupported()` then
   `complete()`, no invoice, no redirect, no provider call; `UnsupportedGatewayException`/`RuntimeException`
   answer 422.
3. Otherwise `CheckoutPaymentHandler::handleOnlinePayment($request, $order, $orderPrice, $gateway)`.

With no gateway secrets the registry gate fails closed: 422 `message.ERROR.PAYMENT_GATEWAY_UNAVAILABLE`, order
created, no transaction. That is the owner's option A (port the full payment code, no real keys; online checkout
cannot start a session until keys exist).

## Deviations

- **D1** — `CheckoutCallbackController` is a new class rather than methods on `CheckoutController`: the legacy
  callbacks are a separate route group with their own limiter, and keeping them apart keeps the checkout doors'
  controller readable. Same code, same names, same behavior.
- **D2** — the legacy `RuntimeException` catch in `completeZeroValueOnlineOrder()` is kept although
  `ZeroValueOrderCompletionService` documents no `@throws` (scoped PHPStan ignore, `catch.neverThrown`); dropping
  it would turn a 422 into a 500.
- **D3** — legacy's `$this->attemptLifecycle()` accessor is not ported: neither callback uses it.
- **D4** — `invoiceByOrderId()` (legacy 940-955 area) is not part of this ticket; it belongs to the customer
  invoice endpoints.

## Not in this ticket (B8i6g)

- **Guest door** — legacy dispatches guest online payments through `App\Services\Guest\GuestPaymentService`
  (line 178). v2's `GuestCheckoutService` currently returns `payment.next = initiate_payment` without dispatching;
  wiring `handleOnlinePayment` with `$enforceAttemptGuard = true` there is its own ticket.
- **Admin payment-gateway routes** and the storefront/webhook gaps listed in the B8 umbrella.

## Tests

`tests/Feature/Payment/CheckoutCallbackTest.php` (prefix `payCb`): both route names resolve, missing/unsafe
payment references answer 400, an unknown `type` answers 400, and a lifecycle attempt on either callback answers
the read-only probe while leaving the transaction and order pending.

`tests/Feature/Order/CheckoutEndpointTest.php` was updated: the online door no longer answers 501; with no gateway
keys it answers 422 `PAYMENT_GATEWAY_UNAVAILABLE`, still creating the order and no transaction.

Local: `tests/Feature/Payment` + `tests/Feature/Order` — 392 tests, no failures. Cold PHPStan clean with the two
scoped ignore blocks above; Pint clean.
