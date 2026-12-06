# B8i2d — Promotion pricing (apply half) and checkout totals assembly

Part of #134, fifth ticket of the B8i order-creation chain (see `B8i-order-creation-chain.md`).

The half of promotion handling that prices a cart at checkout: applying a selected promotion to the cart lines,
turning gift promotions into order-line descriptors, clearing a promotion, counting usage, guarding gift stock —
and the `calculateCheckoutTotals()` assembly that layers the coupon on top of it.

## Legacy surface (verbatim)

No routes. Services and DTOs:

- `app/Services/General/PromotionService.php` (363) — `applySelectedPromotion()`, `clearPromotionFromCart()`,
  `incrementUsage()`, `decrementUsage()`, `throwIfGiftUnavailable()`, `isGiftStockAvailable()`,
  `removeLegacyGiftRows()`, `resolveSelectedGiftItem()` (the eligibility half was already ported in B2).
- `app/Services/General/PromotionEngine/PromotionApplicator.php` (142) — `applyOutcome()`: largest-remainder
  allocation of a discount across the matched lines, persisted as `promotion_id` + `discount_amount` + the new
  `total_price`, then the cart total.
- `app/Services/General/OrderService.php` — `calculateCheckoutTotals()` (lines 627-664).

Read in full at port time: the three files above, plus the whole `PromotionEngine` (resolver, strategies, DTOs,
outcomes, `PromotionResult`, `PromotionEvaluation` — already in v2 from B2), `Modules\Marketing\Models\{Promotion,Coupon}`,
`Modules\Order\Models\{Cart,CartItem}`, `Modules\Product\Models\{Product,ProductVariant}`, `App\DTOs\CheckoutTotals`,
`App\Enums\{PromotionMountType,ShippingMethod}`, and the `message.ERROR.PROMOTION_*` catalogue.

## Ported

- `Modules/Marketing/Services/PromotionEngine/PromotionApplicator.php` — verbatim.
- `Modules/Marketing/Services/PromotionService.php` — the checkout-coupled half appended verbatim; the constructor
  now takes the resolver and the applicator, as in legacy.
- `Modules/Order/Services/OrderService::calculateCheckoutTotals()` — verbatim: promotion first, coupon on the
  post-promotion total, subtotal derived as `finalTotal + promotionDiscount` so the financial invariant holds.
- `tests/Feature/Order/PromotionPricingTest.php` — 9 tests, 40 assertions.

## Deviations (numbered)

1. **Namespaces.** `App\Services\General\PromotionEngine\*` → `Modules\Marketing\Services\PromotionEngine\*`;
   `Marvel\Database\Models\{Cart,Promotion,Product,ProductVariant}` → `Modules\Order\Models\Cart`,
   `Modules\Marketing\Models\Promotion`, `Modules\Product\Models\{Product,ProductVariant}`. Expressions untouched.
2. **The eligibility half was already in v2** (B2 port), so only the checkout-coupled methods were appended; the
   class docblock now records the full legacy range instead of "eligibility half only".
3. **`phpstan.neon` parity block.** The port keeps the legacy `?? 0` reads on values it just computed, the
   always-true ternary on the gift guard and the `method_exists()` probe on `Product`, so the file carries a scoped
   ignore list with its ticket reference (same pattern as the K6a/K6b/K6c, B8i2b and B8i2c ports).

## Behaviour pinned by the tests

- With no promotion and no coupon the totals mirror the cart subtotal exactly.
- A 10% promotion over two 100 EGP lines discounts 20, writes `promotion_id` + `discount_amount` 20 and the line
  `total_price` 180 on the cart, and reports the promotion id/type/code in the totals.
- A 10 EGP coupon on top of that promotion applies to the post-promotion 180, giving 170 final with the coupon
  code and discount type carried on the totals (promotion → coupon precedence).
- Legacy gift cart rows are purged before pricing.
- A gift promotion yields exactly one order-line descriptor (`product_id`, `quantity` from the pivot,
  `promotion_id`) with zero discount and no cart mutation.
- `clearPromotionFromCart()` restores `price × quantity`, clears `promotion_id`/`discount_amount` and zeroes the
  promotion discount.
- `incrementUsage()` moves the counter once under a limiter of 1 and then no-ops; `decrementUsage()` never goes
  below zero.
- The gift guard throws the legacy `PROMOTION_GIFT_UNAVAILABLE` message only when the promised gift is genuinely
  short, and honours a pinned variant's counters.

## Not in this ticket

`calcInvoicePrice()` still needs `CouponOrchestrator::validateByCode()` (B8i3). `addItemsInOrder()` needs the coupon
and inventory reservation authorities (B8i3/B8i4). No route is attached, so route parity is unchanged.

## Verification

- `pest tests/Feature/Order tests/Feature/Marketing` — 252 passed, 1524 assertions.
- `phpstan analyse` (cold cache) and `pint`: clean.
