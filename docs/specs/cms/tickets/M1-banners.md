# M1: Banners (admin + storefront)

Closes #95. Module: `Modules/Cms` (new; this ticket creates the skeleton, mirroring `Modules/Geo`).

## Routes ported (9)

Admin (group `auth:sanctum` + `throttle:admin` + `lang`, prefix `v1`), legacy `packages/marvel/src/Rest/Routes.php` lines 219-221:

- `PUT  /v1/banner/change-status` (`permission:update-banners`)
- `POST /v1/banner/reorder` (`permission:update-banners`)
- `apiResource /v1/banners` (index, store, show, update, destroy; `permission:view-banners|create-banners|update-banners|delete-banners` on the route, plus per-action permission in the controller constructor as legacy)

Storefront (`api` + `throttle:public-api`, prefix `v1/general`), legacy `routes/api.php` lines 76-77:

- `GET /v1/general/banners` (a `slug` query delegates to the slug lookup)
- `GET /v1/general/banners/{slug}`

## Port log

| v2 | Legacy |
| --- | --- |
| `Models/Banner.php` | `packages/marvel/src/Database/Models/Banner.php` |
| `Repositories/BannerRepository.php` | `packages/marvel/src/Repositories/BannerRepository.php` |
| `Http/Controllers/BannerController.php` | `packages/marvel/src/Http/Controllers/BannerController.php` 15-135 |
| `Http/Controllers/General/BannerController.php` | `app/Http/Controllers/Api/General/BannerController.php` 12-46 |
| `Services/BannerService.php` | `app/Services/General/BannerService.php` |
| `Http/Requests/BannerCreateRequest.php`, `BannerUpdateRequest.php` | Banner create/update requests |
| `Http/Resources/BannerResource.php`, `General/BannerResource.php` | the two legacy BannerResources |
| migrations `..._create_banners_table`, `..._create_banner_product_table` | banners block of `2020_06_02_051901_create_marvel_tables.php`; `2026_06_23_000001_create_banner_product_table.php` |
| `config/filesystems.php` `banners` disk, `modules_statuses.json` | legacy filesystems config; nwidart status file |

## Deviations

1. **S1: Prettus repository base not ported.** v2 uses a plain-class repository (ADR 0024) with the methods the controllers call.
2. **S2: null guard in `changeStatus`.** Legacy called `->update()` on a nullable `find()` result. v2 throws the same 400 `NOT_FOUND` explicitly. Unreachable in practice (the controller validates `exists:banners,id` first), so behavior is unchanged.
3. **Consolidated migrations.** The legacy banners table lives inside a large 2020 migration; v2 has a dedicated banners migration with the same columns.

## Pinned legacy quirks

- `description` min length is 5 on create but 10 on update.
- Storefront slug lookup loads products unless `with_products` is the string `false`.
- Slug is generated from the English title.
- Admin index returns the hand-built 13-key envelope.
- Storefront index clamps `limit` to 1-100 (default 10).

## Verification

`tests/Feature/Cms/BannerRoutesTest.php` and `GeneralBannerTest.php` (auth, permission gates, CRUD, validation, change-status, reorder, storefront filters and quirks). CI: secret scan, Pint + PHPStan level 5, Pest on MySQL 8.4.
