# K6b: Products public reads (3 routes)

Status: done (2026-12-04). Follows K6a (ADR 0044 scout, ADR 0045 support layer). Owner standing rule:
pick the option closest to legacy parity, execute it, record it here.

## Routes

Legacy `routes/api.php` lines 74, 102-103, public group (`api` + `throttle:public-api`), registered in
legacy order (brands-products sits with the brand reads, products after them). None of the three routes
is named in legacy and none is named in the port, so `products.index` (the admin apiResource route) stays
the only route that switches names to the `{ar,en}` map.

| Method | Path | Legacy | Controller |
|---|---|---|---|
| GET | `/api/v1/general/products` | api.php 102 | `General\ProductController::index` |
| GET | `/api/v1/general/products/{slug}` | api.php 103 | `General\ProductController::getProductBySlug` |
| GET | `/api/v1/general/brands-products` | api.php 74 | `General\BrandController::getBrandsProductsByQtySet` |

`brands-products` was deferred by K1 as S3 and lands here because it is a products read.

## Port log (legacy `/tmp/catch` to v2)

| Legacy source | Lines | v2 target |
|---|---|---|
| `app/Http/Controllers/Api/General/ProductController.php` | 53-79 (index), 81-116 (buildStrategyResponse), 118-166 (buildFallbackResponse), 239-257 (getProductBySlug) | `Modules/Product/app/Http/Controllers/General/ProductController.php` |
| `app/Services/General/ProductService.php` | 36-1097 (const, pricing enrichment, base query, scout search, offset + cursor pagination, product by slug, discount/new-arrivals/best-sales/parent-category/brands listings, related and cross-sell, dimension filters, search, id and relation-id filters, limit, dynamic filters) | `app/Services/General/ProductService.php` |
| `app/Services/General/ProductFilter.php` | 1-259 | `app/Services/General/ProductFilter.php` |
| `app/Services/General/ProductEngine/*` | whole tree (contract, resolver, 10 strategies) | `app/Services/General/ProductEngine/*` |
| `app/Services/General/BrandService.php` | 38-74 (`getBrandBySlug` products load, `getBrandsProductsByQtySet`) | `Modules/Catalog/app/Services/BrandService.php` |
| `app/Http/Controllers/Api/General/BrandController.php` | 35-65 | `Modules/Catalog/app/Http/Controllers/General/BrandController.php` |
| `app/Http/Resources/Product/ProductResource.php`, `ProductMiniResource.php` | whole files | `Modules/Product/app/Http/Resources/General/` |
| `app/Http/Resources/Brand/BrandProductResource.php`, `Brand/BrandResource.php` | whole files | `Modules/Product/app/Http/Resources/General/BrandProductResource.php`, `Modules/Catalog/app/Http/Resources/General/BrandResource.php` |
| `packages/marvel/src/Http/Resources/product/ProductCollectionMini.php` | whole file | `Modules/Product/app/Http/Resources/General/ProductCollectionMini.php` |
| `app/Http/Requests/Product/ProductIndexRequest.php` | whole file | `Modules/Product/app/Http/Requests/ProductIndexRequest.php` |

## Numbered deviations

| # | Strip | Legacy |
|---|---|---|
| S22 | Reviews: `withAvg`/`withCount` review aggregates, the rating filters, the review search leg, the `reviews` block of the product resources, the reviews eager-load in `getProductBySlug` and in `BrandService`, and the two review controller methods. Ratings therefore always render `0` and `ratings_count` is absent. Reviews are their own module (routes api.php 325-326) and out of catalog scope (spec.md). | Controller 259-287; ProductService 546-604, 242-289; ProductResource; BrandService 38-48 |
| S23 | `ProductFilter` blocks for promotion, flash_sale, banner and slider (relations and their `whereHas` legs), and the promotion/coupon relation-id filters in `applyRelationIdsFilters`. The remaining filters (category with descendants, brand, tag, ids, min/max price across variants, dimensions, search, in-stock, discount) are ported unchanged. | `ProductFilter.php` 100-190; ProductService 893-925 |
| S16 | Flash sales stay stripped (K6a S16): the three flash-sale strategy types are not registered in `ProductStrategyResolver`, so `type=flash_sales_product`, `flash_sale_end_this_week` and `flash_sale_end_today` answer 422. `applyFlashSaleFilter` is not ported. | ProductService 209-240, 338-455, 806-819 |
| S13 | WMS: the `locations` / `productLocations` blocks of the product resources. | ProductService 78-95; ProductResource |
| S14 | Banners and sliders: the relations and their filters (also inside S23). | ProductService 78-95; ProductFilter 139-188 |
| S24 | PHPStan path-scoped ignores for the legacy-shaped storefront service (magic model attributes, model scopes reached through relations whose generic Larastan cannot resolve, one redundant null guard kept line for line). The unused legacy `moneyValue` helper and the unused `roundMoney` copy in `ProductMiniResource` were dropped instead of ignored. | ProductService 1099-1107 |

Request keys of stripped features are ignored, not rejected, exactly as in K6a.

## Strips lifted here

K6b is the ticket the earlier deviations waited for, so it restores them in the same PR:

| Deviation | What comes back |
|---|---|
| K1 S2 | `Brand::products()`, `products` / `products.*` rules, `sync` in `saveBrand`/`updateBrand`, `load('products')` on store/update/show, admin `BrandResource` products block |
| K1 S3 | `GET /general/brands-products`, `General\BrandController::getBrandsProductsByQtySet` (+ `currencyAwareCacheKey`), `BrandService::getBrandsProductsByQtySet`, `HasChannelFilter`, products eager-load in `getBrandBySlug`, `BrandProductResource`, storefront `BrandResource` products block |
| K2 S5 | `Category::products()`, `products` rules, `sync`, `withCount('products')` in admin index/show and `CategoryHierarchyService`, `with('products')`, admin `CategoryResource` products block, `ChildrenCategoryResource` count fallback, `CategoryService` count + eager-load + pricing enrichment, storefront `CategoryWithChildResource` `products_count` and products block, `products_count` as an index sort key |
| K3 S7 | `AttributeValue::productVariants()` through `attribute_product` |
| K6a S18 | `STOREFRONT_DISPLAY_LIMIT` now lives on `ProductService`; `ProductResource` aliases it |

`tests/Feature/Catalog/BrandRoutesTest.php` used to pin the 404 for `brands-products`; it now asserts the
served route.

## Pinned quirks

- The show route is unnamed, so the `filters` key is merged into the single-product payload (legacy
  merges it for every non-`products.index` request).
- `pagination=cursor` is a 422 unless `CURSOR_PAGINATION_ENABLED` is true (new `config/cursor.php`);
  cursor + search is a 422 even then.
- Search bypasses the response cache; the cache key includes the currency and the channel.
- `type` defaults to `index`; an unknown or unregistered type is a 422.
- Product prices are rounded through the shared `ConvertsProductPrice` trait; `current_price` comes from
  `ProductPricingService`, so tax presentation stays identical to the admin reads.
- `products/{slug}` answers 404 for an inactive or missing product.

## Choices (owner standing rule: closest to legacy)

1. Counted `brands-products` in K6b (3 routes) instead of leaving it to a later ticket, since it is a
   products read and K1 S3 named K6 as its home.
2. Stripped reviews (S22) rather than porting them: their routes are out of catalog scope.
3. Kept the flash-sale strategies unregistered (S16) instead of faking the three types.
4. Restored every deferred products strip in this PR rather than opening follow-up tickets, so the
   brand/category admin payloads match legacy again.
5. Used a config flag for cursor pagination instead of hard-enabling it, matching the legacy env switch.
6. Added path-scoped PHPStan ignores (S24) rather than reshaping the legacy query code.

## Tests

`tests/Feature/Product/ProductPublicTest.php` (15 tests): anonymous list and show, the registered
strategy types and the 422 for unknown and flash-sale types, category (with descendants), brand, tag,
price-range and id filters, price ordering with a limit, cursor rejection, search, the show payload with
related and cross-sell keys and the merged `filters` key, 404s, `brands-products` grouping, brand show
with products, and the three restoration cases (brand create/update product sync, category create sync
plus `order=products_count`, storefront category `products_count` and products). Baseline 529 to 544
tests.
