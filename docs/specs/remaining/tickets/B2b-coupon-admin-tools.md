# B2b Coupon admin tools (part of #128)

Legacy sources (read in full): `packages/marvel/src/Rest/Routes.php` 307-333,
`packages/marvel/src/Http/Controllers/CouponAssignmentController.php`,
`packages/marvel/src/Database/Repositories/CouponAssignmentRepository.php`,
`packages/marvel/src/Http/Requests/{CouponAssignmentRequest,UpdateCouponAssignmentRequest}.php`,
`app/Http/Controllers/Api/Admin/{CouponRulesController,CouponTargetingController,CouponConfigurationController}.php`,
`app/Http/Requests/Coupon/UpsertTargetingRequest.php`,
`app/Services/Coupon/{CouponAssignmentValidator,CouponRuleMetadata,RuleTreeValidator}.php`,
`app/Services/Coupon/Discovery/CouponDiscoveryCache.php`, `app/Enums/EligibilityRuleType.php`,
`app/Events/CouponAssigned.php`, `app/Events/Coupons/{CouponLifecycleEvent,CouponTargetingChanged}.php`.

## Routes (Marketing module, admin group)
- `GET|POST coupons/{coupon}/assignments`, `GET|PUT|DELETE coupons/{coupon}/assignments/{assignment}`
- `GET coupons/rules` (declared before the coupons apiResource)
- `POST coupons/validate-configuration`, `GET coupons/{id}/usage-info`, `POST coupons/{id}/suggest-fix`
- `GET|PUT|DELETE coupons/{id}/targeting`

## Deviations
1. The three legacy controllers repeated near-identical in-controller admin checks. They are one trait,
   `AuthorizesCouponAdmin`. The legacy `type=admin` fallback always ended in 403 because a user model has
   `hasPermissionTo()`, so it is not reproduced as a separate path. Results are the same.
2. Prettus repository base dropped (ADR 0024); `CouponAssignmentRepository` is a plain class.
3. `CouponAssigned` and `CouponTargetingChanged` events are dispatched as in legacy. Their listeners
   (assigned-user notification: B6; distribution start: B2c) do not exist yet, so for now the events have no listener.
4. Raw error keys such as `COUPON_ALREADY_ASSIGNED_TO_USER` are passed to `apiResponse` as in legacy.
5. Legacy route-level `auth:sanctum`/`throttle:admin` come from the Marketing admin group.
6. Dead `authorizeAdmin()` wrapper in the targeting controller and the in-controller `auth:sanctum` middleware are dropped.

## Tests
`tests/Feature/Marketing/CouponAdminToolsTest.php` (helpers `cpnb*`).
