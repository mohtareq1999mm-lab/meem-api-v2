# K1: Brands (6 routes)

## What

5 CRUD routes (`GET/POST /brands`, `GET/PUT/DELETE /brands/{brand}`) and `PUT /brands/reorder`,
from legacy `packages/marvel/src/Rest/Routes.php` lines 171 and 170, under the admin group
(`auth:sanctum`, `throttle:admin`, `lang`), permissions
`view-brands|view-brand|create-brand|update-brand|delete-brand|import-brand|export-brand` on the
resource and `update-brand` on reorder.

Brands import/export (legacy lines 160-169) is K4, a separate ticket.

## Legacy sources (to be read at port time)

| Legacy source (`/tmp/catch`) | Lines | v2 target |
|---|---|---|
| `packages/marvel/src/Rest/Routes.php` | 170-171 | `Modules/Catalog/routes/api.php` |
| `packages/marvel/src/Http/Controllers/BrandController.php` | 1-141 | `Modules/Catalog/app/Http/Controllers/BrandController.php` |
| `packages/marvel/src/Database/Repositories/BrandRepository.php` | full | `Modules/Catalog/app/Repositories/BrandRepository.php` |
| `packages/marvel/src/Database/Models/Brand.php` | full | `Modules/Catalog/app/Models/Brand.php` |
| `packages/marvel/src/Http/Requests/BrandCreateRequest.php` | full | `Modules/Catalog/app/Http/Requests/` |
| `packages/marvel/src/Http/Requests/BrandUpdateRequest.php` | full | same |
| `packages/marvel/src/Http/Requests/BrandsReorderRequest.php` | full | same |
| `packages/marvel/src/Http/Resources/BrandResource.php` | full | `Modules/Catalog/app/Http/Resources/` |
| `packages/marvel/database/migrations/2026_05_09_000001_create_brands_table.php` | full | `Modules/Catalog/database/migrations/` |
| `packages/marvel/database/migrations/2026_05_09_000002_create_brand_product_table.php` | full | same |

## Public reads

`GET /api/v1/general/brands` and `GET /api/v1/general/brands/{slug}` (legacy `routes/api.php`
lines 72-73) and `GET /api/v1/general/brands-products` (line 74) belong to the same controller.
They are part of K1 because the controller and repository are the same files; the storefront
group middleware (`api`, `throttle:public-api`) is kept as legacy has it.

## Open items to confirm while porting

- Whether `BrandResource` renders products (which would need the products table) or only its own fields and media.
- Whether `BrandRepository` touches `Product` at all; if it does, that part is stripped and recorded as a deviation under the owner's rule.

## Tests

`tests/Feature/Catalog/BrandRoutesTest.php`: 401 matrix, per-route 403 permission matrix,
index/list shape, store/update validation, show/update/destroy with 404s, reorder, and the
public read routes.
