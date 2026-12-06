# B8i6b3: payment completion services

Part of #134. Port of the canonical online-payment completion path, verbatim, no gateway calls.

## Legacy sources (each read in full)
- app/Services/Payment/PaymentCompletionService.php 1-314 -> app/Services/Payment/PaymentCompletionService.php
- app/Services/Payment/OrderPaidAmountService.php 1-456 -> app/Services/Payment/OrderPaidAmountService.php
- app/Exceptions/PaymentMismatchException.php 1-30, CodAmountEvidenceException.php 1-57
- app/DTOs/Payment/CollectibleCodAmount.php 1-25, app/Support/Money/ExactMoney.php 1-70
- app/Models/PaymentReconciliationResult.php 1-54 + migration 2026_07_12_000001 (1-32)
- migration 2026_09_25_000001 (transactions.idempotency_key, 1-47)
- refunds table: 2023_08_28_114418 lines 25-37 + 2026_10_06_100000 (1-49); Refund model 1-60
- resources/lang/{en,ar}/cod_amount.php

## Added
Migrations 000031 (idempotency_key), 000032 (payment_reconciliation_results), 000033 (refunds); models PaymentReconciliationResult and Refund in Modules\Order; Transaction gains idempotency_key (fillable + property).

## Numbered deviations
1. Marvel PaymentStatus constant replaced by Order::PAYMENT_STATUS_SUCCESS (same string).
2. Inline FQNs imported (Pint).
3. CouponConsumptionException lives in Modules\Marketing\Exceptions.
4. ExactMoney is App\Support\ExactMoney (no Money subfolder).
5. Unused legacy private isCodEligible() not ported (dead code).
6. RefundService::STATUS_APPROVED constant now on Refund model (RefundService not yet ported).
7. refunds.shop_id, shop() relation, policy/reason relations and refund events not ported (shops excluded; refunds domain is a later ticket). refund_policy_id/refund_reason_id are plain nullable ids.
8. Legacy customer() relation keyed on nonexistent customer_id; not ported.

## Remaining for B8i6c-e
Gateway adapters, handleOnlinePayment wiring (replaces 501 seam), webhook verifiers, WebhookEventInbox, PaymentRefundService, webhook routes.

## Tests
tests/Feature/Payment/PaymentCompletionTest.php (prefix pcm).
