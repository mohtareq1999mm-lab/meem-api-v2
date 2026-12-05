# MK1: promotions (issue #107)

New module `Modules/Marketing`. Admin routes: legacy `Rest/Routes.php` line 344 (`apiResource('promotions')`). Storefront: legacy `routes/api.php` lines 87-88 (`GET promotions`, `GET promotions/{slug}`).

Legacy files read in full: `PromotionController`, `PromotionRepository`, `Promotion` model, `PromotionRequest`, `UpdatePromotionRequest`, admin `PromotionResource`, `Api/General/PromotionController`, `PromotionDataService`, `Promotion/PromotionResource`, and the four promotion migrations.

## Ported
- Admin CRUD with VIEW/CREATE/UPDATE/DELETE_PROMOTION, 13-key index envelope, default limit 15, search/status/type/type_amount filters, `order_by`/`sort`, PROMOTIONS cache tag flushed on store/update/destroy.
- Storefront list (valid scope, limit clamp 1..100, start/end date, `promotionsId`, order) and slug lookup (LIKE quirk kept), active products with channel filter and pricing.
- Models, pivots (`promotion_product`, `promotion_gift_products`), auto code (ALL/PRO prefix), discount/value mirroring, `promotions` media disk.
- `App\Exceptions\MarvelBadRequestException` (HttpException 400), needed by the repository.

## Deviations
1. The Prettus `RequestCriteria` is not reproduced; the repository is a plain class (ADR 0024).
2. The shop pivot (`promotionShop`) is excluded (owner: no shops anywhere).
3. Store and update failures throw `MarvelBadRequestException`, which the controller's `catch (MarvelException)` never catches (same as legacy), so the global handler renders 400.
4. A `quantity` promotion with gifts and no discount fails at the DB (`value` is NOT NULL) and returns 400, as in legacy. Pinned, not fixed.
5. Only `promotion_gift_products` from the legacy checkout-fields migration is ported; the orders columns belong to the orders module.
6. The promotion engine strategies (`app/Services/General/PromotionEngine/*`) have no route and are out of MK1 scope.
7. Closure-free: all routes use controller classes.
