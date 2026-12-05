# K8: Tags (admin apiResource, storefront list and show)

Closes #105. Module: `Modules/Catalog` (model and tables already live in `Modules/Product`).

## Routes ported (7)

Admin (`auth:sanctum` + `throttle:admin` + `lang`, prefix `v1`), legacy `Rest/Routes.php` line 347: `apiResource tags` (index, store, show, update, destroy). Permissions: index and show `view-tags`, store `create-tags`, update `update-tags`, destroy `delete-tags`.
Storefront (`api` + `throttle:public-api`, `v1/general`), `routes/api.php` lines 84-85: `GET tags`, `GET tags/{slug}`.
(Update answers both PUT and PATCH, as apiResource does.)

## Port log

| v2 | Legacy |
| --- | --- |
| `Http/Controllers/TagController.php` | `packages/marvel/src/Http/Controllers/TagController.php` |
| `Http/Controllers/General/TagController.php` | `app/Http/Controllers/Api/General/TagController.php` |
| `Repositories/TagRepository.php` | `packages/marvel/src/Database/Repositories/TagRepository.php` |
| `Http/Requests/TagCreateRequest.php`, `TagUpdateRequest.php` | same names in `packages/marvel/src/Http/Requests/` |
| `Http/Resources/TagResource.php` | `packages/marvel/src/Http/Resources/TagResource.php` |
| `config/filesystems.php` disk `tags` | legacy `tags` media disk |
| `Modules/Product` `Tag` model, `tags` and `product_tag` tables | already ported with the Product module |

## Deviations

1. Repository is a plain class (ADR 0024), as for brands.
2. The legacy `try/catch (MarvelException)` blocks in store, update and destroy never fire (nothing inside throws that type), so they are dropped. Missing ids still reach the global handler as 404 exactly as before. `show` keeps its NOT_FOUND rethrow.
3. Prettus `RequestCriteria` (the `search`, `orderBy` query params) is not reproduced on the admin index, as noted in M4 S2; the controller queries the model directly and never applied it.

## Pinned legacy quirks

- `image` and `icon` both return the first media URL of the one `tags` collection.
- The `tags` table has no `icon` or `image` column (legacy migration). Update with an `image` or `icon` key puts that key into `$tag->update()` and the legacy code fails at the database; store only persists name and slug and attaches media. v2 keeps the same table and the same code path. Flagged for the final report as a legacy defect left as is.
- Admin `show` reads `$this->name` (the `routeIs('tags.show')` branch), which HasTranslations resolves to a string, so unlike brands it does not return the raw map.
- The storefront list serializes as a flat `data` list (a resource collection passed to `apiResponse`), as brands do.
- Admin index `limit` is unclamped (default 15). Storefront `limit` is clamped 1..100, `order` must be `asc` or `desc` (422 otherwise), default `desc` by id.
- Storefront show answers 404 through `apiResponse(NOT_FOUND)`.

## Verification

`tests/Feature/Catalog/TagRoutesTest.php`.
