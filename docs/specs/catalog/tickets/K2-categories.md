# K2: Categories (6 admin routes + 2 storefront routes)

Status: CRUD + feature toggle done (2026-12-03); the bulk-delete trio is a separate decision
(see "Not in this ticket").

## What

5 CRUD routes (`GET/POST /categories`, `GET/PUT/DELETE /categories/{category}`) and
`PUT /categories/feature`, from legacy `packages/marvel/src/Rest/Routes.php` lines 197 and 184,
under the admin group (`auth:sanctum`, `throttle:admin`, `lang`), permissions
`view-categories|view-category|create-category|update-category|delete-category` on the resource
and `update-category` on the feature toggle, plus the storefront reads
`GET /api/v1/general/categories` and `GET /api/v1/general/categories/{slug}` (legacy
`routes/api.php` lines 69-70, middleware `api` + `throttle:public-api`).

## Port log (legacy source → v2 target)

| Legacy source (`/tmp/catch`) | Lines | v2 target |
|---|---|---|
| `packages/marvel/src/Rest/Routes.php` | 184, 197 | `Modules/Catalog/routes/api.php` |
| `routes/api.php` | 69-70 | `Modules/Catalog/routes/api.php` |
| `packages/marvel/src/Http/Controllers/CategoryController.php` | 29-221 | `Modules/Catalog/app/Http/Controllers/CategoryController.php` |
| `app/Http/Controllers/Api/General/CategoryController.php` | 15-47 | `Modules/Catalog/app/Http/Controllers/General/CategoryController.php` |
| `packages/marvel/src/Database/Repositories/CategoryRepository.php` | 17-124 | `Modules/Catalog/app/Repositories/CategoryRepository.php` |
| `packages/marvel/src/Database/Models/Category.php` | 16-111 | `Modules/Catalog/app/Models/Category.php` |
| `app/Services/General/CategoryHierarchyService.php` | 8-158 | `Modules/Catalog/app/Services/CategoryHierarchyService.php` |
| `app/Services/General/CategoryService.php` | 11-108 | `Modules/Catalog/app/Services/CategoryService.php` |
| `packages/marvel/src/Http/Requests/CategoryCreateRequest.php` | 12-64 | `Modules/Catalog/app/Http/Requests/CategoryCreateRequest.php` |
| `packages/marvel/src/Http/Requests/CategoryUpdateRequest.php` | 13-84 | `Modules/Catalog/app/Http/Requests/CategoryUpdateRequest.php` |
| `packages/marvel/src/Http/Requests/CategoryFeatureToggleRequest.php` | 11-29 | `Modules/Catalog/app/Http/Requests/CategoryFeatureToggleRequest.php` |
| `packages/marvel/src/Http/Resources/CategoryResource.php` | 8-59 | `Modules/Catalog/app/Http/Resources/CategoryResource.php` |
| `packages/marvel/src/Http/Resources/ChildrenCategoryResource.php` | 7-28 | `Modules/Catalog/app/Http/Resources/ChildrenCategoryResource.php` |
| `app/Http/Resources/Category/CategoryHomeResource.php` | 8-31 | `Modules/Catalog/app/Http/Resources/General/CategoryHomeResource.php` |
| `app/Http/Resources/Category/CategoryWithChildResource.php` | 9-38 | `Modules/Catalog/app/Http/Resources/General/CategoryWithChildResource.php` |
| `packages/marvel/database/migrations/2020_06_02_051901_create_marvel_tables.php` (categories block) | table block | `Modules/Catalog/database/migrations/2026_12_03_000002_create_categories_table.php` |
| `packages/marvel/database/migrations/2026_05_18_000001_add_level_to_categories_table.php` | full | folded into the same migration |
| `database/migrations/2026_11_09_000001_add_active_nav_to_categories_table.php` | full | folded into the same migration |
| `config/filesystems.php` (`categories` disk) | — | `config/filesystems.php` |

## Deviations (numbered, owner rule)

| # | Deviation | Legacy reference |
|---|---|---|
| S4 | The Prettus `BaseRepository` base class is not ported (ADR 0024). `CategoryRepository` is a plain class exposing `query()` and `findOrFail()`, as in K1. | `Database/Repositories/CategoryRepository.php` 17-53 |
| S5 | **Lifted by K6b (2026-12-04).** Products were stripped until K6: the `Category::products()` belongsToMany, the `products` / `products.*` request rules, the `products()->sync()` calls, `withCount('products')` in the admin index/show and in `CategoryHierarchyService`, the `with('products')` loads, the products block in `CategoryResource`, the `products()->count()` fallback in `ChildrenCategoryResource`, the `withCount('products')` + products eager-load + pricing enrichment in `CategoryService`, `ProductMiniResource` in the storefront `CategoryWithChildResource`, and `products_count` as an accepted `order` key on the admin index (it would sort on a count that is no longer computed). `products_count` still renders as `0` in the admin payloads and is omitted from the storefront ones, exactly where legacy's `whenCounted` would omit it. | `Category.php` 89-95; `CategoryCreateRequest.php` 56-57; `CategoryUpdateRequest.php` 72-73; `CategoryRepository.php` 64-66, 112-114; `CategoryController.php` 64, 156; `CategoryHierarchyService.php` 105, 141; `CategoryResource.php` 38, 46-56; `ChildrenCategoryResource.php` 22; `CategoryService.php` 25, 61-70; `CategoryWithChildResource.php` 34-36 |
| S6 | Resolved in K2b (`K2b-bulk-delete.md`, ADR 0043): the bulk-delete trio (`POST /categories/bulk-delete`, `GET /categories/bulk-delete/{id}`, `POST /categories/bulk-delete/{id}/cancel`) is not ported in this ticket. It needs the file-operation layer v2 does not have (an `imports` table and `Import` model, `FileOperationType`/`ImportStatus`, `OperationHeartbeat`, `BulkDeleteCategoriesJob`, `FileOperationEvent` + `BroadcastsFileOperationProgress`), which every import/export ticket ahead also needs. Sequencing answer pending; if it comes back as "inside K2", it lands as a follow-up on this ticket. | `CategoryController.php` 223-314; `Jobs/BulkDeleteCategoriesJob.php`; `Database/Models/Import.php`; `app/Support/OperationHeartbeat.php`; `app/Events/FileOperationEvent.php` |

## Pinned legacy quirks (each covered by a test)

- The admin index answers the same hand-built 13-key envelope as brands, and `details` is
  omitted there (`mergeWhen(! routeIs('categories.index'))`).
- The index page size is capped at 100 and falls back to 15 for a non-positive value.
- `parent=1` means "roots only"; `parent_id=<id>` filters children; `parent_id=null` (the string)
  means roots; `level`, `status` and `active_nav` accept the numeric/string/bool spellings
  legacy accepts; `feature-category` filters `is_featured`.
- `store` answers 200 (not 201), `update`/`destroy`/feature toggle answer 200.
- A category's `level` is derived from its parent on every save (root = 1), and moving a
  category re-levels its descendants; a self-parent or a descendant-parent is rejected with a
  422 on `parent_id`.
- Deleting is a soft delete, so a parent with children deletes fine and the
  `CANNOT_DELETE_CATEGORY_WITH_ASSOCIATED_RESOURCES` branch only covers hard-delete paths.
- Only `categories.show` renders the name as an `{ar,en}` map; the admin group's `lang`
  middleware defaults the locale to `en`, while the storefront group (no `lang`) falls back to
  the app locale.
- The `retrieved` hook unwraps a slug stored as a translation map.
- `active_nav` is normalised from `1/true/on/yes` and `0/false/off/no` (and int 0/1) in both
  requests before validation.
- The storefront list flattens into a plain `data` list inside `apiResponse`; its
  `products_count` key is present since K6b restored the count (K2 S5).

## Tests

`tests/Feature/Catalog/CategoryRoutesTest.php` — 29 tests / 120 assertions: the 401 matrix, the
per-route permission matrix, the index envelope and its filters, the page-size cap, store (200,
media, level, child level, validation), show with parent and children, 404s, update with slug
regeneration, re-leveling on move, circular-parent rejection, soft delete of a parent, the
feature toggle both ways, and the two storefront reads.

## Not in this ticket

- Bulk-delete trio: see S6.
- Categories import/export (legacy `Rest/Routes.php` lines 185-193): K5.
