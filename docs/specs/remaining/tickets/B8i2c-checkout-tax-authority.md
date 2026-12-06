# B8i2c — Checkout tax authority and pricing helpers

Part of #134, fourth ticket of the B8i order-creation chain (see `B8i-order-creation-chain.md`).

The single authoritative tax point every checkout path goes through, plus the pricing helpers around it
(coupon pricing, cart price refresh, promotion eligibility, shipping-quote delegates, the cart-product guard,
flow-aware status targets).

## Legacy surface (verbatim)

No routes. Methods of `app/Services/General/OrderService.php` (918):

- `withTaxes()` (lines 672-780) — the authoritative tax calculation: product tax per line at the product rate on
  the coupon-allocated taxable base, order tax on the same base, shipping never taxable.
- `calculatePriceByCoupon()` (554-580), `refreshCartItemPrices()` (582-614), `getCartUser()` (546-553),
  `eligiblePromotionsForUser()` (504-512).
- `getGovernorateShippingInfo()`, `resolveShippingPrice()`, `resolveFreeShippingByThreshold()`,
  `resolveShippingChargeForCart()`, `resolveFreeShippingByCoupon()` (514-544) — thin delegates to the quote authority.
- `getAllowedOrderStatusTargets()`, `getFlowAwareStatusTargets()` (783-850).
- `assertCartProductsActive()` (859-890).

Read in full at port time: the whole legacy `OrderService.php`, `app/Services/Tax/TaxCalculator.php`,
`app/Services/Coupon/CouponCalculator.php`, `App\DTOs\CheckoutTotals`, `App\DTOs\Tax\TaxBreakdown`,
`app/Services/Shipping/ShippingQuoteService.php`, `Modules\Marketing\Models\Coupon` (scopes `valid`, `byCode`),
`Modules\Marketing\Services\PromotionService`, `Modules\Order\Models\{Cart,CartItem,Order,OrderFlow,OrderStatus}`,
`Modules\Order\Services\OrderFlowService`, `Modules\Product\Models\Product`, `App\Models\Settings`,
`App\Enums\ShippingMethod`, `app/Services/Pricing/ProductPricingService`.

## Ported

- `Modules/Order/Services/OrderService.php` — `withTaxes()` verbatim (cents-based allocation via
  `TaxCalculator::toCents/allocate/groupLineTaxes/amountOn/fromCents`, per-rate line groups, every taxable line
  present in `lineTaxes` even with no product tax, order tax only when `settings.order_tax_enabled` and a positive
  rate, guarded by `Schema::hasColumn`), plus the coupon pricing, cart refresh, promotion eligibility, shipping
  delegates, cart-product guard and flow-aware status targets.
- `tests/Feature/Order/OrderServiceTotalsTest.php` — 9 tests, 43 assertions.

## Deviations (numbered)

1. **Partial class, documented seams.** The legacy class also owns the checkout doors (`calcInvoicePrice`,
   `addItemsInOrder`) and the read surface (`paginateForUser`, `getOrderForUser`). Those need
   `CouponOrchestrator`/`CouponReservationService` (B8i3), `OrderReservationService` (B8i4) and the order read
   endpoints, so this ticket ports the calculation surface only; the constructor carries just
   `PromotionService` and `ShippingQuoteService`, and the remaining collaborators join in B8i2d/B8i3/B8i4.
2. **Namespaces.** `Marvel\Database\Models\{Coupon,Cart,Order,Product,Settings}` →
   `Modules\Marketing\Models\Coupon`, `Modules\Order\Models\{Cart,Order}`, `Modules\Product\Models\Product`,
   `App\Models\Settings`; `Marvel\Enums\ShippingMethod` → `App\Enums\ShippingMethod`;
   `App\Services\Coupon\CouponCalculator` → `Modules\Marketing\Services\Coupon\CouponCalculator`;
   `App\Services\General\PromotionService` → `Modules\Marketing\Services\PromotionService`;
   `App\Services\OrderFlow\OrderFlowService` → `Modules\Order\Services\OrderFlowService`;
   `App\Models\OrderFlow\OrderFlow` → `Modules\Order\Models\OrderFlow`. Expressions untouched.
3. **`phpstan.neon` parity block.** The port keeps the legacy float rate-group keys, the nullsafe `Settings`
   read, the magic `Product` tax columns and the private helpers that only the deferred doors call, so the file
   carries a scoped ignore list with its ticket reference (same pattern as the K6a/K6b/K6c and B8i2b ports).
4. **Private helpers tested by reflection.** `calculatePriceByCoupon`, `refreshCartItemPrices` and
   `assertCartProductsActive` stay private as in legacy (the legacy suite also reached them by reflection), so the
   tests invoke them through `ReflectionMethod`.

## Behaviour pinned by the tests

- A 40 EGP coupon over two 100 EGP lines allocates 20 per line; a 14% line yields 11.2 and a 5% line yields 4.0 of
  product tax, the order tax (2.5%) applies to the 160 taxable base and adds 4.0, and the shipping price never
  enters the tax base.
- A gift-only cart returns the totals untouched (no breakdown).
- With order tax disabled the product tax still computes and `order_tax_rate` stays null.
- Coupon pricing follows the canonical calculator: fixed rate 20 on 100 → 80, free-shipping coupon reports
  `freeShipping` with no discount, no coupon reports a null discount type.
- `refreshCartItemPrices()` moves a line to the product's current price and leaves gift lines at zero.
- `assertCartProductsActive()` throws for an inactive product and for a line whose product was hard-deleted, and
  passes for an active cart.
- `eligiblePromotionsForUser()` is null without a cart and an array with one.
- `getFlowAwareStatusTargets()` offers the supervised exits (`cancelled`) and never the current status.
- The shipping delegates: the free-shipping threshold applies strictly above the threshold, a free-shipping
  coupon waives the price, and a digital-only cart is charged nothing.

## Not in this ticket

`calculateCheckoutTotals()` needs `PromotionService::applySelectedPromotion()` (legacy promotion pricing, 363-line
service), which lands in B8i2d together with `calcInvoicePrice()`; `addItemsInOrder()` follows in B8i3/B8i4 once the
coupon and inventory reservation authorities exist. `markCodAsPaid()`/`markCashierPaid()` wait for
`OrderTransitionService::completeManualPayment()`. No route is attached, so route parity is unchanged.

## Verification

- `pest tests/Feature/Order` — whole order suite green (163 + 9 new tests).
- `phpstan analyse` (cold cache) and `pint`: clean.
