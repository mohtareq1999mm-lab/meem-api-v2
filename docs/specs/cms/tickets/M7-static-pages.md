# M7: Static pages (admin + storefront)

Closes #101. Module: `Modules/Cms`.

## Routes ported (9)

Admin (`auth:sanctum` + `throttle:admin` + `lang`, prefix `v1`), legacy `Rest/Routes.php` lines 376-384: `GET static-pages`, `GET|PUT static-pages/{slug}`, `POST static-pages/{slug}/sections`, `PATCH static-pages/{slug}/sections/reorder`, `PUT|DELETE static-pages/{slug}/sections/{static_section}`.
Storefront, legacy `routes/api.php` lines 96-100: `GET static-pages`, `GET static-pages/{slug}`.

## Port log

| v2 | Legacy |
| --- | --- |
| `Models/StaticPage.php`, `StaticSection.php` | `packages/marvel/src/Database/Models/` same names |
| `Enums/StaticPageIdentifier.php`, `StaticSectionType.php` | `packages/marvel/src/Enums/` same names |
| `Services/StaticPageService.php` | `app/Services/General/StaticPageService.php` |
| `Http/Controllers/StaticPageController.php`, `General/StaticPageController.php` | `packages/marvel/src/Http/Controllers/StaticPageController.php`, `app/Http/Controllers/Api/General/StaticPageController.php` |
| `Http/Requests/*Static*Request.php` | same-named legacy requests |
| `Http/Resources/StaticPageResource.php`, `StaticSectionResource.php` | `app/Http/Resources/StaticPage/` |
| `Observers/StaticPageObserver.php`, `StaticSectionObserver.php` | `app/Observers/` |
| `database/seeders/StaticPageSeeder.php` (called from DatabaseSeeder) | `database/seeders/StaticPageSeeder.php` |
| `static-pages` filesystem disk | `config/filesystems.php` lines 134-139 |
| migrations 000011, 000012 | 2026_08_18_000001/2, with 2026_09_14_000001 squashed in |

## Deviations

1. **S1: migrations squashed**; the type/config/is_active backfill is not needed on a fresh schema.
2. **S2: thumb conversion call order** changed (same as Hero S5), same 368x232 conversion.
3. **S3: dead code dropped for PHPStan.** The update guard `!empty($data) || array_key_exists(...)` is reduced to `!empty($data)` (the extra terms could never be true when `$data` is empty), and the empty trailing `elseif` branch in `updateSection` media handling is removed. Behavior identical.
4. Controllers extend `CoreController` (v2 base providing `middleware()`).

## Pinned legacy quirks

- Pages are fixed (about-us, terms-and-conditions, privacy-policy); no create or delete route.
- Section store answers 200; text sections require `content`, media types require `media`, `remove_media` is prohibited on create; `content` must be a locale-keyed object.
- A section owned by another page answers 404 on update, delete and reorder.
- Update to a media type without media (and none existing) raises a validation error.
- Storefront: active pages with active sections ordered by `order`, cached per URL under the static_pages tag.

## Verification

`tests/Feature/Cms/StaticPageRoutesTest.php`.
