# B8h2 — Guest cart

Part of #134 (B8 orders, cart, refunds, invoices, shipments), sub-ticket of the B8h split (#165).
Builds on B8h1 (guest identity foundation) and B8a (cart domain).

A guest cart is an ordinary `carts` row owned by a Guest Identity (`carts.guest_id`). Ownership is resolved
only from the verified credential; a cart id is never accepted as authorization, and every price and total is
recalculated by the canonical cart/pricing services.

## Legacy surface (verbatim)

| Route | Legacy | Controller |
| --- | --- | --- |
| `GET /api/v1/guest/cart` | `routes/api.php` 207-209 (`GuestSurface::CART_READ`) | `Api\General\Guest\GuestCartController::show` |
| `POST /api/v1/guest/cart/items` | `routes/api.php` 210-212 (`CART_WRITE`) | `GuestCartController::store` |
| `PUT /api/v1/guest/cart/items` | `routes/api.php` 213-215 (`CART_WRITE`) | `GuestCartController::update` |
| `DELETE /api/v1/guest/cart/items/{itemId}` (`whereNumber`) | `routes/api.php` 216-219 (`CART_WRITE`) | `GuestCartController::destroyItem` |
| `DELETE /api/v1/guest/cart` | `routes/api.php` 220-222 (`CART_WRITE`) | `GuestCartController::destroy` |

`CART_READ` mounts the limiter only (`guest_cart_read`): a cold-start probe resolves lazily and must work with
no identity. `CART_WRITE` mounts `guest.session` + `guest.csrf` + `guest.cookie_refresh` + `guest.throttle:guest_cart_write`,
so a write can never mint a session and always re-queues the cookie transport.

Read in full at port time: `app/Http/Controllers/Api/General/Guest/GuestCartController.php` (106),
`app/Services/Guest/GuestCartService.php` (267), `GuestCartEligibility.php` (214),
`app/Enums/GuestCartRejectionReason.php` (21), `app/Exceptions/GuestCartRejectionException.php` (49),
`app/ValueObjects/GuestEligibilityVerdict.php`, `packages/marvel/src/Database/Models/Cart.php` (guest columns
and the `guest()` relation), `packages/marvel/src/Http/Requests/{CartCreateRequest,CartUpdateRequest}.php`,
`packages/marvel/src/Http/Resources/CartResource.php`, `packages/marvel/src/Repositories/CartRepository.php`
(`applyItemToCart`/`syncItems`), `app/Services/General/CartInventoryService.php`
(`incrementItem`/`decrementItem`/`releaseItem`/`releaseCart`).

## Ported

- `app/ValueObjects/GuestEligibilityVerdict.php` — verbatim value object (`allowed` / `rejected` + optional
  known ceiling).
- `app/Enums/GuestCartRejectionReason.php` — verbatim closed reason set (the machine-readable `data.reason`).
- `app/Exceptions/GuestCartRejectionException.php` — verbatim; implements `App\Contracts\ApiRejection`, which
  v2's handler already renders as 422 with `data.reason` and no field errors.
- `app/Services/Guest/GuestCartEligibility.php` — verbatim: physical only, home-channel fast-shipping exclusion,
  `SCHEDULED` only, variant required for variable products, and stock ceilings where stock is known
  (`0`/`NULL` keeps the unlimited/unknown semantics). `evaluateCart()` stays for login merge.
- `app/Services/Guest/GuestCartService.php` — verbatim: one cart per guest arbitrated by
  `UNIQUE(carts.guest_id)` with loser-resolves-winner, `applyWithRetry` for a cart deleted by a concurrent login
  merge, `removeItem`/`clear` inside `lockForUpdate` transactions with inventory release, and retention moved
  forward only on genuine mutations (`touch()` extends `carts.guest_expires_at` + identity expiry).
- `Modules/Order/app/Http/Controllers/Guest/GuestCartController.php` — verbatim, extends `CoreController`.
- `Modules/Order/routes/api.php`: the five `v1/guest/cart*` routes, each with its single `GuestSurface` case.
- `Modules/Order/app/Models/Cart.php`: `guest_id` / `guest_expires_at` (docblock, fillable, datetime cast) and the
  `guest()` relation, matching legacy.
- `Modules/Product/app/Models/ProductVariant.php`: `@property` docblocks (see deviation 3).
- `tests/Feature/Order/GuestCartTest.php` — 12 tests, 81 assertions.

## Deviations (numbered)

1. **Namespaces.** `Marvel\Database\Models\{Cart,CartItem,Product,ProductVariant}` → `Modules\Order\Models\*` /
   `Modules\Product\Models\*`; `Marvel\Database\Repositories\CartRepository` → `Modules\Order\Repositories`;
   `App\Services\General\CartInventoryService` → `Modules\Order\Services`; `Marvel\Enums\{CartOperation,
   ShippingMethod,ItemType}` → `App\Enums`.
2. **Cart ownership columns.** The guest columns were added by the B8h1 migration, so B8h2 only teaches the
   `Cart` model about them (fillable, cast, `@property`, `guest()` relation).
3. **`ProductVariant` docblocks.** The model had no `@property` block, so PHPStan could not see `product_id` /
   `in_stock`; both are now declared (v2 convention, no behaviour change) and the now-unnecessary
   `ProductVariant` path was dropped from the `property.notFound` ignore in `phpstan.neon`.
4. **Rejections that HTTP never reaches.** `exists:products,id` and `Rule::in(CartOperation::getValues())` in the
   cart requests fire before the domain, so an unknown product or operation is a validation 422 over HTTP. The
   closed `GuestCartRejectionReason` values for those two cases are asserted at the service boundary (the path
   login merge uses) instead of through the endpoint.
5. **Test transport.** Guest writes are sent with `withCredentials()` + `withUnencryptedCookie()` (the cookies are
   excepted from transport encryption), and the `X-CSRF-Token` header is the readable CSRF cookie value.

## Behaviour pinned by the tests

- `GET /guest/cart` with no credential is 200 with `data.cart: null` and mints neither an identity nor a cart.
- Every write without a verified session is 401 `session_required`, and nothing is created.
- First add creates the cart: server-side pricing (`total_price` = price × quantity), `guest_id` = the verified
  identity, `user_id` null, `status` active, `guest_expires_at` set, identity retention extended, and the browser
  cookies re-queued on the response.
- `PUT` is increment/decrement like the authenticated contract (1 + 2 = 3 → 150), removing a line recalculates the
  total, removing an unknown line is 404 `DELETE_CART_ITEM_FAILED`, clearing is idempotent while a cart row exists,
  and a guest with no cart gets 404 `CART_NOT_FOUND`.
- A cookie-authenticated write without the double-submit token is 419 `csrf_failed` and creates no cart.
- Ineligible lines are 422 with `data.reason`: digital product, fast shipping, and quantity over known stock.
- Reads never extend retention.
- Two guests keep two isolated carts, each resolved from its own credential.

## Verification

- `pest tests/Feature/Order/GuestCartTest.php` — 12 passed, 81 assertions.
- Full suite locally: 1 failure only, `EnvironmentTest` (asserts PHP >= 8.5; the local static PHP is 8.4, CI runs 8.5).
- `phpstan analyse` (whole app, level 5) and `pint --test`: clean.
