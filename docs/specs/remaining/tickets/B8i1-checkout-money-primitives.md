# B8i1 — Checkout money primitives

Part of #134, first ticket of the B8i order-creation chain (see `B8i-order-creation-chain.md`).

The order-creation engine is money math that has to stay identical to legacy, so it starts with the three pieces
every later ticket depends on: the totals DTO, the tax breakdown DTO and the single shipping-quote authority.

## Legacy surface (verbatim)

No routes. Libraries only:

- `app/DTOs/CheckoutTotals.php` — the checkout totals contract (`subtotal`, `promotionDiscount`, `couponDiscount`,
  `finalTotal`, gift items, coupon metadata, currency, optional tax) with `withTax()`, the tax accessors,
  `getTotalDiscount()`, `promotionId/Code/Type()` and `toArray()`.
- `app/DTOs/Tax/TaxBreakdown.php` — computed tax amounts in catalog currency (`productTaxableAmount`,
  `productTaxAmount`, `orderTaxRate`, `orderTaxableAmount`, `orderTaxAmount`, `lineTaxes`, `taxableBase`).
- `app/Services/Shipping/ShippingQuoteService.php` (137) — `governorateShippingInfo()`, `shippingForCart()`,
  `quote()`, `quoteForCart()`, `applyFreeShippingThreshold()`, `applyCouponWaiver()`.

Read in full at port time: the three files above, plus `Modules/Geo/Models/Governorate` (`shippingPrice()`),
`Modules/Shipping/Models/ShippingPrice`, `Modules/Order/Models/Cart`/`CartItem`, `App\Enums\{DiscountType,ItemType}`.

## Ported

- `app/DTOs/CheckoutTotals.php`, `app/DTOs/Tax/TaxBreakdown.php` — verbatim.
- `app/Services/Shipping/ShippingQuoteService.php` — verbatim; the governorate `shipping_prices` row and the
  free-shipping precedence stay the only price authority, and a client price is never accepted.
- `tests/Feature/Order/ShippingQuoteTest.php` — 5 tests, 31 assertions.

## Deviations (numbered)

1. **Namespaces.** `Marvel\Database\Models\{Cart,Governorate}` → `Modules\Order\Models\Cart` /
   `Modules\Geo\Models\Governorate`; `Marvel\Enums\{DiscountType,ItemType}` → `App\Enums\*`.
2. **Two PHPStan-only expression tweaks.** `(float) ($info['price'] ?? 0)` → `(float) $info['price']` (the key is
   always present and non-nullable), and `$item->product?->item_type` → `$item->product->item_type` (the nullsafe
   was flagged as unnecessary because `??` already handles null). Same values, no behaviour change.
3. **Model docblocks.** `Governorate` gained `@property` declarations plus a `HasOne<ShippingPrice, $this>` generic
   on `shippingPrice()`; `ShippingPrice` gained its `@property` block. Typing only.

## Behaviour pinned by the tests

- An unknown, missing or inactive governorate quotes zero and never invents a price; an active one returns its
  price and `free_shipping_over` as floats.
- Physical carts are charged the governorate rate, and the free-shipping threshold applies strictly (`>`, not `>=`).
- A digital-only cart is never charged shipping, while the authoritative rate stays visible in the projection.
- A free-shipping coupon waives the quoted amount and the projection reports the coupon waiver separately from the
  threshold waiver.
- `CheckoutTotals` reports zero (not null) tax when it has no breakdown, sums product and order tax, sums both
  discounts, and `withTax()` returns a copy that carries the breakdown without touching the totals.

## Verification

- `pest tests/Feature/Order/ShippingQuoteTest.php` — 5 passed, 31 assertions.
- `phpstan analyse` on the touched paths and `pint`: clean.
