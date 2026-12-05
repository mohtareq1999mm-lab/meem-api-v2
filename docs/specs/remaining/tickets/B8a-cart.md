# B8a — Cart

Part of #134 (B8 orders, cart, refunds, invoices, shipments).

## Legacy surface (verbatim)

`packages/marvel/src/Rest/Routes.php` lines 418-427 — 7 routes, middleware `auth:sanctum`, `throttle:cart`, `lang`:

| Method | URL | Controller action |
| --- | --- | --- |
| GET | api/v1/cart | index |
| POST | api/v1/cart | store |
| GET | api/v1/cart/{id} (`whereNumber`) | show |
| POST | api/v1/cart/bulk-items | pluckItemsToCart |
| PUT | api/v1/cart/update-item | update |
| DELETE | api/v1/cart/delete-item/{itemId} | deleteItemFromCart |
| DELETE | api/v1/cart/delete-items | destroy |

Files read in full at port time: `Http/Controllers/CartController.php` (203), `Database/Repositories/CartRepository.php` (241),
`app/Services/General/CartInventoryService.php` (308), `Database/Models/Cart.php` (60), `Database/Models/CartItem.php`,
`Http/Requests/CartCreateRequest.php`, `Http/Requests/CartUpdateRequest.php`, `Http/Resources/CartResource.php`,
`Http/Resources/CartItemResource.php`, `app/Support/UniqueViolation.php`, `app/Exceptions/CartLineRejectionException.php`,
`app/Exceptions/ProductNotPurchasableException.php`, `config/cart.php`, `Enums/CartOperation.php`, `Enums/ShippingMethod.php`,
`app/Services/General/PromotionService.php` (363) and the whole `app/Services/General/PromotionEngine/` tree (12 files, 648 lines),
`app/Providers/RouteServiceProvider.php` lines 100-120 (limiter registrations).

## Ported

- New module `Modules/Order` (spec: "new Orders"), registered in `modules_statuses.json`, `modules/order` provider + route provider,
  `RouteParityTest` `$otherSpecModules` extended with `Order`.
- Migration `2026_12_06_000005_create_cart_tables.php`: `carts` + `cart_items` consolidated from the legacy 2020 create migration,
  the 2026-07-17 FK-cascade fix (folded into the CREATE; that legacy migration is a sqlite no-op) and `reminder_sent_at`.
- Models `Cart`, `CartItem`; enums `App\Enums\CartOperation`, `App\Enums\ShippingMethod` (constant classes + `ConstantValues::getValues()`, ADR 0045);
  `App\Support\UniqueViolation`; `App\Exceptions\CartLineRejectionException`, `App\Exceptions\ProductNotPurchasableException`
  (both implement the existing `App\Contracts\ApiRejection`, rendered by the shared handler).
- `Modules\Order\Services\CartInventoryService` (cart lifecycle only; never touches stock counters), `Modules\Order\Repositories\CartRepository`
  (`revalidatePromotion`, `persistCart` with the UNIQUE(user_id) race resolution, `applyItemToCart`, `syncItems`), requests, resources, controller.
- `Modules\Marketing\Services\PromotionEngine\*` — the full eligibility engine (`PromotionEligibilityResolver`, `PromotionEvaluation`,
  `PromotionResult`, `PromotionStrategy` contract, three strategies, outcomes, `GiftItem`) plus the eligibility half of
  `Modules\Marketing\Services\PromotionService` (`eligiblePromotions`, `eligiblePromotionsPayload`, `hasEligiblePromotion`, `subtotal`),
  which `CartResource.has_eligible_promotion` needs.
- `config/cart.php` (`max_item_quantity`, env `CART_MAX_ITEM_QUANTITY`).
- Legacy `cart` rate limiter (legacy `RouteServiceProvider` lines 108-114) registered in `AppServiceProvider` with the same 20/min keyed by
  user id or IP; `throttle` uses the shared bypassable policy, so enforcement follows `app.disable_rate_limiting` exactly as in legacy.
- `User::cart()` relation (legacy User model lines 160-163).

## Deviations (numbered)

1. Guest carts are deferred: `carts.guest_id` (UNIQUE FK to `guest_identities`), `guest_expires_at`, `Cart::guest()` and the
   guest-cart service paths belong to the guest-checkout ticket, which creates `guest_identities`. Until then
   `CartResource.guest_expires_at` renders `null` (the legacy value for authenticated carts) and `Cart::$fillable` omits the guest columns.
2. `CartRepository` extends `App\Repositories\Repository` (ADR 0024, no Prettus). The Prettus `boot()`/`RequestCriteria`/`$fieldSearchable`
   surface is dropped: no cart consumer reads it and `with()`/`where()` keep the legacy controller flow on native Eloquent.
3. The legacy `2026_07_17_000001_fix_cart_foreign_key_cascades` migration is folded into the consolidated CREATE instead of ported as a
   follow-up `change()` migration; both referenced FKs (`carts.user_id`, `cart_items.product_id`) are `nullOnDelete` from the start.
4. `PromotionService` is ported as its eligibility half only. `applySelectedPromotion`, `clearPromotionFromCart`,
   `increment/decrementUsage`, `throwIfGiftUnavailable`, `isGiftStockAvailable`, `removeLegacyGiftRows`, `resolveSelectedGiftItem` and the
   `CheckoutTotals` DTO are checkout-coupled and land with the checkout ticket. Consequently the constructor takes only the resolver.
5. PHPStan simplifications (behaviour unchanged): unused legacy `$productName` in `incrementItem()` dropped; `method_exists` guards that are
   always true on the v2 models (`getFirstMediaUrl`, `isSimple`, `variations`, `getTranslation`) replaced by direct calls;
   `deleteItemAndTidy()` returns `void`; `$item->attributes` read via `getAttribute('attributes')` (Eloquent's real protected property);
   `Product::find()` → `whereKey()->first()`; the `$user &&` guard in `deleteItemFromCart` dropped where PHPStan proves `$user` non-null.
6. Typed `@property` docblocks and relation generics added to `Product`, `ProductVariant`, `AttributeProduct` and `Promotion` so the ported
   engine passes level 5; no runtime change. The now-unmatched `phpstan.neon` ignores were pruned (`argument.unresolvableType` under
   `Modules/*/app/Http/Resources/*`, `property.notFound` for the two Import services and two digital-asset files).

## Pinned legacy quirks (tests)

- `CartLineRejectionException` re-localizes `message.<code>`; the quantity-cap message resolves through the literal
  `message.cart.inventory.quantity_maximum` catalogue key (the bare `cart.inventory.*` key stays a raw code, as in legacy).
- `apiResponse` omits the `data` key when the payload is empty: the coupon-delete warning returns `success: true` with no `data`.
- `bulk-items` clones the request per item, skips inactive/deleted products via `skipped_product_ids`, and reports per-line failures in
  `failed_items` without failing the batch.
- `update-item` keeps the existing line's shipping method when the payload omits it (`set` mode).
- `show` scopes by `user_id` before resolving, so a foreign cart id and a missing id are both 404.

## Tests

`tests/Feature/Order/CartRoutesTest.php` — 18 tests, 118 assertions: auth gate on all 7 routes, first-add creation with server-side pricing,
duplicate-line merging, non-purchasable product rejection envelope, fast-shipping eligibility, variable-product variant rules,
quantity cap (validation + service choke point), decrement-to-delete, shipping-method retention, paginated index, foreign-cart 404,
single-item delete and total recalculation, coupon warning + confirmed clear, empty-cart 404, bulk add with skipped/failed reporting,
`has_eligible_promotion` with and without a live promotion, and the 20/min limiter with limiting enabled.
