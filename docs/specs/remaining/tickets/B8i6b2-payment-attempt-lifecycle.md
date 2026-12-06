# B8i6b2 — the payment attempt lifecycle and zero-value completion

Part of #134 (epic B8), slice b2 of B8i6. Owner option A: port the full payment code verbatim, with no
real keys. Every legacy file below was read in full at port time.

| Legacy | v2 | Lines |
| --- | --- | --- |
| `database/migrations/2026_11_10_000001_add_payment_attempt_lifecycle_to_transactions.php` | `Modules/Order/database/migrations/2026_12_06_000030_add_payment_attempt_lifecycle_to_transactions.php` | 81 (all) |
| `app/Services/Payment/PaymentAttemptLifecycleService.php` | `App\Services\Payment\PaymentAttemptLifecycleService` | 243 (all) |
| `app/Services/Payment/ZeroValueOrderCompletionService.php` | `App\Services\Payment\ZeroValueOrderCompletionService` | 87 (all) |

## The attempt lifecycle

`createClaim()` persists the attempt **before** any provider dispatch (`attempt_state = claimed`, the
immutable `dispatch_reference`, no provider id). `adoptSessionCreated()` is the only path to
`session_created`: a guarded conditional UPDATE that requires the row to still be `pending`/`claimed`,
to carry no provider id, and to match the payment method; it also populates `invoice_id` because the
transition writer resolves transactions through that slot. `markFailedWithProviderEvidence()` is the
only writer of `status = failed` on attempt rows and records the evidence source next to the truncated
reason. `hasUnresolvedAttempt()` is the SC-1 block: any pending row carrying an attempt state still
counts, so a new attempt cannot start while money could still be collected; only provider-confirmed
failure releases it.

Capture coordination follows the durable-capture protocol: `requestCapture()` persists the intent,
`claimCapture()` is an atomic lease claim (single winner, 10-minute lease, expired leases re-claimable
by a recovery worker), `persistCaptureOutcome()` records the outcome (and logs a race instead of
overwriting a completed attempt), and `arbitrateAmbiguousCapture()` probes read-only before any
re-capture and returns null when the adapter cannot probe.

## Zero-value completion

`ZeroValueOrderCompletionService` is the single D-05 path: `assertSupported()` refuses a currency the
gateway would not settle, and `complete()` writes one paid zero-amount transaction and runs the
canonical `OrderTransitionService::completeZeroValue()` intent, so inventory, coupons, promotions,
invoice and PaymentSucceeded behave exactly like any other completion. A concurrent or already
completed order is a no-op — never a second paid transaction.

## Schema

The v2 order tables never carried the attempt columns, so the legacy migration is ported verbatim:
`attempt_state` (20), `dispatch_reference` (64, unique), `capture_state` (20),
`capture_attempted_at` plus the `txn_order_status_idx` index.

One extra column correction, taken from legacy `2026_09_02_000001`: `transactions.invoice_id` carries
the **provider reference** for online payments (a string) and is NULL for COD/cashier, so the v2 order
tables' integer column is changed to a nullable string. Adoption writes provider ids into that slot, and
nothing in the v2 invoice module reads it, so no foreign-key behaviour is lost. `transactions.user_id` is already
nullable in v2 (guest attempts), so legacy's nullable-change is a no-op and is not repeated.
`Transaction` gains the four columns in `$fillable`, a `capture_attempted_at` datetime cast and the
matching `@property` entries.

## Seam status

Nothing here calls a provider. `arbitrateAmbiguousCapture()` and `assertSupported()` resolve through
`PaymentGatewayFactory`, which with no adapter classes yet (B8i6c) throws
`UnsupportedGatewayException` — the same fail-closed path a missing class takes in legacy, and the
reason checkout still answers 501.

## Deviations

1. v2 namespaces: `Modules\Order\Models\{Order,Transaction}`, `Modules\Order\Services\OrderTransitionService`,
   `Modules\Order\ValueObjects\TransitionActor`, `Modules\Users\Models\User`.
2. Inline FQNs from legacy are imported (Schema, Str, Throwable, RuntimeException,
   ReadonlyPaymentProbeContract, PaymentGatewayFactory); behaviour is unchanged.
3. The legacy migration's `user_id` nullable-change is skipped because v2 already has it.
4. `transactions.invoice_id` is widened to a nullable string (legacy `2026_09_02_000001`); v2 had created
   it as an integer with no foreign key.

## Still open in B8i6

b3: `PaymentCompletionService` (314) and `OrderPaidAmountService` (456) plus the
`payment_reconciliation_results` table and `PaymentMismatchException`.
c: the six adapters (5,070 lines). d: `handleOnlinePayment` (39-275) wired into the checkout doors.
e: webhook verifiers, `WebhookEventInbox`, `PaymentRefundService`, webhook routes.

## Tests

`tests/Feature/Payment/PaymentAttemptLifecycleTest.php` (8 tests, prefix `pay`): the claim row shape,
the unresolved-attempt block and its release on provider evidence, single-shot adoption that fills the
invoice reference slot, failure truncation plus the refusal to fail a non-pending row, capture lease
coordination (single winner, expired lease re-claim), the missing-adapter refusal, the zero-value no-op
on a completed order, and the fail-closed currency gate.
