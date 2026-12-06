# B8i6e2: canonical admin gateway refund + after-commit payment events

Part of #134. Verbatim port, no real keys, no real calls.

## Legacy source (read in full)
- app/Services/Payment/PaymentRefundService.php 1-566 -> app/Services/Payment/PaymentRefundService.php
- app/Events/PaymentSucceeded.php 1-29 -> app/Events/PaymentSucceeded.php
- app/Events/PaymentFailed.php 1-22 -> app/Events/PaymentFailed.php
- Dependencies already ported: PaymentGatewayFactory, GatewaySettingsService, PaymentCurrencyResolver,
  InventoryRestoreService (Modules\Order\Services), CouponReservationService (Modules\Marketing\Services\Coupon).

## Behavior carried over as-is
- Fail-closed validation before any provider call: already-refunded, wrong order state, missing provider
  reference, non-positive amount, over-remaining amount, unknown/disabled/unconfigured gateway, and a provider
  refusal bubbled as a RuntimeException (the controller maps it to 422).
- LOCK ORDER: Transaction rows first (including the F-TAP-REPLAY ledger scan, deterministic orderByDesc('id')),
  then the Order row — the ordering that removed the measured MySQL 1213 deadlock.
- Per-order idempotency: a key recorded on ANY transaction of the order replays the original summary with no
  provider call; full refunds set payment-refunded and run the paid-cancel side effects (inventory restore +
  coupon release), never the `cancelled` transition.
- Ledger: `gateway_response['_refunds'][]` capped at 100 entries, oldest pruned first.
- Authorization happens in the TRANSACTION currency (original charge), with a logged drift warning against the
  order snapshot.
- recordExternalRefund: caller holds the locks; idempotent by provider event id; a full external refund runs the
  same side effects.
- ledgerRemaining: lock-free read-only reporting, null when nothing is refundable.
- PaymentSucceeded/PaymentFailed: ShouldDispatchAfterCommit so a rollback discards the whole fan-out.

## Deviations
1. Imports only: Marvel Order/Transaction -> Modules\Order\Models; the two service imports retargeted to their v2
   module namespaces; declare(strict_types=1) and Pint formatting kept.

## Tests
tests/Feature/Payment/PaymentRefundServiceTest.php (prefix payRf): 9 tests — partial refund ledger, idempotent
replay with no second provider call, full refund side effects, every fail-closed guard, provider refusal and
provider currency mismatch, external refund replay/guards, ledgerRemaining, and the two after-commit events.
The gateway adapter is a local fake resolved through the normal factory (no network).
