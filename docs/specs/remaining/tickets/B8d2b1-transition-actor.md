# B8d2b1 — TransitionActor + DeliveryCompletionInvariant (domain only)

Part of #134 (B8 orders). No HTTP surface: these are the two collaborators the status-transition writer
depends on.

## Legacy surface

| Layer | Legacy file | Lines |
| --- | --- | --- |
| Actor VO | `app/ValueObjects/TransitionActor.php` | 1-180 (all) |
| Delivery predicate | `app/Services/Order/DeliveryCompletionInvariant.php` | 1-59 (all) |

Both files were read in full at port time.

## Ported

- `Modules\Order\ValueObjects\TransitionActor` — the five kinds (guest/user/admin/system/gateway), the
  `user()` classification rule (holds `payments.mark_paid` or `update-order-status` ⇒ history type `admin`,
  else `user`), `hasPaymentAuthority()` (F-1: gateway and system by construction, user/admin only with
  `payments.mark_paid`, guest never), `canForceDeliver()` (`update-order-status`), and the history
  id/type mapping. Permission probes keep the legacy best-effort order
  (`hasAnyPermission` → `hasPermissionTo` → `can`, exceptions mean "no permission").
- `Modules\Order\Services\DeliveryCompletionInvariant` — `isPaid()` (payment-status mirror OR at least one
  paid transaction) and `mayComplete()` (paid + at least one fulfillment + every fulfillment delivered).
- Tests `tests/Feature/Order/TransitionActorTest.php` (9 tests, 33 assertions).

## Deviations (numbered)

1. `mayComplete()` queries fulfillments through the query builder behind `Schema::hasTable('fulfillments')`.
   The fulfillment domain (legacy `App\Models\Fulfillment`) is not ported yet, so the table does not exist
   and the predicate fails closed: no order can be marked `delivered` through the normal transition until
   the shipments ticket lands. That matches the legacy rule for an order with zero fulfillments, so no
   behaviour is invented; the audited force-deliver path stays available. When fulfillments land, this arm
   switches to the model and the guard becomes a formality.
2. `hasPaymentAuthority()` gained a `default => false` arm. Legacy had no default, so an unknown kind would
   throw `UnhandledMatchError` inside a payment guard; denying authority is the safe reading and keeps the
   value object total (PHPStan level 5 also requires the arm).
3. `historyActorId()` casts the auth identifier to `int` and returns null when the actor has no identifier.
   Legacy returned the raw `getAuthIdentifier()` value (int for the v2 user model).
4. `TransitionActor::admin(null)` still resolves to the system actor, exactly as legacy: an "admin" with no
   user carries no identity and is recorded as `system`.
5. Permission names come from `App\Enums\Permission` (`PAYMENTS_MARK_PAID`, `UPDATE_ORDER_STATUS`) instead
   of legacy string literals; the string values are identical (`payments.mark_paid`, `update-order-status`).
6. No routes and no writer yet. `OrderTransitionService` (which consumes both) is B8d2b2, followed by the
   batch service and the two PATCH endpoints in B8d2c.
