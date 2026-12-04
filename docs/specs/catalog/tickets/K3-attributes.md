# K3: Attributes (5 admin routes)

Status: done (2026-12-04).

## What

`apiResource('attributes')` — 5 routes (`GET/POST /attributes`, `GET/PUT/DELETE /attributes/{attribute}`)
from legacy `packages/marvel/src/Rest/Routes.php` line 204, under the admin group
(`auth:sanctum`, `throttle:admin`, `lang`), permissions
`view-attributes|create-attribute|update-attribute|delete-attribute`, with the controller gating
`index`/`show` on `view-attributes`, `store` on `create-attribute`, `update` on `update-attribute`
and `destroy` on `delete-attribute`.

The commented-out `attribute-values` resource (legacy line 205) is not routed there and is not
ported here. `exportAttributes`/`importAttributes` (legacy controller lines 134-220) are not
registered in either route file and are not ported.

## Port log (legacy source → v2 target)

| Legacy source (`/tmp/catch`) | Lines | v2 target |
|---|---|---|
| `packages/marvel/src/Rest/Routes.php` | 204 | `Modules/Catalog/routes/api.php` |
| `packages/marvel/src/Http/Controllers/AttributeController.php` | 20-132 | `Modules/Catalog/app/Http/Controllers/AttributeController.php` |
| `packages/marvel/src/Database/Repositories/AttributeRepository.php` | 18-109 | `Modules/Catalog/app/Repositories/AttributeRepository.php` |
| `packages/marvel/src/Database/Models/Attribute.php` | 11-47 | `Modules/Catalog/app/Models/Attribute.php` |
| `packages/marvel/src/Database/Models/AttributeValue.php` | 11-51 | `Modules/Catalog/app/Models/AttributeValue.php` |
| `packages/marvel/src/Http/Requests/AttributeCreateRequest.php` | 11-56 | `Modules/Catalog/app/Http/Requests/AttributeCreateRequest.php` |
| `packages/marvel/src/Http/Requests/AttributeUpdateRequest.php` | 13-112 | `Modules/Catalog/app/Http/Requests/AttributeUpdateRequest.php` |
| `packages/marvel/src/Http/Resources/AttributeResource.php` | 7-28 | `Modules/Catalog/app/Http/Resources/AttributeResource.php` |
| `packages/marvel/src/Http/Resources/AttributeValueResource.php` | 7-55 | `Modules/Catalog/app/Http/Resources/AttributeValueResource.php` |
| `packages/marvel/database/migrations/2020_06_02_051901_create_marvel_tables.php` (attributes + attribute_values blocks) | table blocks | `Modules/Catalog/database/migrations/2026_12_03_000003_create_attributes_tables.php` |

## Deviations (numbered, owner rule)

| # | Deviation | Legacy reference |
|---|---|---|
| S4 | The Prettus `BaseRepository` base class is not ported (ADR 0024). `AttributeRepository` is a plain class exposing `query()` and `findOrFail()`, as in K1 and K2. | `Database/Repositories/AttributeRepository.php` 18-46 |
| S7 | **Lifted by K6b (2026-12-04).** The `AttributeValue::productVariants()` belongsToMany through `attribute_product` was stripped until K6, and with it the `attribute_product` table. Nothing on the routed path reads it. | `Database/Models/AttributeValue.php` 44-50 |
| S8 | `cviebrock/eloquent-sluggable` is installed in v2 (`^13.0`) rather than hand-written, so both models keep their exact legacy slug behaviour. This is an addition, not a strip; recorded in ADR 0043. | `packages/marvel/composer.json` 21; `Attribute.php` 13, 25-33; `AttributeValue.php` 14, 22-38 |

## Pinned legacy quirks (each covered by a test)

- The admin index answers the same hand-built 13-key envelope as brands and categories, loads
  `values` twice (`with('values')` before and after the order clause, exactly as legacy), and
  uses `limit` only — there is no `per_page` and no 100 cap here.
- On `attributes.index` the name is the locale string; everywhere else (and on the value
  resources outside `attribute-values.index`) it is the `{ar,en}` map.
- `store` answers 201 and `update`/`destroy` answer 200.
- The attribute slug always comes from the repository's `makeSlug` (the legacy `globalSlugify`
  port), so a duplicate slug gets 3 random characters, not the package's numeric suffix; the
  model's own `sluggable()` only matters when a slug is absent.
- `updateAttribute` always rewrites the slug, matches incoming values by `Str::slug()` of the
  English value, creates the missing ones and deletes every existing value whose slug is not in
  the payload.
- Attribute values cascade-delete with their attribute (foreign key `onDelete('cascade')`), and
  `attributes`/`attribute_values` have no soft deletes.
- `name.en`/`name.ar` uniqueness is enforced per locale through `UniqueTranslationRule`.

## Tests

`tests/Feature/Catalog/AttributeRoutesTest.php` — 18 tests / 53 assertions: the 401 matrix, the
per-route permission matrix, the index envelope with values, the `order` whitelist, store (201,
slug, values with their own slugs), validation, duplicate-name rejection, show by id and slug with
the name map, 404s, update with slug regeneration and the values sync (keep/add/delete), and
destroy with the value cascade.
