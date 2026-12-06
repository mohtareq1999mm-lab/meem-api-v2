# B8i3c — Checkout price preview (`calcInvoicePrice`)

Part of #134, fourth ticket of B8i3 (coupons at checkout) in the B8i order-creation chain
(see `B8i-order-creation-chain.md`).

Before an order exists, the cart screen asks what the customer will pay. That preview has to agree with the order
total to the piastre, so legacy computes it through the same authorities checkout uses: the coupon orchestrator,
the promotion/coupon totals assembly, the shipping quote and the single tax point.

## Legacy surface (verbatim)

No routes. One method:

- `app/Services/General/OrderService.php` — `calcInvoicePrice()` (lines 178-232).

Read in full at port time: the method above plus everything it calls, all already in v2 —
`CouponOrchestrator::validateByCode()` (B8i3b2), `calculateCheckoutTotals()` (B8i2d), `withTaxes()` (B8i2c),
`ShippingQuoteService::quoteForCart()` (B8i1), `getCartUser()`, and the `Cart` / `CartItem` models.

## Ported

- `Modules/Order/Services/OrderService::calcInvoicePrice()` — verbatim: inside one transaction it resolves the
  user's active cart, drops a coupon the orchestrator rejects (so a stale cart coupon never silently discounts),
  assembles the totals, quotes shipping for the requested governorate with the coupon's free-shipping waiver, adds
  the authoritative tax breakdown, rounds `net + tax + shipping`, writes the cart total and returns it. Any failure
  surfaces as an `InvalidArgumentException` carrying the original message.
- `tests/Feature/Order/CalcInvoicePriceTest.php` — 7 tests, 12 assertions.

## Deviations (numbered)

1. **No namespace change in the expressions.** The method moved into `Modules\Order\Services\OrderService` (the
   class already ported in B8i2c/B8i2d); `DB`, `Request` and `CouponOrchestrator` joined its imports.
2. **Pint normalization.** The ported body was normalized by the repo's Pint config (`! $cart` spacing and brace
   placement). No expression changed meaning.
3. **Message keys left as legacy.** `checkout.cart_not_found` and `checkout.cart_empty` are absent from the legacy
   catalogue too, so they resolve to the raw key exactly as in legacy; the checkout message catalogue lands with
   B8i5 rather than being invented here.

## Behaviour pinned by the tests

- A two-line cart previews as `200 + 20 shipping = 220`, and the cart row stores that total.
- Without a chosen governorate there is no shipping charge.
- The explicitly selected promotion is applied in the preview (200 → 180).
- A coupon the user already redeemed is dropped from the cart and the preview runs undiscounted; a valid coupon
  keeps its discount (100 → 90) and stays on the cart.
- No active cart and an empty cart each fail with their legacy messages.

## Not in this ticket

`addItemsInOrder()` — the canonical creation door — needs `OrderReservationService` (B8i4) and
`OrderTransitionService::cancelAsSuperseded()`; it lands in B8i4b on top of those. No route is attached, so route
parity is unchanged.

## Verification

- `pest tests/Feature/Order/CalcInvoicePriceTest.php` — 7 passed, 12 assertions.
- `pest tests/Feature/Order` — 188 passed, 1083 assertions.
- `phpstan analyse` (cold cache) and `pint`: clean.
