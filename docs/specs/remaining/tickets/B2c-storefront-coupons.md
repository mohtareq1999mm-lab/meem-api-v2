# B2c — Storefront coupons (catalog, my coupons, available, apply, claim)

Part of #128. Legacy source, read in full at port time:
`app/Http/Controllers/Api/General/CouponController.php` (260 lines),
`app/Services/General/CouponService.php` (165),
`app/Services/Coupon/CouponClaimService.php` (233),
`app/Services/Coupon/Discovery/CouponDiscoveryPolicy.php` (100),
`app/Services/Coupon/Discovery/CouponAction.php` (54),
`app/Services/Coupon/Distribution/Discovery/AvailableCouponsService.php` (145),
`app/Http/Requests/Coupon/ClaimCouponRequest.php` (18),
`app/Http/Resources/Coupons/CustomerCouponResource.php` (54),
`app/Http/Resources/Coupon/CouponClaimResource.php` (33),
`app/Exceptions/CouponClaimException.php` (77),
`config/coupon-distribution.php` (82), plus `routes/api.php` lines 78-96 (public general group,
catalog at line 90) and 255-280 (authenticated customer group, coupons at 269-272).

## Routes

| Method | URL | Middleware | Legacy |
| --- | --- | --- | --- |
| GET | `/api/v1/general/coupons` | `api`, `throttle:public-api` | `routes/api.php:90` |
| GET | `/api/v1/general/coupons/mine` | `api`, `auth:sanctum`, `throttle:authenticated` | `routes/api.php:269` |
| GET | `/api/v1/general/coupons/available` | same | `routes/api.php:270` |
| POST | `/api/v1/general/coupons/apply` | same | `routes/api.php:271` |
| POST | `/api/v1/general/coupons/{id}/claim` (`whereNumber`) | same | `routes/api.php:272` |

All five live in `Modules/Marketing/routes/api.php`. The catalog route sits in the module's existing
`v1/general` public group next to promotions and flash sales; the four customer routes are a new
`v1/general` authenticated group matching the legacy one at `routes/api.php:267`.

## What was ported

- `Modules\Marketing\Http\Controllers\General\CouponController` — `index`, `myCoupons`, `available`,
  `applyCoupon`, `claim` and the private `mapClaimExceptionMessage`. Behaviour kept verbatim: the
  guest/unresolvable-bearer split on the catalog (a presented but unresolvable token returns 401 so the
  client clears the dead token, instead of silently degrading to the guest shape), the versioned
  discovery cache keys, the `limit` clamp (`min(100, max(1, ...))`), the `search`/`start_date`/`end_date`/
  `couponsId`/`order` filters, the assignment-only exclusion, the per-coupon claim lookup, the
  `no_cart` / `invalid` / `already_applied` branches of apply, the 201/409/404/500 split of claim and the
  customer-safe rejection reason codes (`data.reason`, `data.code`).
- `Modules\Marketing\Services\CouponService` — `getCoupons`, `calcPrice`, `calcPriceByCode`, `findByCode`,
  `addCouponToCart` and `updateCartTotalPrice`. `addCouponToCart` keeps the transaction, the canonical
  code comparison (`CouponCode::normalize`) for the early `already_applied` return, the
  `CouponOrchestrator::validateByCode` gate and the cart write (`coupon`, recomputed totals, free-shipping
  flag).
- `Modules\Marketing\Services\Coupon\CouponClaimService` — the whole claim lifecycle: parent-row
  `lockForUpdate` on `coupon_targetings` for serialization, the `no_targeting` / `claim_not_required`
  guards, the ACTIVE and REDEEMED duplicate-claim guards, the `max_claims` slot count (REDEEMED always
  counts, ACTIVE counts while unexpired), the `EligibilityEngine` verdict and the bounded deadlock retry.
- `Modules\Marketing\Services\Coupon\Discovery\CouponDiscoveryPolicy` and `CouponAction` — the single
  decision point for visibility / eligibility / claim requirement / claim status / action / code exposure,
  consumed by both customer listings.
- `Modules\Marketing\Services\Coupon\Distribution\Discovery\AvailableCouponsService` — the personalized
  feed: the same catalog predicate, pagination, the per-page eligibility filter (ineligible rows dropped,
  never counted in `meta.total`), the versioned + locale-scoped cache key and the owner-safe item shape.
- `Modules\Marketing\Exceptions\CouponClaimException` — the reason constants and factories
  (`noTargeting`, `claimNotRequired`, `alreadyClaimed`, `maxClaimsReached`, `notEligible`) carrying the
  internal context that stays in logs.
- `Modules\Marketing\Http\Requests\ClaimCouponRequest`, `Modules\Marketing\Http\Resources\CustomerCouponResource`,
  `Modules\Marketing\Http\Resources\CouponClaimResource` — unchanged shapes.
- `config/coupon-distribution.php` — the three discovery knobs (`available_cache_ttl`,
  `available_default_limit`, `available_max_limit`), same names and defaults.

The models (`Coupon`, `CouponClaim`, `CouponAssignment`, `CouponTargeting`), the eligibility engine, the
orchestrator, `CouponDiscoveryCache` and the shared enums/constants already existed from B2a/B2b/B8i3b2 and
needed no schema change.

## Deviations

- **D1** — namespaces: `App\Http\Controllers\Api\General\CouponController` →
  `Modules\Marketing\Http\Controllers\General\CouponController`; `App\Services\General\CouponService` →
  `Modules\Marketing\Services\CouponService`; `App\Services\Coupon\*` →
  `Modules\Marketing\Services\Coupon\*`; `App\Http\Requests\Coupon\ClaimCouponRequest` →
  `Modules\Marketing\Http\Requests\ClaimCouponRequest`; the two resources →
  `Modules\Marketing\Http\Resources\*`; `App\Exceptions\CouponClaimException` →
  `Modules\Marketing\Exceptions\CouponClaimException`.
- **D2** — the legacy available-feed item exposed `'image' => $coupon->image`. Legacy has no `image`
  column and no accessor on the coupon model, so that key was always `null`. The port exposes the coupon's
  `coupons-desktop` / `coupons-mobile` media URLs in the same slot, matching what `CouponResource` already
  does for the admin and homepage shapes. No consumer saw a non-null value before, so nothing can regress;
  this makes the key actually populated.
- **D3** — `config/coupon-distribution.php` is ported as a subset: only the discovery knobs the storefront
  reads. The rest of the legacy file configures the RabbitMQ distribution backbone (chunk sizes, audience
  caps, outbox batches, retry delays, retention), which is not part of this port. Any future ticket that
  ports the fan-out adds its own keys to the same file.
- **D4** — `CouponClaimResource` reads `$claim->status->value` directly instead of the legacy
  `instanceof BackedEnum` fallback: the v2 model casts `status` to `App\Enums\CouponClaimStatus`, so the
  fallback was unreachable and PHPStan flagged it as an always-true instance check. The response value is
  the same string (`active` / `expired` / `redeemed`).
- **D5** — the two services and the controller gained typed relation/property docblocks (`Coupon::$name`,
  `CouponClaim`'s columns and `status` cast, `LengthAwarePaginator<int, Coupon>`). No behaviour change;
  PHPStan level 5 needs them for the relation and paginator reads.
- **D6** — the catalog cache keeps the v2 `HasCache::remember` helper (tag-based, with the locale suffix
  appended to every key) instead of legacy's raw `Cache::remember`, and `CouponDiscoveryCache::version()`
  replaces legacy's inline `MAX(updated_at)` version string. Both were ported in B2b and already retire
  listing entries on coupon/targeting/assignment/claim/usage writes.

## Tests

`tests/Feature/Marketing/StorefrontCouponTest.php` (prefix `sfcp`, 13 tests / 62 assertions): the guest
catalog serves public coupons with codes hidden and no action; a presented but unresolvable bearer token
gets 401; `search` + `limit` filter the catalog; an assignment-only coupon is hidden while a publicly
flagged assigned coupon stays listed; all four customer routes reject an anonymous caller; `/mine` returns
the caller's assignments (`remaining` derived from `max_uses - used`, `expired` flag) and claims with their
codes and enum status; `/available` lists the open coupon with its code and `apply` action and the
claim-required one with a hidden code and `claim` action, with `meta.total` counting only the eligible
rows; apply writes the code to the cart, discounts 100 → 90 and reports the second attempt as
`already_applied`; apply rejects a missing code (422), a missing cart (`COUPON_NO_CART`) and an unknown
code (`not_found` / `COUPON_NOT_FOUND`); claim returns 201 with the claim payload and 409 `already_claimed`
on the second attempt; an unknown coupon is 404 and a coupon whose targeting does not require a claim is
409 `claim_not_required`; the page-size cap rejects `limit=500` with 422 and honours `limit=50`.

Full suite: 1732 tests green locally (the only local failure is `tests/Unit/EnvironmentTest.php`, which
asserts PHP ≥ 8.5 and the local runtime is 8.4; CI runs 8.5). Cold PHPStan level 5 clean, Pint clean.
