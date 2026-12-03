# G1: Geo module scaffold + countries (7 routes)

Status: implemented.

## What

`Modules/Geo` (new module) with the countries surface: `apiResource('countries')` (5 routes), `GET countries/{id}/governorates`, `POST countries/change-status`, under `/api/v1` inside the legacy admin group (`auth:sanctum`, `throttle:admin`, `lang`). The governorate and city tables, models and resources ship here too because the country payload and the cascade delete depend on them; their routes land in G2 and G3.

## Legacy sources read (read 2026-12-03)

| Legacy | Lines | New file |
|---|---|---|
| `packages/marvel/src/Http/Controllers/CountryController.php` | 1-104 | `Modules/Geo/app/Http/Controllers/CountryController.php` |
| `packages/marvel/src/Database/Repositories/CountryRepository.php` | 1-73 | `Modules/Geo/app/Repositories/CountryRepository.php` |
| `packages/marvel/src/Http/Requests/CountryStoreRequest.php` | 1-32 | `Modules/Geo/app/Http/Requests/CountryStoreRequest.php` |
| `packages/marvel/src/Http/Requests/CountryUpdateRequest.php` | 1-34 | `Modules/Geo/app/Http/Requests/CountryUpdateRequest.php` |
| `packages/marvel/src/Http/Requests/BulkStatusRequest.php` | 1-45 | `Modules/Geo/app/Http/Requests/BulkStatusRequest.php` |
| `packages/marvel/src/Http/Resources/CountryResource.php` | 1-22 | `Modules/Geo/app/Http/Resources/CountryResource.php` |
| `packages/marvel/src/Http/Resources/GovernorateResource.php` | 1-24 | `Modules/Geo/app/Http/Resources/GovernorateResource.php` |
| `packages/marvel/src/Http/Resources/CityResource.php` | 1-17 | `Modules/Geo/app/Http/Resources/CityResource.php` |
| `packages/marvel/src/Database/Models/Country.php` | 1-42 | `Modules/Geo/app/Models/Country.php` |
| `packages/marvel/src/Database/Models/Governorate.php` | 1-63 | `Modules/Geo/app/Models/Governorate.php` |
| `packages/marvel/src/Database/Models/City.php` | 1-30 | `Modules/Geo/app/Models/City.php` |
| `packages/marvel/database/migrations/2026_05_23_100001_create_countries_table.php` | 1-32 | `Modules/Geo/database/migrations/` (copied verbatim) |
| `packages/marvel/database/migrations/2026_05_23_100002_create_governorates_table.php` | 1-30 | same |
| `packages/marvel/database/migrations/2026_05_23_100003_create_cities_table.php` | 1-28 | same |
| `packages/marvel/src/Rest/Routes.php` | 223-226 | `Modules/Geo/routes/api.php` |
| `app/Traits/HasCache.php` | 1-122 | `app/Traits/HasCache.php` (copied verbatim) |
| `app/Enums/FrontendResource.php` | 1-38 | `app/Enums/FrontendResource.php` (copied verbatim) |

## Deviations

- S1: `GovernorateResource` keeps the legacy `shipping_price` key but without the `ShippingPriceResource` wrapper. That resource belongs to the not-yet-ported shipping prices module. Legacy output is unchanged while the relation is not loaded (a `MissingValue` key is dropped either way); the wrapper returns when shipping prices land.
- S2: `Governorate::shippingPrice()` is not declared yet for the same reason. Nothing in the geo surface loads it.
- S3: the Geo `RouteServiceProvider` registers routes without the `->name('api.')` group prefix that the other modules use, so route names are exactly the legacy ones (`countries.show`, ...). `CountryResource`, `GovernorateResource` and `CityResource` switch the `name` field shape on `request()->routeIs('countries.show')` and friends; a prefixed name would silently return the single-locale string on show.

## Legacy quirks pinned by tests

- `index` json-encodes the paginated resource collection straight into `apiResponse`, so the body is a flat `data` list with no `links`/`meta` envelope even though the repository paginates.
- Only `countries.show` returns the `{ar,en}` name map. Every other route, including `GET countries/{id}/governorates`, answers with the active-locale string.
- `status=0` is `(bool) '0'` = `false`, so the filter means "inactive", not "ignore the filter".
- `change-status` resolves its target table from the request path (`governorates`, `shipping-prices`, else `countries`), so `ids.*` validates against `countries` here.
- The cache tag `countries` is only flushed by controller writes. A row written behind the controller (seeder, another module) leaves the cached list in place until TTL (4h default).
- Cache keys carry a `|lang:<locale>` suffix, so an Arabic request never replays the English payload.

## Tests

`tests/Feature/Geo/CountryRoutesTest.php`: 33 tests / 122 assertions. 401 on every route without a token, 403 per route without its permission, index order/filter/search/per_page/locale, store + validation matrix + duplicate translation names, show/update/destroy 404s, governorate cascade on delete, `{id}/governorates`, bulk status + validation, and the cache pin (stale behind the controller, fresh after a controller write).

Also updated: `tests/Feature/Users/AddressRoutesTest.php` now validates `governorate_id` against the real table instead of a hand-made stand-in, and `tests/Feature/Parity/RouteParityTest.php` excludes module 2 routes from the module 1 gate (45 stays 45).

Line-by-line check: every ported file diffed against the legacy source after Pint; only namespaces, imports, `$this->middleware()` argument style and Pint formatting differ.
