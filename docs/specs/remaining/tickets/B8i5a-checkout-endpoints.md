# B8i5a — the authenticated checkout doors

Part of #134 (epic B8). Legacy surface: `app/Http/Controllers/Api/General/OrderController.php`
(`eligiblePromotions` 192-201, `checkout` 203-272, `markCodAsPaid` 306-317, `markCashierPaid`
319-330, `manualPaidReason` 341-350), the offline half of
`app/Services/Payment/PaymentCheckoutHandler.php` (277-341), `app/Services/General/OrderService.php`
lines 830-888, and the legacy routes `routes/api.php` lines 273-283.

## What landed

| Legacy | v2 | Route |
| --- | --- | --- |
| `OrderController::eligiblePromotions` | `Modules\Order\Http\Controllers\CheckoutController::eligiblePromotions` | `GET /api/v1/checkout/promotions` |
| `OrderController::checkout` | `CheckoutController::checkout` | `POST /api/v1/checkout` |
| `OrderController::markCodAsPaid` | `CheckoutController::markCodAsPaid` | `POST /api/v1/checkout/cod/{orderId}/mark-paid` (`permission:payments.mark_paid`) |
| `OrderController::markCashierPaid` | `CheckoutController::markCashierPaid` | `POST /api/v1/checkout/cashier/{orderId}/mark-paid` (`permission:payments.mark_paid`) |
| `PaymentCheckoutHandler::handleCodPayment` / `handleCashierQrPayment` | `Modules\Order\Services\CheckoutPaymentHandler` | — |
| `OrderService::markCodAsPaid` / `markCashierPaid` (830-888) | `Modules\Order\Services\OrderService` | — |
| `resources/lang/{en,ar}/checkout.php` catalogue | `lang/{en,ar}/checkout.php` (23 missing keys appended) | — |

Order of operations in `checkout()` is legacy's, unchanged: active-cart gate (`CART_NOT_FOUND`
400), payment-method defaults (`online`, gateway `config('payment.default_gateway')`), COD+pickup
refusal (`COD_NOT_AVAILABLE_FOR_PICKUP` 422), request merge, `addItemsInOrder` with
`CartEmptyException` → 400, `FlowInputValidationException` → 422 + `errors`, `InvalidArgumentException`
→ 422, null order → `ERROR_ADDING_ITEMS_TO_ORDER` 500, then the payment branch.

## The online branch is a seam (B8i6)

Legacy continues with `CurrencyPrecision::roundForCurrency` → zero-value completion
(`ZeroValueOrderCompletionService`) → `PaymentCheckoutHandler::handleOnlinePayment`, which resolves a
provider through `PaymentGatewayFactory` and dispatches the real gateway call. That whole stack is
the payment-gateway work still pending the owner's ST1 decision, so this ticket stops there:
an `online` checkout keeps the order it created (exactly what legacy does before dispatch) and
answers **501** with `checkout.online_payment_pending`. No payment session is faked and no provider
is called. `PaymentCurrencyResolver`, `PaymentAttemptLifecycleService`, `PaymentGatewayFactory` and
`PaymentCompletionService` stay unported until B8i6.

## Numbered deviations

1. Legacy's `if (!$transaction)` guard after `Transaction::create()` in both offline handlers is
   unreachable (PHPStan: "Negated boolean expression is always false") and dropped; `ERROR_CREATING_TRANSACTION`
   is therefore unused here.
2. Legacy `checkout()` builds `$orderDataUser` (`validated()` + `user_id`) and never reads it. Dead
   assignment dropped.
3. The transaction currency comes from `$order->currency_code ?: config('payment.default_currency')`
   instead of `PaymentCurrencyResolver::forOrder()` (not ported, see above). For the offline methods
   the order currency is the answer; the resolver's fallback chain arrives with B8i6.
4. `permission:payments.mark_paid` is expressed through `App\Enums\Permission::PAYMENTS_MARK_PAID`
   (same string, F-1 hardening preserved).
5. Routes carry `Route::prefix('v1')` inside `Modules/Order/routes/api.php`, matching the module's
   other authenticated groups; legacy paths and middleware are otherwise identical (no `whereNumber`,
   so a non-numeric `orderId` behaves as in legacy).

## Still open (B8i5b)

Guest checkout: `app/Services/Guest/GuestCheckoutService.php` (187 lines),
`app/Http/Controllers/Api/General/Guest/GuestCheckoutController.php`, and its dependency
`GuestIdempotencyService` + `GuestIdempotencyKey` (not ported yet). The guest-side collaborators that
do exist (`GuestCartService`, `GuestCartEligibility`, `GuestOrderTokenService`,
`GuestTrackingLinkNotifier`, `GuestCheckoutConflictException`) are ready for it.

## Tests

`tests/Feature/Order/CheckoutEndpointTest.php` (10 tests, prefix `chk`): token gate on all four doors,
COD order + pending COD transaction with currency, COD+pickup refusal, pay-at-cashier transaction,
the online 501 seam with the order still created, unknown payment method, `CART_NOT_FOUND` on both
doors, COD mark-paid completing the order (transaction `paid` + order `completed`), refusal without a
pending transaction, and the `payments.mark_paid` permission gate.
