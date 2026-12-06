# B8i3b1 — Coupon eligibility engine

Part of #134, second ticket of B8i3 (coupons at checkout) in the B8i order-creation chain
(see `B8i-order-creation-chain.md`).

A coupon with a targeting row is only usable by the customers its rule tree admits. Legacy evaluates that tree in
`EligibilityEngine` against a materialized per-customer metrics row. This ticket ports the engine, its metrics
projection and the vocabulary they share; the orchestrator that decides *which* gate applies follows in B8i3b2.

## Legacy surface (verbatim)

No routes. Services, DTO, model, migrations:

- `app/Services/Coupon/Eligibility/EligibilityEngine.php` (902) — `evaluate()`, `evaluateAssignmentMode()`,
  `evaluateDynamicMode()`, `evaluateCombinedMode()`, `evaluateNode()`, `evaluateRule()`, the 17 rule evaluators,
  the decimal-safe money helpers and `hasStrictEmail()`.
- `app/Services/Customer/CustomerMetricsService.php` (138) — `rebuildForUser()`, `getMetrics()`, `ensureMetrics()`,
  `rebuildAll()`, `LEGACY_CURRENCY_UNRESOLVED`.
- `app/DTOs/Coupon/EligibilityResult.php` (33) — `eligible()` / `ineligible()`.
- `packages/marvel/src/Database/Models/CustomerMetrics.php` (all lines).
- `database/migrations/2026_09_10_000003_create_customer_metrics_table.php` (all lines) and
  `database/migrations/2026_09_14_000003_extend_targeting_modes.php` (all lines).

Read in full at port time: every file above, plus `app/Enums/EligibilityRuleType.php` (already in v2, verified
byte-identical apart from the namespace), `Modules\Marketing\Services\Coupon\RuleTreeValidator` (the validator that
mirrors the runtime grammar), `Modules\Marketing\Models\{Coupon,CouponTargeting,CouponClaim,CouponAssignment}`,
`Modules\Users\Models\{User,Address}`, `Modules\Geo\Models\Governorate`, `App\Enums\CouponClaimStatus`,
`Modules\Order\Models\Order` and the `coupon_targetings` / `coupon_claims` / `customer_metrics` schemas.

## Ported

- `Modules/Marketing/Services/Coupon/Eligibility/EligibilityEngine.php` — verbatim. No targeting means eligible
  (`no_targeting`); `assignment` requires a usable assignment (not expired, quota left); `dynamic` walks the rule
  tree with AND/OR groups; the combined modes AND/OR the two; anything else fails closed. The tree grammar is
  fail-closed: unknown rule type, unknown operator, empty group, non-array child and depth > 10 each produce a
  typed rejection. Money thresholds compare at 2 decimals through `bccomp` with a cents fallback, and a malformed
  threshold fails closed instead of becoming a 0.00 floor. `area_in` reads only the authenticated user's own saved
  addresses against active governorates, with a `Schema::hasColumn` roll-out guard. `has_email` is presence-only
  (trimmed, RFC-valid). Registration rules parse the cutoff in UTC and compare exclusively.
- `app/Services/Customer/CustomerMetricsService.php` — verbatim. Metrics come from completed **and** paid orders;
  spend excludes rows whose `legacy_currency_status` is `unresolved` while counts and dates still include them;
  `coupons_used` counts orders that carried a coupon.
- `app/DTOs/Coupon/EligibilityResult.php` — verbatim.
- `Modules/Marketing/Models/CustomerMetrics.php` + migration `2026_12_06_000018_create_customer_metrics_table.php`.
- Migration `2026_12_06_000017_extend_coupon_targeting_modes.php` — the legacy four-mode widening, MySQL `ALTER`
  plus the SQLite table rebuild, because v2's `coupon_targetings` was created with the two-mode enum.
- `tests/Feature/Marketing/CouponEligibilityEngineTest.php` — 13 tests, 55 assertions.

## Deviations (numbered)

1. **Namespaces.** `App\Services\Coupon\Eligibility\EligibilityEngine` → `Modules\Marketing\Services\Coupon\Eligibility\EligibilityEngine`;
   `Marvel\Database\Models\{Coupon,CouponAssignment,CouponClaim,CustomerMetrics}` → `Modules\Marketing\Models\*`;
   `Marvel\Database\Models\Address` → `Modules\Users\Models\Address`; `Marvel\Database\Models\Governorate` →
   `Modules\Geo\Models\Governorate`; `Marvel\Database\Models\User` → `Modules\Users\Models\User`. The engine keeps
   its `App\DTOs\Coupon\EligibilityResult`, `App\Enums\EligibilityRuleType` and `App\Services\Customer\CustomerMetricsService`
   imports, which live in `app/` exactly as before. Expressions untouched.
2. **`EligibilityRuleType` was already ported** (it is consumed by `CouponRuleMetadata` and `RuleTreeValidator`), so
   the port reuses it rather than duplicating the enum. `RuleTreeValidator`'s docblock already named
   `EligibilityEngine` as its runtime counterpart; that counterpart now exists.
3. **Migration guards.** The two new migrations early-return when the table exists, per v2 module house style. The
   targeting-mode widening is a separate migration rather than an edit of the merged `coupon_targetings` migration,
   because that table is created in every environment from the two-mode definition.
4. **`@property` block and one scoped `phpstan.neon` entry.** `CustomerMetrics` gained its `@property` declarations;
   the engine reads the `User` model's magic `email` / `created_at` columns line for line, so the file carries a
   scoped `property.notFound` ignore with its ticket reference.

## Behaviour pinned by the tests

- No targeting row means eligible with `no_targeting`.
- Assignment mode: no row is ineligible; a valid row is eligible; an exhausted quota and an expired assignment each
  fail with their legacy reason strings.
- Dynamic mode passes a four-rule AND tree against the metrics row and reports the evaluated metrics; a failing
  threshold reports the rule type and the actual value.
- A null rule tree is eligible (`no_rules`); an empty AND group fails closed with `empty_group`.
- Unknown rule type, unknown operator and an unrecognised targeting mode all fail closed.
- A tree nested deeper than ten levels fails with `max_depth_exceeded`.
- `assignment_and_dynamic` needs both gates; `assignment_or_dynamic` passes when either does.
- `not_claimed` blocks on an active claim and on a redeemed one, releases when the claim expired; `claimed` is the
  inverse.
- `area_in` matches only the user's own saved addresses in the allowed **and active** governorates, ignores an
  inactive governorate in the rule value, and rejects a non-integer id (`'1.5'`) as malformed.
- `has_email` is strict presence, `false` inverts it; `registered_after` / `registered_before` compare against
  `users.created_at` and an unparseable cutoff fails closed.
- `CustomerMetricsService::rebuildForUser()` counts only completed **and** paid orders for count, spend, dates and
  `coupons_used`; `getMetrics()` returns the stored row and `ensureMetrics()` lazily creates an empty one.

## Not in this ticket

`CouponOrchestrator` (which gate applies per targeting mode, claim requirements, `validateByCode`, the public-use
policy) is B8i3b2. `calcInvoicePrice()` / `addItemsInOrder()` are B8i3c. No route is attached, so route parity is
unchanged.

## Verification

- `pest tests/Feature/Marketing/CouponEligibilityEngineTest.php` — 13 passed, 55 assertions.
- `pest tests/Feature/Marketing tests/Feature/Order` — 273 passed, 1600 assertions.
- `phpstan analyse` (cold cache) and `pint`: clean.
