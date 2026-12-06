# B8i6d — online checkout dispatch (handleOnlinePayment)

Part of #134 (B8i6: payment gateways). Legacy source: `app/Services/Payment/PaymentCheckoutHandler.php`
lines 39-275 (`handleOnlinePayment`), read in full at port time.

## What was ported

`Modules\Order\Services\CheckoutPaymentHandler::handleOnlinePayment` — verbatim, same signature
(`Request $request, Order $order, float $amount, string $gateway, ?string $callbackUrl = null,
?string $errorUrl = null, bool $enforceAttemptGuard = false`), same order of operations:

1. `PaymentCurrencyResolver::forOrder()` + `PaymentGatewayRegistry::canInitiate($gateway, 'online', $currency)`
   gate. `currency_unsupported` answers 422 `message.ERROR.PAYMENT_CURRENCY_UNSUPPORTED`; every other reason
   (`unknown`, `disabled`, `misconfigured`, `method_unsupported`) answers 422
   `message.ERROR.PAYMENT_GATEWAY_UNAVAILABLE`.
2. `PaymentGatewayFactory::make($gateway)`, with `UnsupportedGatewayException` answered 422.
3. Defaults `$callbackUrl ??= route('api.checkout.callback')` and
   `$errorUrl ??= route('api.checkout.errorCallback')`.
4. Second, deliberate `supportsCurrency()` check on the live adapter instance (registry definition vs adapter
   drift fails closed here instead of at the provider).
5. `$attemptRef = Str::uuid()` pre-generated before dispatch (PM-1), riding into provider payloads for webhook
   correlation (PM-6) and Stripe idempotency (PM-4).
6. Optional attempt guard (`$enforceAttemptGuard`, guest opt-in PM-1/SC-1): `DB::transaction` with
   `Order::lockForUpdate`, `hasUnresolvedAttempt()` → 409 `guest_checkout.payment_in_progress`,
   non-pending order → 409 `guest_checkout.order_not_payable`, else `attemptLifecycle->createClaim(...)`.
7. Coupon reservation (`Coupon::byCode`, `couponReservationService->reserve`) before the provider call.
8. `createInvoice(..., ['attempt_ref' => $attemptRef])`; on throwable: release the coupon reservation, mark
   `dispatch_unknown`, 500 `ERROR_CREATING_INVOICE`; on `!success`: release reservation,
   `markFailedWithProviderEvidence`, 500.
9. On success: `_callback_type` from `$request->type ?? 'web'`, adopt the claim
   (`adoptSessionCreated`) or create a `Transaction` with `attempt_state=session_created` and
   `dispatch_reference=$attemptRef`, then return `CHECKOUT_SUCCESSFUL` with `['url' => $redirectUrl]`.

Constructor additions (all already ported in v2): `PaymentGatewayFactory`, `PaymentGatewayRegistry`,
`PaymentCurrencyResolver`, `PaymentAttemptLifecycleService`.

## Deviations

- **D1** — legacy injects `App\Services\General\CartInventoryService` into the handler but never uses it in the
  online or offline halves; v2 does not inject it (PHPStan unused property). No behavior change.
- **D3** — legacy reads `$gate['reason'] ?? ''`; v2's `PaymentGatewayRegistry::canInitiate()` documents the array
  shape as always carrying `reason`, so the null-coalesce is dropped (PHPStan `nullCoalesce.offset`). Same branch.
- **D4** — legacy's unreachable `if (!$transaction)` guard after `Transaction::create()` in the success path is
  dropped (PHPStan `booleanNot.alwaysFalse`), matching D1's precedent in the offline half.
- **D2** — legacy's class-level `Marvel\Database\Models\Transaction` import is inlined as
  `Modules\Order\Models\Transaction`, matching the module layout used by the offline half.

## Not in this ticket (B8i6f)

- `CheckoutController` still answers 501 `checkout.online_payment_pending` for the online branch: switching the
  seam on requires `route('api.checkout.callback')` / `route('api.checkout.errorCallback')` to resolve, and those
  two routes point at legacy `OrderController::checkoutCallback` (legacy lines 352-716) and
  `checkoutErrorCallback` (717-950), which are not ported yet.
- Guest door wiring (`App\Services\Guest\GuestPaymentService`, legacy line 178) — guest checkout is not ported.
- D-05 zero-value online completion at the door (legacy `OrderController::completeZeroValueOnlineOrder`, lines
  275-303). `ZeroValueOrderCompletionService` already exists in v2; wiring lands with B8i6f.
- Provider dispatch itself (real gateway HTTP calls) stays dark without keys, per the owner's option A.

Also ported with the online half: the private `releaseCouponReservation()` helper (legacy lines 342-360), used by
both the throwable and `!success` failure paths.

## Tests

`tests/Feature/Payment/OnlineCheckoutHandlerTest.php` (prefix `payChk`): unknown gateway → 422 generic
unavailable, known-but-unconfigured gateway (`stripe` with no keys) → 422 generic unavailable, and the
currency message is never used for a non-currency reason. The currency_unsupported and provider-dispatch
branches need a configured adapter (keys) or the callback routes, so they are covered in B8i6f.
