# B2a Coupons core (issue #128, part 1)

Scope: coupons tables and models, admin `apiResource('coupons')`, validator, calculator, audience resolver, admin list filter. Parts B2b (assignments, rules, config helpers, targeting) and B2c (storefront coupons, claim, distribution) follow.

## Legacy sources read in full
`packages/marvel/src/Database/Models/{Coupon,CouponAssignment,CouponAssignmentUsage,CouponTargeting,CouponUsage,CouponClaim}.php`, `Http/Controllers/CouponController.php`, `Database/Repositories/CouponRepository.php`, `Http/Requests/{CouponRequest,UpdateCouponRequest,CouponIndexRequest}.php`, `Http/Resources/CouponResource.php`, `app/Services/Coupon/{CouponValidator,CouponCalculator}.php`, `Audience/CouponAudienceResolver.php`, `Discovery/AdminCouponFilter.php`, `app/Support/CouponCode.php`, `app/Http/Resources/Coupon/CouponTargetingResource.php`, `Coupons/CouponAssignmentResource.php`, the coupon migrations, and lang `coupon.php`.

## Deviations
1. One consolidated migration for the final coupon schema; `order_id` columns have no FK until orders land (B8).
2. Prettus repository dropped (ADR 0024). `addCouponToCart`, `approveCoupon`, `disApproveCoupon` have no legacy route and are not ported.
3. `Coupon::orders()` relation and `CouponAssignmentUsage::order()` wait for B8. The shop pivot (`CouponShop`) is excluded.
4. `destroy` for an unknown id uses the exception handler (404), as legacy `findOrFail` did.
5. `coupon_usages` keeps the legacy unique(coupon_id, user_id).
