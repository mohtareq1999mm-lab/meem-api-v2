# G3: Cities (5 routes)

Status: implemented.

## What

`apiResource('cities')` (5 routes) under `/api/v1` inside the legacy admin group (`auth:sanctum`, `throttle:admin`, `lang`). This closes the geo surface; the remaining module 2 tickets are the currency side and the G4 parity gate.

## Legacy sources read (read 2026-12-03)

| Legacy | Lines | New file |
|---|---|---|
| `packages/marvel/src/Http/Controllers/CityController.php` | 1-100 | `Modules/Geo/app/Http/Controllers/CityController.php` |
| `packages/marvel/src/Database/Repositories/CityRepository.php` | 1-90 | `Modules/Geo/app/Repositories/CityRepository.php` |
| `packages/marvel/src/Http/Requests/CityStoreRequest.php` | 1-27 | `Modules/Geo/app/Http/Requests/CityStoreRequest.php` |
| `packages/marvel/src/Http/Requests/CityUpdateRequest.php` | 1-28 | `Modules/Geo/app/Http/Requests/CityUpdateRequest.php` |
| `packages/marvel/src/Rest/Routes.php` | 234-235 | `Modules/Geo/routes/api.php` |

`CityResource` and the `City` model / `cities` migration shipped with G1, because the country and governorate payloads need them.

## Deviations

- S6: OpenAPI docblocks (`@OA\Tag`) dropped, as with the other geo controllers; v2 carries no swagger package.

## Legacy quirks pinned by tests

- The cities list reads `?per_page=` (the governorates list reads `?limit=`; the two lists disagree in legacy and still do here).
- `status` is validated on store (`in:1,0`) but the `cities` table has no status column and `City::$fillable` omits it, so the value is silently dropped.
- `CityRepository::paginate()` eager-loads `governorate`, but `CityResource` never outputs it, so the payload carries no governorate object.
- 404s use the generic `NOT_FOUND` notice.
- The repository re-checks the governorate (`Governorate not found.`) after the request already validated `exists:governorates,id`; the request wins, so the guard is unreachable through HTTP.
- `cities` has no `status` filter on index: only `search` and `governorate_id` narrow the list.

## Tests

`tests/Feature/Geo/CityRoutesTest.php`: 22 tests / 78 assertions. 401 per route, 403 per permission, list order and `per_page`, governorate filter, bilingual search, store + the dropped-status pin, validation matrix, duplicate translation names, show map + 404, update with unique ignore, delete + 404, cache flush.

Line-by-line check: controller, repository and requests transformed from the legacy files (namespaces, imports, permission enum alias) and diffed after Pint; only those lines differ.
