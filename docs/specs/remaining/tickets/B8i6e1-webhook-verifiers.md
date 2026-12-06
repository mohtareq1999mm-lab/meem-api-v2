# B8i6e1: webhook authenticity layer (verifiers + durable inbox)

Part of #134. Verbatim port, no real keys, no real calls.

## Legacy source (read in full)
- app/Services/Payment/StripeWebhookVerifier.php 1-23 -> app/Services/Payment/StripeWebhookVerifier.php
- app/Services/Payment/PayPalWebhookVerifier.php 1-93 -> app/Services/Payment/PayPalWebhookVerifier.php
- app/Services/Payment/TapWebhookVerifier.php 1-95 -> app/Services/Payment/TapWebhookVerifier.php
- app/Services/Payment/TabbyWebhookVerifier.php 1-41 -> app/Services/Payment/TabbyWebhookVerifier.php
- app/Services/Payment/TamaraWebhookVerifier.php 1-93 -> app/Services/Payment/TamaraWebhookVerifier.php
- app/Services/Payment/WebhookEventInbox.php 1-133 -> app/Services/Payment/WebhookEventInbox.php
- database/migrations/2026_11_10_000002_create_payment_webhook_events_table.php -> same path in v2.

## Behavior carried over as-is
- Stripe: thin seam over `\Stripe\Webhook::constructEvent` (offline HMAC, no network).
- PayPal: SDK verify-webhook-signature with `webhook_id` from config; a missing webhook id throws; only
  `verification_status === SUCCESS` passes. Test seam: the mixed client factory.
- Tap: documented `x_*` hashstring over id/amount/currency/gateway_reference/payment_reference/status/created,
  amount rounded at the currency exponent, `hash_equals`, fail-closed on empty hash/secret or missing fields.
- Tabby: shared registered header value compared exactly with `hash_equals`.
- Tamara: HS256 JWT (firebase/php-jwt, already vendored) against the Notification Token, `exp` enforced, dual
  channel (query `tamaraToken` and Authorization Bearer) with a contradictory-pair rejection.
- Inbox: row inserted only after provider authentication; UNIQUE(provider, event_key); stable provider event id
  when available, otherwise the documented scoped fingerprint (provider|account|object|type|status, never raw
  bytes); received -> processed | failed -> dead at MAX_ATTEMPTS (5), rows retained for ops replay; a missing
  table degrades to a virtual row instead of rejecting authenticated events.

## Deviations
1. Imports only: the legacy `\Marvel\Database\Models\Transaction` docblock reference in WebhookEventInbox is
   retargeted to `\Modules\Order\Models\Transaction` (docblock only, no runtime effect).
2. The `payment_webhook_events` migration did not exist in v2 yet and is ported verbatim.

## Tests
tests/Feature/Payment/WebhookVerifiersTest.php (prefix payWh): 8 tests — Stripe signature accept/reject, PayPal
SDK seam and missing-webhook-id failure, Tap hashstring (including the 3dp KWD rounding and empty optional
blocks), Tabby exact comparison, Tamara JWT across both channels (expired/wrong-secret/malformed/contradictory),
inbox dedupe and state transitions, dead parking at the retry ceiling, and the scoped fingerprint.
