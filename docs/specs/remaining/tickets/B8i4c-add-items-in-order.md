# B8i4c — The canonical order creation door (`addItemsInOrder`)

Part of #134, fourth ticket of B8i4 in the B8i order-creation chain (see `B8i-order-creation-chain.md`).
Every collaborator it drives (pricing, tax, shipping quote, flow inputs, creation persistence, reservation,
coupon reservation, transitions) is already ported; this ticket is the door that sequences them.

## Legacy surface (verbatim)

`app/Services/General/OrderService.php` lines 200-506 (`addItemsInOrder`) plus the `$dataArray` column list and
the constructor's seven collaborators (lines 43-58), read in full at port time.

## Ported

- `Modules/Order/Services/OrderService.php` — `addItemsInOrder($request, ?Cart $ownedCart = null, ?int
  $guestId = null)` verbatim, plus the `$dataArray` property and the full constructor
  (`PromotionService`, `OrderCreationService`, `CartInventoryService`, `OrderReservationService`,
  `OrderTransitionService`, `CouponReservationService`, `ShippingQuoteService`).
  The door keeps every legacy rule in order: guest-cart ownership check, locked cart read, price refresh and
  product guard, authoritative coupon revalidation (clearing the cart coupon when it fails) with the
  free-shipping flag, request-then-cart-line promotion and gift selection, pending order resolved before
  totals, totals + minimum-order-amount gate, shipping quote, one authoritative tax pass, pending-retry
  invariants (shipping type, explicit flow), committed-pending supersede through `cancelAsSuperseded()`,
  release-before-reuse of the inventory and coupon reservations, item sync/create, the reservation with the
  F-04 gift-specific stock error, the COD/cashier commit-at-creation rule, the checked-out cart slice, and
  `finalizeOrder()` strictly after commit.
- `tests/Feature/Order/OrderAddItemsTest.php` — 10 tests, 31 assertions.

## Deviations (numbered)

1. **Namespaces only** for the collaborators: `App\Exceptions\CartEmptyException` →
   `Modules\Order\Exceptions\CartEmptyException`, `App\Exceptions\InsufficientStockException` →
   `Modules\Order\Exceptions\InsufficientStockException`, `App\Services\OrderFlow\OrderFlowService` →
   `Modules\Order\Services\OrderFlowService` (same namespace, so the calls are unqualified),
   `Marvel\Database\Models\{Cart,Coupon,Order}` → `Modules\Order\Models\{Cart,Order}` /
   `Modules\Marketing\Models\Coupon`, `Marvel\Enums\{ShippingMethod,DiscountType}` →
   `App\Enums\{ShippingMethod,DiscountType}`.
2. **`Coupon::byCode()` is the scope.** Legacy calls it as a static builder (`Coupon::byCode(...)`); v2 defines
   `scopeByCode`, so the call is `Coupon::query()->byCode(...)`. Same canonical, case-insensitive lookup.
3. **`CART_NOT_FOUND` stays the legacy global constant** (`app/Support/constants.php`), as in every other port
   that uses it.

4. **`$checkoutTotals->giftItems ?? []` loses its null-coalesce.** Legacy guarded a DTO property that v2 types
   as a non-nullable array, so the fallback is unreachable; the call passes the property directly.

## Behaviour pinned by the tests

- A cart checkout creates one `pending` order linked to the user, with its items, an ACTIVE reservation, the
  shipping quote and tax inside the total, and an emptied cart slice.
- COD and `pay_at_cashier` commit stock at creation (stock down, sold up, reservation zeroed).
- A retry with a refilled cart reuses the same pending order instead of creating a second one.
- A retry against a COMMITTED pending order supersedes it (`cancelled` + `restored`) and creates a fresh
  committed order; the stock ends at the new order's quantity.
- An empty cart throws `CartEmptyException`.
- A shipping-type conflict on a pending retry throws
  `checkout.pending_order_shipping_type_conflict`.
- A guest checkout links `guest_id` with `user_id` NULL, and a cart that is not the verified guest cart throws
  `guest_checkout.cart_not_found`.
- A free-shipping coupon zeroes the shipping charge in the created order.

## Not in this ticket

The HTTP doors (checkout controller, guest checkout endpoint, idempotency keys) are B8i5; the payment-attempt
lifecycle is B8i6. `markCodAsPaid()` / `markCashierPaid()` and the order read surface (`paginateForUser`,
`getOrderForUser`) stay with the tickets that own their routes.

## Verification

- `pest tests/Feature/Order/OrderAddItemsTest.php` — 10 passed, 31 assertions.
- `pest tests/Feature/Order tests/Feature/Marketing` — green.
- `pint` on the touched paths and `phpstan analyse` (cold cache): clean.
