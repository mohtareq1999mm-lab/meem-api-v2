# B8i6c5: Tabby gateway adapter

Part of #134. Verbatim port, no real keys, no real calls.

## Legacy source (read in full)
- app/Services/Gateway/TabbyGateway.php 1-983 -> app/Services/Gateway/TabbyGateway.php
- Dependencies already ported: PaymentCurrencyResolver, CustomerContactResolver, CurrencyPrecision.
- config block `payment.gateways.tabby` already ported in B8i6a (secret_key, base_url, merchant_code,
  webhook_header, webhook_secret, supported_currencies, capture_attempts, capture_retry_delay_ms).

## Behavior carried over as-is
- Session create: POST {base}/checkout, `payment` envelope + `lang`/`merchant_code`/`merchant_urls` as
  TOP-LEVEL siblings; hosted page link read from configuration.available_products.installments[0].web_url and
  required; a `rejected` session without a link maps to PAYMENT_PROVIDER_DECLINED.
- Verification is always a fresh server read: paid ONLY on CLOSED with non-empty captures[]; REJECTED/EXPIRED
  and CLOSED-without-captures are terminal failed; CREATED/unknown stay pending.
- Capture-first: AUTHORIZED without captures triggers an idempotent `capture-{id}` POST, arbitrated by a fresh
  read; a 2xx that is not confirmed stays pending. Bounded same-key retries on 409/5xx/transport, then a final
  reconciliation read, then a resumable non-terminal pending.
- probePaymentStatus is read-only: AUTHORIZED stays conclusive-open and never captures.
- AUTHORIZED that already carries captures re-arbitrates from one fresh read instead of capturing again.
- Refunds: order-derived idempotency key `refund-{orderId}-{amount}`, optional reason trimmed/stripped/bounded,
  success only when Tabby returns a refund id.
- Hygiene: allowlisted provider payloads (no buyer PII), bounded error text with `sk_` redaction, 30s timeout,
  TLS verification always on.

## Deviations
1. Imports only: Marvel Order -> Modules\Order\Models\Order; declare(strict_types=1) and Pint formatting kept.

## Pinned legacy quirks
- The `attempt_ref` metadata override writes a TOP-LEVEL `order` key (legacy line 136), not
  `payment.order.reference_id`, so Tabby keeps seeing the order id while a stray top-level `order` object is
  also sent. Kept verbatim and asserted in the test.

## Tests
tests/Feature/Payment/TabbyGatewayTest.php (prefix payTab): 10 tests over Http::fake — session envelope,
fail-closed input/config/transport/provider errors with sk_ redaction, fresh-read verdicts, capture-first and
its bounded retries, capture-confirmation-without-trigger, read-only probe, refund verdicts and identity/config.
