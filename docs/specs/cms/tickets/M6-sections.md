# M6: Sections, section types and their settings (admin)

Closes #100. Module: `Modules/Cms`. Admin only (`auth:sanctum` + `throttle:admin` + `lang`, prefix `v1`), legacy `packages/marvel/src/Rest/Routes.php` lines 368-374.

## Routes ported

- `PUT sections/reorder`, `GET sections/types`, `PATCH sections/{section}/toggle-active`, `apiResource sections` (7 total with the resource)
- `apiResource section-types` except update/store/destroy (index, show)
- `POST|PUT|PATCH section-types/{type}/settings`, `GET section-types/{type}/settings`

## Port log

| v2 | Legacy |
| --- | --- |
| `Models/Section.php`, `SectionType.php`, `SectionTypeSetting.php`, `ContentPage.php` | `packages/marvel/src/Database/Models/` same names |
| `Http/Controllers/SectionController.php`, `SectionTypeController.php` | `packages/marvel/src/Http/Controllers/` same names |
| `Http/Requests/{Store,Update}Section{,Type}Request.php` | `packages/marvel/src/Http/Requests/` same names |
| `Services/SectionTypeService.php` | `app/Services/General/SectionTypeService.php` |
| `Http/Resources/SectionResource.php` | `app/Http/Resources/Pages/SectionResource.php` |
| `Observers/Section*Observer.php` | `app/Observers/Section*Observer.php` |
| migrations 000007-000010 | content_pages 2026_06_01_124741, sections 2026_06_01_135945, section_types / section_type_settings 2026_06_17_000009/10 |

## Deviations

1. **S1: migrations squashed.** The legacy follow-up migrations that dropped `sections.type` unique and the `section_settings` table are not replayed; the final schema is created directly.
2. **S2: ContentPage model and table land here**, not in M5, because sections foreign-key into it and `store` attaches the new section to the first page. The content-pages routes stay in M5.
3. **S3: hero section type** is registered at runtime by `SectionTypeService::ensureHeroTypeExists()` (as legacy does), closing the item owed from M3.

## Pinned legacy quirks

- `store` returns 200, attaches to the first content page, default endpoint `general/{type}`.
- Hero store defaults the title to Hero / هيرو.
- `with_product` restricts `setting.back` to `slug`; on update the fallback to the stored attribute is always false.
- Resource title is null when `title_visible` is false; endpoint is rebuilt from back settings.
- Settings update replaces all rows, flushes the content-pages cache tag.
- Section-type store/update/destroy are not routed in legacy (dead controller code, ported as is).

## Verification

`tests/Feature/Cms/SectionRoutesTest.php`.
