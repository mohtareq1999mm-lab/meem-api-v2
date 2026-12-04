# K1: Brands (6 admin routes + 2 storefront routes)

Status: done (2026-12-03).

## What

5 CRUD routes (`GET/POST /brands`, `GET/PUT/DELETE /brands/{brand}`) and `PUT /brands/reorder`,
from legacy `packages/marvel/src/Rest/Routes.php` lines 171 and 170, under the admin group
(`auth:sanctum`, `throttle:admin`, `lang`), permissions
`view-brands|view-brand|create-brand|update-brand|delete-brand|import-brand|export-brand` on the
resource and `update-brand` on reorder, plus the storefront reads
`GET /api/v1/general/brands` and `GET /api/v1/general/brands/{slug}` (legacy `routes/api.php`
lines 72-73, middleware `api` + `throttle:public-api`).

Brands import/export (legacy lines 160-169) is K4, a separate ticket. The storefront
`GET /api/v1/general/brands-products` (legacy line 74) is products-only and landed with K6b
(deviation S3, lifted).

## Port log (legacy source → v2 target)

| Legacy source (`/tmp/catch`) | Lines | v2 target |
|---|---|---|
| `packages/marvel/src/Rest/Routes.php` | 170-171 | `Modules/Catalog/routes/api.php` |
| `routes/api.php` | 72-73 | `Modules/Catalog/routes/api.php` |
| `packages/marvel/src/Http/Controllers/BrandController.php` | 17-141 | `Modules/Catalog/app/Http/Controllers/BrandController.php` |
| `app/Http/Controllers/Api/General/BrandController.php` | 15-66 | `Modules/Catalog/app/Http/Controllers/General/BrandController.php` |
| `packages/marvel/src/Database/Repositories/BrandRepository.php` | 14-125 | `Modules/Catalog/app/Repositories/BrandRepository.php` |
| `packages/marvel/src/Database/Models/Brand.php` | 16-72 | `Modules/Catalog/app/Models/Brand.php` |
| `app/Services/General/BrandService.php` | 8-49 | `Modules/Catalog/app/Services/BrandService.php` |
| `packages/marvel/src/Helpers/helpers.php` (`globalSlugify`) | 37-63 | `Modules/Catalog/app/Support/Slug.php` |
| `packages/marvel/src/Http/Requests/BrandCreateRequest.php` | 10-45 | `Modules/Catalog/app/Http/Requests/BrandCreateRequest.php` |
| `packages/marvel/src/Http/Requests/BrandUpdateRequest.php` | 10-46 | `Modules/Catalog/app/Http/Requests/BrandUpdateRequest.php` |
| `packages/marvel/src/Http/Requests/BrandsReorderRequest.php` | 9-27 | `Modules/Catalog/app/Http/Requests/BrandsReorderRequest.php` |
| `packages/marvel/src/Http/Resources/BrandResource.php` | 7-42 | `Modules/Catalog/app/Http/Resources/BrandResource.php` |
| `app/Http/Resources/Brand/BrandResource.php` | 9-27 | `Modules/Catalog/app/Http/Resources/General/BrandResource.php` |
| `packages/marvel/database/migrations/2026_05_09_000001_create_brands_table.php` | full | `Modules/Catalog/database/migrations/2026_12_03_000001_create_brands_table.php` |
| `config/filesystems.php` (`brands` disk) | 98-103 | `config/filesystems.php` |

The legacy `brand_product` migration (2026_05_09_000002) was not ported by K1; it arrived with
the products tables in K6a and the relation in K6b (S2, lifted).

## Deviations (numbered, owner rule)

| # | Deviation | Legacy reference |
|---|---|---|
| S1 | The Prettus `BaseRepository` base class is not ported (ADR 0024). `BrandRepository` is a plain class that exposes `query()` and the two inherited helpers the legacy repository used (`create` → `Brand::query()->create`, `findOrFail`), and the controller asks for the query builder explicitly instead of calling model scopes on the repository. Behaviour of the routed methods is unchanged. | `Database/Repositories/BrandRepository.php` 14-47; `BaseRepository.php` |
| S2 | **Lifted by K6b (2026-12-04).** The `products` relation was stripped until K6: the `Brand::products()` belongsToMany, the `products` / `products.*` rules in the create and update requests, the `products()->sync()` calls in `saveBrand`/`updateBrand`, the `load('products')` calls in store/update/show, and the `products` block of the admin `BrandResource`. | `Brand.php` 56-62; `BrandCreateRequest.php` 37-38; `BrandUpdateRequest.php` 38-39; `BrandRepository.php` 58-61, 92-95; `BrandController.php` 82, 95, 97, 110; `BrandResource.php` 30-40 |
| S3 | **Lifted by K6b (2026-12-04).** The storefront products-through-brand path was not ported until K6: the route `GET /api/v1/general/brands-products`, `General\BrandController::getBrandsProductsByQtySet`, `BrandService::getBrandsProductsByQtySet`, the `HasChannelFilter` usage, the product pricing enrichment (`ProductService::enrichCollectionWithPricing`, `CurrencyService`), `BrandProductResource`, and the products eager-load inside `BrandService::getBrandBySlug`. The admin brand `update`/`store` responses therefore carry no `products` key, and `brands-products` answers 404 (the `{slug}` route catches the path). | `routes/api.php` 74; `Api/General/BrandController.php` 48-65; `BrandService.php` 38-74; `Resources/Brand/BrandResource.php` 22-24 |
| S4 | `spatie/eloquent-sortable` is installed in v2 (^5.0) rather than copied by hand, so `SortableTrait`, `ordered()` and `setNewOrder()` stay identical. This is an addition, not a strip, and is recorded in ADR 0042. | `composer.json` 36; `Brand.php` 8-9, 24-27; `BrandRepository.php` 119 |

## Pinned legacy quirks (each covered by a test)

- The admin index answers a hand-built 13-key envelope (`data`, `page`, `current_page`, `from`,
  `to`, `last_page`, `path`, `per_page`, `total`, `next_page_url`, `prev_page_url`,
  `last_page_url`, `first_page_url`) built from the paginated resource's `meta`/`links`.
- The list is ordered by the `order` column through `ordered()`, after any whitelisted
  `order`/`sortedBy` sort; `per_page` wins over `limit`; only `id`, `name`, `slug`, `status`,
  `created_at`, `updated_at` are accepted as `order`.
- `show` is gated on `view-brands` in the controller (not `view-brand`), while the route's
  OR-list also accepts `view-brand`.
- `show` accepts a numeric id or a slug, and only on `brands.show` does the name become an
  `{ar,en}` map.
- `store` answers 201; `update`/`destroy`/`reorder` answer 200; every failure inside
  `update`/`destroy`/`show` collapses to a 404 through `MarvelException(NOT_FOUND)`.
- `order` is assigned by the sortable trait on create, so a client-sent `order` is ignored.
- The model has no `status` cast, so the raw int is stored while the resources cast it to bool.
- Both images are required on create (`image-desktop`, `image-mobile`, max 2048, jpeg/png/jpg/
  gif/svg/webp) and optional on update, where a new upload replaces the collection.
- The storefront list flattens into a plain `data` list inside `apiResponse` (no wrapper, no
  links/meta) because a resource collection is passed as the response payload.
- `name.en` uniqueness is enforced through `UniqueTranslationRule`; the slug is derived from the
  English name through the legacy `globalSlugify` (random 3-char suffix on a collision).

## Tests

`tests/Feature/Catalog/BrandRoutesTest.php` — 28 tests / 92 assertions: the 401 matrix, the
per-route permission matrix, the index envelope and its filters, store (201, media, slug,
validation, unique translation), show by id and slug with the name map, 404s, update with slug
regeneration, soft delete, reorder, and the two storefront reads plus the missing
`brands-products` route.

The Catalog module is added to the Accounts parity gate's exclusion list
(`tests/Feature/Parity/RouteParityTest.php`) the same way Geo, Currency and Shipping are.
