# B8i6e3: payment webhook controller + public webhook routes

Part of #134. Verbatim port, no real keys, no real calls.

## Legacy source (read in full)
- app/Http/Controllers/Api/General/PaymentWebhookController.php 1-2310 ->
  Modules/Order/app/Http/Controllers/PaymentWebhookController.php
- routes/api.php 148-162 -> the five POST routes in Modules/Order/routes/api.php.

## Behavior carried over as-is
- Stripe: verification on the RAW body against the configured webhook secret, then the durable inbox, then
  checkout.session.completed completion / payment_intent.payment_failed marking (with the payment-intent to
  session resolution), everything else 200-ignored.
- PayPal: SDK signature verification of the five transmission headers, then PAYMENT.CAPTURE.COMPLETED completion,
  DENIED marking, REFUNDED/REVERSED external-refund ledgering, and CHECKOUT.ORDER.APPROVED driven capture
  (probe first, durable capture intent, lease claim, capturePayment outside any lock, completion via
  completeLocked).
- Tap: documented hashstring verification (`hashstring`, falling back to `hash`), CAPTURED completion, the
  terminal-failure list, non-terminal statuses acked.
- Tabby: exact auth-header comparison, unknown payment 404 so Tabby retries, fresh-read arbitration for every
  actionable status, and external-refund ledgering gated on locally refundable rows.
- Tamara: HS256 tamaraToken JWT in both channels, unknown order 404, completion families routed to the shared
  completion path, captures/refunds recorded from fresh reads, negative families still arbitrated by the fresh
  read, refund family given a delivery-unique inbox key.
- Shared completion path: read-only probe (never verifyPayment), PM-6 claimed-attempt adoption gated by the
  capability registry, mismatch fail-closed marking, coupon-blocked marking with a rotated token, and the capped
  `_webhook_event_ids` replay list on the transaction.
- Every handler persists the authenticated event in the inbox before processing and marks it processed/failed.

## Deviations
1. Imports only: namespace -> Modules\Order\Http\Controllers; Marvel Order/Transaction -> Modules\Order\Models;
   Marvel\Traits\ApiResponse -> App\Traits\ApiResponse; CouponConsumptionException imported from
   Modules\Marketing\Exceptions.
2. Rate limiters: legacy leaves the `payment-callback` and `payment-webhook` definitions commented out in
   AppServiceProvider, so those route middleware names resolved to nothing. v2 registers both at the documented
   20/minute per IP in App\Providers\RateLimitServiceProvider so the public endpoints actually throttle. This is
   the one intentional behavior change, and it is recorded here.

## Tests
tests/Feature/Payment/PaymentWebhookControllerTest.php (prefix payWc): 8 tests — route names/URIs/middleware,
the registered limiter budget, Stripe unsigned/wrong-signature/ignored-event handling, PayPal unconfigured and
unsigned, Tap hashstring accept/reject, Tabby header and unknown-payment 404, Tamara JWT and unknown-order 404.
Completion, refund and capture paths are covered by the adapter, completion and refund suites.
