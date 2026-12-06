# B8i6c6: Tamara gateway adapter

Part of #134. Verbatim port, no real keys, no real calls.

## Legacy source (read in full)
- app/Services/Gateway/TamaraGateway.php 1-1804 -> app/Services/Gateway/TamaraGateway.php
- Dependencies already ported: PaymentCurrencyResolver, CustomerContactResolver, CurrencyPrecision,
  AuthorisationGatewayContract, ReadonlyPaymentProbeContract.
- config block `payment.gateways.tamara` already ported in B8i6a (environment/api_url/api_token/
  notification_token/supported_currencies/eligibility_timeout_ms/capture_attempts/payment_type/instalments/
  platform_label).

## Behavior carried over as-is
- Base URL: explicit api_url wins, else the documented sandbox/production hosts by environment; an unknown
  environment resolves to '' and fails closed at every call.
- Checkout: documented required fields, ONE synthetic item line so
  `items + tax + shipping - discount == total` holds by construction, per-session `order_reference_id`
  (attempt_ref or a fresh UUID), all three merchant_url roads pointing at the server callback, locale from the
  app locale, risk_assessment defaults, and a composition guard that throws rather than sending a broken snapshot.
- Fresh-read authority: authorised/*_captured/*_refunded => paid; approved => ONE authorise POST then a fresh
  read decides (never unbounded); declined/expired/canceled => failed; updated/new/unknown => pending.
- Read-only probe: the same map with the authorise POST disabled, so `approved` stays conclusive-open.
- Refund: authorised-uncaptured full amount => provider cancel (recorded as cancelled, not a refund); partial on
  an uncaptured order refused; captured family => simplified-refund bounded by captured minus refunded in minor
  units; unread provider truth => non-terminal pending.
- Capture from shipment: pre-send fresh-read fence (unreadable state, existing capture, non-authorised state and
  over-authorised totals all refuse), one authoritative POST, 2xx without a capture id arbitrated by a fresh
  read, and a bounded resend ONLY when the fresh read proves the order is still authorised with nothing captured.
- cancelAuthorised: authorised => cancel (with 409 arbitration from a fresh read), already canceled => benign
  dedupe, captured => hard refusal, other states => pending.
- Eligibility: documented 200ms budget through Guzzle float timeouts, fail-open on every error/malformed answer,
  missing phone allowed, structurally unofferable currencies never call the provider.
- Hygiene: allowlisted provider payloads (no consumer PII), bounded error text with long token material redacted,
  amounts serialized at the exact currency exponent, all comparisons in minor units.

## Deviations
1. Imports only: Marvel Order -> Modules\Order\Models\Order; declare(strict_types=1) and Pint formatting kept.

## Tests
tests/Feature/Payment/TamaraGatewayTest.php (prefix payTm): 14 tests over Http::fake — checkout envelope and
composition, composition guard, fail-closed input/config/transport/provider errors, fresh-read verdicts,
single-authorise arbitration, read-only probe, cancel/refund fences, shipment capture and its ambiguous-outcome
arbitration, cancelAuthorised, fail-open eligibility, and identity/config/closed currency enum.
