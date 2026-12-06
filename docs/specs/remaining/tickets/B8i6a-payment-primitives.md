# B8i6a — payment-path primitives and the gateway configuration block

Part of #134 (epic B8). Owner decision, Dec 6 17:12 ("شوف الأفضل", option A): port the full payment
code verbatim with no real keys; online checkout keeps answering 501 until real keys exist; order
creation keeps working. This ticket is the first slice of B8i6 — the primitives every later payment
ticket depends on.

Legacy surface, all read in full at port time:

| Legacy | v2 | Lines |
| --- | --- | --- |
| `app/Services/Payment/CurrencyPrecision.php` | `App\Services\Payment\CurrencyPrecision` | 60 (all) |
| `app/Services/Payment/PaymentCurrencyResolver.php` | `App\Services\Payment\PaymentCurrencyResolver` | 50 (all) |
| `app/Services/Payment/PaymentCompletionOutcome.php` | `App\Services\Payment\PaymentCompletionOutcome` | 41 (all) |
| `app/Services/Payment/CustomerContactResolver.php` | `App\Services\Payment\CustomerContactResolver` | 30 (all) |
| `config/payment.php` | `config/payment.php` | 161 (all) |

## What each piece owns

- **CurrencyPrecision** — the single authority for the 3-vs-2 decimal split on the payment path
  (BHD/JOD/KWD/OMR/TND carry 3). `roundForCurrency`, `toMinorUnits`, `fromMinorUnits`,
  `formatForGateway`. Stripe's zero-decimal list stays in `StripeGateway::toMinorUnits` (B8i6c), as
  legacy documents.
- **PaymentCurrencyResolver** — order currency is the catalog snapshot first, then the order currency,
  then the catalog service, then `config('payment.default_currency')`. v2's catalog service is
  `Modules\Currency\Services\CurrencyService` (legacy `App\Services\Currency\CurrencyService`).
- **PaymentCompletionOutcome** — the seven completion outcomes, including the two that are only ever
  thrown (Mismatch, CouponBlocked) and stay in the enum so `match()` stays exhaustive.
- **CustomerContactResolver** — the deterministic `order-{id}@no-email.meem.local` gateway-only
  address. It is never persisted to the order or the user.
- **config/payment.php** — the whole legacy file: default gateway/currency, order and COD timeouts,
  `test_gateway_bypass_enabled`, and the six-gateway block (myfatoorah, stripe, paypal, tap, tabby,
  tamara) with every currency list, timeout, capture budget and webhook knob. **No credentials are
  committed**: every key is `env(...)` and resolves to null without an environment value. The `class`
  entries point at `App\Services\Gateway\*`, which land in B8i6c.

## Deviations

1. `PaymentCurrencyResolver` drops legacy's redundant `!== null` guards after `isset()` (PHPStan: the
   strict comparison is always true). `isset()` alone carries the same meaning.
2. `CustomerContactResolver` reads the related user's address through `getAttribute('email')` instead
   of the property, because the v2 `User` model does not declare an `email` @property.

## What is still open in B8i6

B8i6b: `PaymentAttemptLifecycleService` (243), `PaymentCompletionService` (314),
`ZeroValueOrderCompletionService` (87), `GatewaySettingsService` (382), `OrderPaidAmountService` (456),
`PaymentCapabilityRegistry` (140), the gateway contracts, `PaymentGatewayFactory` (31) and
`PaymentGatewayRegistry` (120).
B8i6c: the six gateway implementations (5,070 lines total).
B8i6d: `PaymentCheckoutHandler::handleOnlinePayment` (39-275) wired into the authenticated and guest
checkout doors, replacing the 501 seam.
B8i6e: webhook verifiers, `WebhookEventInbox`, `PaymentRefundService` and the webhook routes.

## Tests

`tests/Feature/Payment/PaymentPrimitivesTest.php` (6 tests, prefix `pay`): the decimal split and all
four conversions, catalog-snapshot-first resolution, the catalog and configured-default fallbacks
(with a throwing catalog service), the deterministic gateway-only email, every completion outcome
value, and the shipped gateway block (key order, currency lists, only MyFatoorah enabled, every
credential null).
