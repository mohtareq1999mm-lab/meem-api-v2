# B8i3b2 — Coupon validation orchestrator

Part of #134, third ticket of B8i3 (coupons at checkout) in the B8i order-creation chain
(see `B8i-order-creation-chain.md`).

Every coupon decision at apply, preview and checkout time goes through one entry point: given a coupon, a user and
the cart lines, is it usable, and if not, exactly why. This ticket ports that decision.

## Legacy surface (verbatim)

No routes. One service:

- `app/Services/Coupon/CouponOrchestrator.php` (227) — `validateByCode()`, `validate()`, `rejectIfPubliclyUsed()`,
  `valid()`, `invalid()`.

Read in full at port time: the file above, plus `Modules\Marketing\Services\Coupon\{CouponValidator,CouponAssignmentValidator,CouponClaimRequirement}`
(already in v2), `Modules\Marketing\Services\Coupon\Eligibility\EligibilityEngine` (B8i3b1), the
`Modules\Marketing\Models\{Coupon,CouponTargeting,CouponClaim,CouponUsage,CouponAssignment}` models,
`App\Enums\CouponClaimStatus`, and the `lang/{en,ar}/coupon.php` catalogue.

## Ported

- `Modules/Marketing/Services/Coupon/CouponOrchestrator.php` — verbatim:
  - `validateByCode()` resolves the code through the canonical `byCode` scope (case-insensitive, trimmed) and
    reports `not_found` when nothing matches.
  - `validate()` reads the coupon's targeting row and, when `require_claim` is on, refuses a user without a usable
    claim — a redeemed claim surfaces as `already_used` (fail-closed) rather than inviting a reclaim.
  - Targeting mode drives the gates: `dynamic` runs the eligibility engine and then the static validator;
    `assignment_or_dynamic` accepts either path and prefers the assignment rejection reason when the coupon grants
    assignments; every other mode is a strict assignment gate (with `assignment_and_dynamic` also requiring the
    rule tree).
  - `rejectIfPubliclyUsed()` keeps POLICY 1: an assigned grant never bypasses the user's public lifetime history.
  - Business rejections return `invalid[]` (reason + translated message + null coupon); unexpected failures bubble
    so callers get a 500 instead of a silently "invalid coupon".
- `tests/Feature/Marketing/CouponOrchestratorTest.php` — 9 tests, 27 assertions.

## Deviations (numbered)

1. **Namespaces.** `App\Services\Coupon\CouponOrchestrator` → `Modules\Marketing\Services\Coupon\CouponOrchestrator`;
   `App\Services\Coupon\Eligibility\EligibilityEngine` → `Modules\Marketing\Services\Coupon\Eligibility\EligibilityEngine`;
   `Marvel\Database\Models\{Coupon,CouponClaim}` → `Modules\Marketing\Models\*`; `Marvel\Database\Models\CouponUsage`
   (inline FQN) → `Modules\Marketing\Models\CouponUsage`; `Marvel\Database\Models\User` → `Modules\Users\Models\User`.
   Expressions untouched.
2. **`phpstan.neon` parity entry.** The port keeps the legacy `method_exists($coupon, 'targeting')` probe and the
   nullsafe `?->mode` read next to `??`, so the file carries a scoped ignore with its ticket reference.
3. **No new language keys.** Every message the orchestrator returns already exists in v2's `coupon.php` (the same
   keys legacy uses).

## Behaviour pinned by the tests

- An unknown code is `not_found` with a null coupon; a plain public coupon validates for a user, and code matching
  ignores case.
- A user who already redeemed the coupon is `already_used`.
- With `require_claim` on: no claim is `claim_required`, an active claim validates, and a redeemed claim turns into
  `already_used`.
- In `dynamic` mode a failing rule tree is `not_eligible` and a passing one validates.
- In `assignment` mode another user's assignment does not help (`not_assigned`); the user's own assignment validates.
- An assigned grant cannot bypass a public redemption of the same coupon (`already_used`).
- `assignment_or_dynamic` passes when the assignment exists or when the tree passes, and fails when neither does.
- A coupon validates without a user when it is public, and a disabled coupon reports `disabled`.

## Not in this ticket

`calcInvoicePrice()` and `addItemsInOrder()` (which call this orchestrator during preview and checkout) are B8i3c.
No route is attached, so route parity is unchanged.

## Verification

- `pest tests/Feature/Marketing/CouponOrchestratorTest.php` — 9 passed, 27 assertions.
- `pest tests/Feature/Marketing` — 101 passed, 556 assertions.
- `phpstan analyse` (cold cache) and `pint`: clean.
