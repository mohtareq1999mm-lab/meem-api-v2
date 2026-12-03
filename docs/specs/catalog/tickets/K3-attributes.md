# K3: Attributes (5 routes)

## What

`GET/POST /attributes` and `GET/PUT/DELETE /attributes/{attribute}` — legacy
`packages/marvel/src/Rest/Routes.php` line 204. The `attribute-values` resource is commented out
in the legacy file (line 205) and stays out.

## Legacy sources (to be read at port time)

| Legacy source (`/tmp/catch`) | Lines | v2 target |
|---|---|---|
| `packages/marvel/src/Rest/Routes.php` | 204 | `Modules/Catalog/routes/api.php` |
| `packages/marvel/src/Http/Controllers/AttributeController.php` | 1-221 | `Modules/Catalog/app/Http/Controllers/AttributeController.php` |
| `packages/marvel/src/Database/Repositories/AttributeRepository.php` | full | `Modules/Catalog/app/Repositories/` |
| `packages/marvel/src/Database/Repositories/AttributeValueRepository.php` | full | same |
| `packages/marvel/src/Database/Models/{Attribute,AttributeValue,AttributeProduct}.php` | full | `Modules/Catalog/app/Models/` |
| `packages/marvel/src/Http/Requests/{AttributeCreateRequest,AttributeUpdateRequest,AttributeRequest,AttributeValueRequest}.php` | full | `Modules/Catalog/app/Http/Requests/` |
| `packages/marvel/src/Http/Resources/{AttributeResource,AttributeValueResource}.php` | full | `Modules/Catalog/app/Http/Resources/` |
| `packages/marvel/database/migrations/2026_07_19_000001_add_unique_constraints_to_attributes.php` | full | `Modules/Catalog/database/migrations/` |
| attribute tables in `packages/marvel/database/migrations/2020_06_02_051901_create_marvel_tables.php` | attribute section | same |

## Tests

`tests/Feature/Catalog/AttributeRoutesTest.php`: 401 matrix, per-route 403 matrix, index shape,
store/update validation (including the attribute values payload), show/update/destroy 404s.
