# B8i6b1 — the gateway resolution layer

Part of #134 (epic B8), slice b1 of B8i6. Owner option A: port the full payment code verbatim, with no
real keys. Every legacy file below was read in full at port time.

| Legacy | v2 | Lines |
| --- | --- | --- |
| `app/DTOs/GatewayResult.php` | `App\DTOs\GatewayResult` | 17 (all) |
| `app/Exceptions/UnsupportedGatewayException.php` | `App\Exceptions\UnsupportedGatewayException` | 12 (all) |
| `Contracts/PaymentGatewayContract.php` | `App\Services\Payment\Contracts\PaymentGatewayContract` | 33 (all) |
| `Contracts/CapturingGatewayContract.php` | same namespace | 27 (all) |
| `Contracts/AuthorisationGatewayContract.php` | same namespace | 43 (all) |
| `Contracts/ReadonlyPaymentProbeContract.php` | same namespace | 35 (all) |
| `PaymentGatewayFactory.php` | `App\Services\Payment\PaymentGatewayFactory` | 31 (all) |
| `PaymentGatewayRegistry.php` | `App\Services\Payment\PaymentGatewayRegistry` | 120 (all) |
| `PaymentCapabilityRegistry.php` | `App\Services\Payment\PaymentCapabilityRegistry` | 140 (all) |
| `GatewaySettingsService.php` | `App\Services\Payment\GatewaySettingsService` | 382 (all) |

## What this layer decides

- **Contracts** — the base adapter surface (createInvoice, verifyPayment, refund, name, code,
  isConfigured, supportsCurrency) plus three capability contracts that only the adapters that really
  support them implement: capture (PayPal), authorisation/capture-from-shipment/cancel (Tamara) and the
  strictly read-only status probe. Callers must `instanceof`-check; the contracts stay separate so no
  gateway is forced into fake implementations.
- **GatewaySettingsService** — merges `config('payment.gateways')` with
  `settings.options['payment_gateways']`. Only `{enabled, display_name, sort_order}` may come from the
  database, on both the read and the write path; secrets, `class`, `supported_currencies` and `methods`
  stay env-only. Provides the admin view (never secrets), the client-safe public view, the
  `{code => {enabled, available}}` map used by the settings responses (cached under the SETTINGS tag)
  and `updateOverride()`.
- **PaymentGatewayRegistry** — the INITIATE/VERIFY split: `canInitiate()` is the full gate for new
  money movement (known, enabled, class resolves, adapter is configured, method allowed, currency
  supported) and `canVerify()`/`resolve()` deliberately ignore the enabled flag so an in-flight payment
  still completes after a mid-payment disable.
- **PaymentGatewayFactory** — the thin `make()` seam over the registry.
- **PaymentCapabilityRegistry** — the evidence-based capability table (webhook auth, read-only
  retrieval, merchant reference correlation, idempotent session creation and financial operations,
  session invalidation, provider-confirmed expiration, stable event identity). A capability without
  evidence stays false and every consumer fails closed.

## Seam status

With no keys present, `canInitiate()` answers `misconfigured` for every real gateway (their
`isConfigured()` is false), which is exactly the fail-closed behaviour the owner asked for: checkout
keeps answering 501 and nothing is dispatched. The adapter classes themselves land in B8i6c; until then
`resolve()` throws `UnsupportedGatewayException` for every real code because the configured class does
not exist yet — the same fail-closed path a missing class takes in legacy.

## Deviations

1. v2 paths for the collaborators: `Modules\Order\Models\Order`, `App\Models\Settings` and
   `Modules\Currency\Services\CurrencyService` replace the legacy Marvel/`App\Services\Currency` names.
2. The legacy defensive `is_array()`/`method_exists()` guards and the `??` reads on freshly assembled
   arrays are kept line for line; `phpstan.neon` carries a scoped, commented ignore block naming this
   document rather than editing the behaviour.

## Still open in B8i6

b2: `PaymentAttemptLifecycleService` (243), `PaymentCompletionService` (314),
`ZeroValueOrderCompletionService` (87), `OrderPaidAmountService` (456) and the tables they need.
c: the six adapters (5,070 lines). d: `handleOnlinePayment` (39-275) wired into the checkout doors.
e: webhook verifiers, `WebhookEventInbox`, `PaymentRefundService`, webhook routes.

## Tests

`tests/Feature/Payment/GatewayResolutionTest.php` (6 tests, prefix `pay`): resolve and unknown-code
refusal, the four `canInitiate` gates plus unknown and misconfigured, verify-after-disable, settings
overrides with no secret leakage into the admin/public views, the write allowlist (an injected
`api_key`/`class`/currency list never persists), and the capability registry resolving.
