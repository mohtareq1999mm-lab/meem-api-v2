# M2: Sliders (admin + storefront)

Closes #96. Module: `Modules/Cms`.

## Routes ported (9)

Admin (`auth:sanctum` + `throttle:admin` + `lang`, prefix `v1`), legacy `packages/marvel/src/Rest/Routes.php` lines 173-176:

- `PATCH /v1/sliders/change-status` (`permission:update-slider`)
- `PUT   /v1/sliders/reorder` (`permission:update-slider`)
- `apiResource /v1/sliders` (index, store, show, update, destroy; `permission:view-slider|create-slider|update-slider|delete-slider`, plus per-action permissions in the controller as legacy)

Storefront (`api` + `throttle:public-api`, prefix `v1/general`), legacy `routes/api.php` lines 79-80:

- `GET /v1/general/sliders` (a `slug` query delegates to the slug lookup)
- `GET /v1/general/sliders/{slug}`

## Port log

| v2 | Legacy |
| --- | --- |
| `Models/Slider.php` | `packages/marvel/src/Database/Models/Slider.php` 16-63 |
| `Repositories/SliderRepository.php` | `packages/marvel/src/Database/Repositories/SliderRepository.php` 12-117 |
| `Http/Controllers/SliderController.php` | `packages/marvel/src/Http/Controllers/SliderController.php` 15-138 |
| `Http/Controllers/General/SliderController.php` | `app/Http/Controllers/Api/General/SliderController.php` 13-41 |
| `Services/SliderService.php` | `app/Services/General/SliderService.php` 8-48 |
| `Http/Requests/SliderCreateRequest.php`, `SliderUpdateRequest.php` | same-named legacy requests |
| `Http/Resources/SliderResource.php`, `General/SliderResource.php` | `packages/marvel/src/Http/Resources/SliderResource.php`, `app/Http/Resources/Slider/SliderResource.php` |
| migrations `..._create_sliders_table`, `..._create_slider_product_table` | sliders block of `2020_06_02_051901_create_marvel_tables.php` (96-104); `2026_06_17_000003_create_slider_product_table.php` |
| `config/filesystems.php` `sliders` disk | legacy `config/filesystems.php` 86-91 |

## Deviations

1. **S1: Prettus repository base not ported** (ADR 0024). Plain class; `create` is `Slider::create`, reorder is `Slider::setNewOrder`.
2. **S2: `changeStatus` return type.** Legacy returned a nullable result then null-checked it in the controller; `findOrFail` makes null unreachable, so v2 returns a non-null `Slider` and the dead 500 branch is dropped. Behavior is unchanged (a missing id still fails validation with 422 first).
3. **S3: create request imports the real `CodeZero\UniqueTranslation\UniqueTranslationRule`.** The legacy create request imports `CodeZero\UniqueTranslationRule`, which does not exist and would fatal if that rule ran. The update request already uses the real class. Intent preserved.
4. **S4: update request ignore id** uses `$this->route('slider')`; legacy used `$this->slider`, which resolves to the same route parameter.

## Pinned legacy quirks

- Admin index: `per_page` wins over `limit` (default 15); `order` is whitelisted to id/title/slug/order/status/created_at/updated_at, otherwise sortable order; `sortedBy` only honors `desc`.
- Admin index title is the localized string; show/store/update titles are the full translation map (resource checks `routeIs('sliders.index')`).
- Storefront: `limit` is not clamped (banners clamp to 1-100); slug lookup is exact; the slug lookup loads only active, channel-filtered products with pricing.
- Media: collection `sliders-desktop`/`sliders-mobile`, with fallback to legacy `slider-image-*` collections in the admin resource.
- Create returns 200 (not 201).

## Verification

`tests/Feature/Cms/SliderRoutesTest.php`: auth, permission gates for all 7 admin routes, envelope, filters, CRUD, validation, change-status, reorder, storefront filters and slug lookup.
