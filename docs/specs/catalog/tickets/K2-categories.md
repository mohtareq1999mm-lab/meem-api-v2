# K2: Categories (9 routes)

## What

5 CRUD routes (`GET/POST /categories`, `GET/PUT/DELETE /categories/{category}`), the feature
toggle `PUT /categories/feature`, and the bulk-delete trio `POST /categories/bulk-delete`,
`GET /categories/bulk-delete/{id}`, `POST /categories/bulk-delete/{id}/cancel` — legacy
`packages/marvel/src/Rest/Routes.php` lines 197, 184 and 194-196.

Categories import/export (lines 185-193) is K5, a separate ticket.

## Legacy sources (to be read at port time)

| Legacy source (`/tmp/catch`) | Lines | v2 target |
|---|---|---|
| `packages/marvel/src/Rest/Routes.php` | 184, 194-197 | `Modules/Catalog/routes/api.php` |
| `packages/marvel/src/Http/Controllers/CategoryController.php` | 1-315 | `Modules/Catalog/app/Http/Controllers/CategoryController.php` |
| `packages/marvel/src/Database/Repositories/CategoryRepository.php` | full | `Modules/Catalog/app/Repositories/CategoryRepository.php` |
| `packages/marvel/src/Database/Models/Category.php` | full | `Modules/Catalog/app/Models/Category.php` |
| `app/Services/General/CategoryHierarchyService.php` | full | `app/Services/General/CategoryHierarchyService.php` (legacy service, ported as-is) |
| `app/Services/General/CategoryService.php` | full | same, if the controller uses it |
| `packages/marvel/src/Http/Requests/{CategoryCreateRequest,CategoryUpdateRequest,CategoryFeatureToggleRequest,BulkDeleteCategoriesRequest}.php` | full | `Modules/Catalog/app/Http/Requests/` |
| `packages/marvel/src/Http/Resources/{CategoryResource,CategoryCollection,ChildrenCategoryResource}.php` | full | `Modules/Catalog/app/Http/Resources/` |
| `packages/marvel/src/Jobs/BulkDeleteCategoriesJob.php` | full | `Modules/Catalog/app/Jobs/` |
| `packages/marvel/database/migrations/2020_06_02_051901_create_marvel_tables.php` | 261 (categories table) | `Modules/Catalog/database/migrations/` (only the categories part) |
| `packages/marvel/database/migrations/2026_05_18_000001_add_level_to_categories_table.php` | full | same |
| `packages/marvel/database/migrations/2026_07_18_000002_add_unique_constraint_to_category_product.php` | full | same |
| `packages/marvel/database/migrations/2026_11_09_000001_add_active_nav_to_categories_table.php` | full | same |

## Public reads

`GET /api/v1/general/categories` and `GET /api/v1/general/categories/{slug}` (legacy
`routes/api.php` lines 69-70) ship with K2.

## Open items to confirm while porting

- The bulk-delete trio uses the `Import` model as a job tracker; if that model carries
  file-import columns the module does not otherwise need, port only the tracking surface and
  record the deviation.
- `CategoryShop` (shops pivot) is out of scope per the owner's rule; anything in the routed
  path that reads it is stripped and recorded.

## Tests

`tests/Feature/Catalog/CategoryRoutesTest.php`: 401 matrix, per-route 403 matrix, index tree
shape, store/update validation, feature toggle, the bulk-delete trio (queued job, status,
cancel), show/update/destroy 404s, public reads.
