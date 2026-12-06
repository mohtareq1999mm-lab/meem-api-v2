# B8i6c4: PayPal gateway adapter

Part of #134. Verbatim port, no real keys, no real calls.

## Legacy source (read in full)
- app/Services/Gateway/PayPalGateway.php 1-753 -> app/Services/Gateway/PayPalGateway.php
- config block `payment.gateways.paypal` already ported in B8i6a.
- composer.json: srmklive/paypal ^3.0 added to v2 (required by the legacy code).

## Behavior carried over as-is
- createInvoice: CAPTURE intent, PayPal-Request-Id `order-{orderId}-{attempt}`, amount formatted at the
  currency exponent (3dp for KWD/...), attempt reference in custom_id, approve link as redirect.
- probePaymentStatus is strictly read-only: COMPLETED -> paid (with capture/unit amount cross-check),
  VOIDED -> failed, APPROVED/CREATED/other -> open (success + pending), unread -> inconclusive pending.
- capturePayment: idempotent `capture-{id}` key; an ORDER_ALREADY_CAPTURED race re-fetches and treats
  COMPLETED as success; ambiguous transport outcomes stay pending (reconcile, never blind-retry).
- verifyPayment: legacy combined verify+capture — captures an APPROVED order, otherwise returns the probe
  unchanged (so an open CREATED session surfaces as success + pending, pinned in the test).
- refund: exactly one COMPLETED capture required; success only on an explicit COMPLETED refund.
- sanitizeResponse keeps only id/status/intent/amount/currency (no payer PII, no secrets).

## Deviations
1. Imports only: Marvel Order -> Modules\Order\Models\Order; inline FQNs (CurrencyPrecision, Throwable)
   imported; declare(strict_types=1); Pint formatting.
2. New composer dependency srmklive/paypal ^3.0 (resolved 3.2.0), same major as legacy. Installed with
   --no-scripts --ignore-platform-req=php locally only (sandbox PHP 8.4, repo requires 8.5); CI runs 8.5.
3. The legacy `mixed $clientFactory` constructor seam is kept untouched; the test injects a fake client
   through it, so no sandbox/live PayPal credentials or network are ever used.

## Tests
tests/Feature/Payment/PayPalGatewayTest.php (prefix payPp): 9 tests over the injected client seam —
order creation payload/headers, fail-closed input and provider errors, read-only probe verdicts,
amount-mismatch detection, capture idempotency and the already-captured race, verify+capture,
refund selection/verdicts, and identity/config/currency support.
