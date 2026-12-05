# M10: nav-data and enum-types

Closes #104. Modules: `Modules/Cms` (routes, controller), `Modules/Catalog` (resource), `app/` (service, enums).

## Routes ported (2)

- `GET v1/general/nav-data` (`api` + `throttle:public-api`), legacy `routes/api.php` line 67, `HomeController::navData`.
- `GET v1/enum-types`, legacy `Rest/Routes.php` lines 626-638. Same payload and middleware (none), served by an invokable controller.

## Port log

| v2 | Legacy |
| --- | --- |
| `Modules/Cms/app/Http/Controllers/General/HomeController.php` | `app/Http/Controllers/Api/General/HomeController.php` lines 34-41 |
| `app/Services/General/NavDataService.php` | nav path of the legacy home service, lines 40-61, 407-496 (see deviation 1) |
| `Modules/Catalog/app/Http/Resources/General/CategoryNavbarResource.php` | `app/Http/Resources/Category/CategoryNavbarResource.php` |
| `app/Enums/CouponType.php`, `PromotionType.php`, `PromotionMountType.php`, `FlashSaleType.php` | `packages/marvel/src/Enums/*` (`DiscountType` and `ProductType` already existed) |
| `Category` and `Product` model hooks calling `NavDataService::clearCache()` | `app/Observers/CategoryObserver.php` 122-125, `ProductObserver.php` 180-191 |

## Deviations

1. **No HomeService (ADR 0039).** The owner deleted HomeService and ruled it must not be recreated, so the nav path lives in `NavDataService` (renamed in the follow-up PR after the first M10 merge shipped it under the old name). It keeps only the nav-bar cache key and the category tree. `getHomeData` and its helpers are not ported. `HomeController::index` and every `HomeService` method outside the nav-bar path have no live route in legacy `routes/api.php` or `Rest/Routes.php`. They would pull flash sales, coupons and weekly products that belong to Marketing. If a route appears later it is a new ticket.
2. **Cache invalidation hooks on the models, not observers.** v2 has no Category or Product observers yet. The nav-bar cache clear that legacy runs from those observers is attached as `saved`, `deleted`, `restored` and `forceDeleted` model events. The audit and tag-flush parts of those observers are not part of this ticket.
3. `enum-types` is an invokable `EnumTypeController` instead of a closure, so the route-parity gate can attribute it to a module. Response is identical.
4. The four new enums stay constant classes (ADR 0045, no BenSampo).

## Pinned legacy quirks

- `level` is read with `integer()`; values 1..3 are used, larger clamps to 3, 0 or missing means 3, and the nav resource hides children at that depth by its own `level` field and the `level` query param.
- The cache key is `<channel>:home-nav-bar` (plus `:level:N`), TTL 120 seconds, not varied by locale (legacy quirk).
- Roots are ordered by active product count, descending.

## Verification

`tests/Feature/Cms/NavDataEnumTypesTest.php`.
