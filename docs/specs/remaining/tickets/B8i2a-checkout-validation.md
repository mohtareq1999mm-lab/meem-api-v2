# B8i2a — Checkout validation contract

Part of #134, second ticket of the B8i order-creation chain (see `B8i-order-creation-chain.md`).

Before the order-creation engine can take a checkout request it needs the request contract every later ticket
validates against, plus the two small pieces it depends on: the fulfillment vocabulary and the cart-empty signal.

## Legacy surface (verbatim)

No routes. Request/exception/enum only:

- `packages/marvel/src/Http/Requests/OrderCreateRequest.php` (147) — the checkout payload contract.
- `packages/marvel/src/Enums/FulfillmentType.php` (all lines) — `DELIVERY` / `PICKUP`.
- `app/Exceptions/CartEmptyException.php` (all lines) — empty-body `RuntimeException`.

Read in full at port time: the three files above, plus `Modules/Order/Services/OrderFlowService`
(`SUPPORTED_SHIPPING_TYPES`), `Modules/Order/Models/{Cart,CartItem}`, `Modules/Shipping/Models/PickupLocation`,
`Modules/Geo/Models/{Country,Governorate}`, `App\Enums\ItemType`, and the v2 `lang/{en,ar}/checkout.php`.

## Ported

- `Modules/Order/Http/Requests/OrderCreateRequest.php` — rules, `prepareForValidation()` and `messages()`
  verbatim: identity (`name`, `user_phone`, optional `user_email`), `address` required only for a physical cart on
  delivery, `selected_promotion_id` / `selected_gift_product_id`, `type`, `fulfillment_type` (pickup-only when
  `payment_method` is `pay_at_cashier`), `payment_method` (`online|cod|pay_at_cashier`), `gateway`,
  `shipping_type` against `OrderFlowService::SUPPORTED_SHIPPING_TYPES`, `flow_code` / `flow_id` existence,
  `flow_values`, `governorate_id` required only for physical delivery, `pickup_location_id` required for pickup,
  and the `analytics.*` GA4 block. `shipping_type` is lowercased and trimmed in `prepareForValidation()` so
  `'  LOCAL '` passes the allow-list exactly as the flow service accepts it.
- `App\Enums\FulfillmentType` — `DELIVERY` / `PICKUP`.
- `Modules/Order/Exceptions/CartEmptyException` — unchanged empty subclass of `RuntimeException`.
- `lang/{en,ar}/checkout.php` — `pay_at_cashier_requires_pickup` in both locales (the exact legacy strings).
- `tests/Feature/Order/OrderCreateRequestTest.php` — 10 tests, 37 assertions.

## Deviations (numbered)

1. **Namespaces.** `Marvel\Http\Requests\OrderCreateRequest` → `Modules\Order\Http\Requests\OrderCreateRequest`;
   `Marvel\Enums\{FulfillmentType,ItemType}` → `App\Enums\*`; `Marvel\Database\Models\CartItem` →
   `Modules\Order\Models\CartItem`; `App\Services\OrderFlow\OrderFlowService` →
   `Modules\Order\Services\OrderFlowService`. Inline fully-qualified class names were hoisted into imports.
2. **`FulfillmentType` as a constant class.** v2 does not use `BenSampo\Enum`; the port is a `final class` with
   `ConstantValues` (same shape as `App\Enums\ItemType`). The two values are identical, and the legacy `Enum`
   helpers were not used by the request.
3. **`lang/{en,ar}/checkout.php` gains one key.** v2's file carried only the B8b order-flow keys (B8b deviation 5
   defers the rest of the legacy checkout catalogue to the checkout ticket). The pay-at-cashier message is needed
   now, so it lands with its legacy wording; the remaining legacy checkout keys still land with B8i5.
4. **`rules()` docblock.** The legacy `@return array` on `prepareForValidation()` (which is `void` in v2) was moved
   to `rules()` as `array<string, mixed>`; PHPStan level 5 rejects the legacy pairing.

## Behaviour pinned by the tests

- A delivery checkout with delivery data validates and passes the payload through unchanged.
- `name`, `user_phone`, `address`, `governorate_id` and a malformed `user_email` each fail with 422 on the
  documented field; `address` and `governorate_id` are only required for a physical cart on delivery.
- A digital-only cart needs no address and no governorate.
- Pickup requires `pickup_location_id` and accepts a real location; `pay_at_cashier` combined with `delivery`
  fails 422 with `checkout.pay_at_cashier_requires_pickup` in the request locale.
- `shipping_type` is normalized (`'  LOCAL '` → `local`), an unsupported type fails 422, and an unknown
  `flow_code` fails 422.
- `analytics.consent` accepts `GRANTED`/`DENIED` in either case and rejects any other value.

## Guest note

`cartHasPhysicalItems()` keeps the legacy reading: a request with no authenticated user (guest checkout) always
counts as physical, so guests must send delivery data. Guest carts are keyed by `guest_id` in v2, and any
guest-specific cart detection lands with B8i5 (checkout endpoints), where the guest checkout request is wired.

## Not in this ticket

`OrderService`, `OrderCreationService`, `CouponOrchestrator`/`CouponReservationService` and
`OrderReservationService` stay out; they are B8i2b/B8i3/B8i4. The request is not yet attached to a route, so
route parity is unchanged.

## Verification

- `pest tests/Feature/Order/OrderCreateRequestTest.php` — 10 passed, 37 assertions.
- `phpstan analyse` (cold cache) and `pint` on the touched paths: clean.
