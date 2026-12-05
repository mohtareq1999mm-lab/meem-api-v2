# M3: Heroes (admin + storefront)

Closes #97. Module: `Modules/Cms`.

## Routes ported (8)

Admin (`auth:sanctum` + `throttle:admin` + `lang`, prefix `v1`), legacy `packages/marvel/src/Rest/Routes.php` lines 178-181. The prefix is the singular `hero`:

- `PATCH /v1/hero/change-status` (`permission:update-hero`)
- `PATCH /v1/hero/{id}/toggle-active` (numeric id, `permission:update-hero`)
- `apiResource /v1/hero` (5 routes; `permission:view-hero|create-hero|update-hero|delete-hero` plus per-action permissions in the controller)

Storefront (`api` + `throttle:public-api`, prefix `v1/general`), legacy `routes/api.php` line 82: `GET /v1/general/hero`.

## Port log

| v2 | Legacy |
| --- | --- |
| `Models/Hero.php` | `packages/marvel/src/Database/Models/Hero.php` 12-71 |
| `Services/HeroService.php` | `app/Services/General/HeroService.php` 12-217 |
| `Observers/HeroObserver.php` (registered in the Cms `EventServiceProvider`) | `app/Observers/HeroObserver.php` 9-43; registration at `app/Providers/EventServiceProvider.php` line 305 |
| `Http/Controllers/HeroController.php` | `packages/marvel/src/Http/Controllers/HeroController.php` 17-153 |
| `Http/Controllers/General/HeroController.php` | `app/Http/Controllers/Api/General/HeroController.php` 13-35 |
| `Http/Requests/StoreHeroRequest.php`, `UpdateHeroRequest.php` | same-named legacy requests |
| `Http/Resources/HeroResource.php`, `General/HeroResource.php` | `packages/marvel/src/Http/Resources/HeroResource.php`, `app/Http/Resources/Hero/HeroResource.php` |
| migration `..._create_heroes_table` | `database/migrations/2026_11_08_000001_create_heroes_table.php` |
| `config/filesystems.php` `heroes` disk | legacy `config/filesystems.php` 140-145 |

## Deviations

1. **S1: `HasFactory` dropped from `Hero`.** Neither legacy nor v2 has a Hero factory.
2. **S2: `MediaCleanupObserver` not registered for Hero.** v2 has no such observer. It is redundant here: `heroes` has no soft deletes, so Spatie's own `InteractsWithMedia` deletes media on model delete, and `deleteHero` also clears both collections explicitly as legacy does.
3. **S3: section-type registration.** The legacy migration registers a `hero` row in `section_types` and `section_type_settings` when those tables exist. On a fresh v2 database they are created later (M6), so the guard skips it. M6 must register the `hero` section type and its `front`/`back` settings; tracked in issue #100.
5. **S5: conversion call order.** `nonQueued()` and `performOnCollections()` are called before `width()`/`height()` so PHPStan resolves the types; the conversion is identical.
4. **S4: `fresh()` null guard.** `$hero->fresh(['media']) ?? $hero` keeps static analysis happy; unreachable difference.

## Pinned legacy quirks

- `POST /hero` returns **201** (other CMS creates return 200).
- Activating a hero deactivates every other hero (one active at a time), on create, update, toggle and change-status.
- A plain-string `description` becomes `{en: s, ar: s}`; a JSON string is decoded.
- `is_active` strings true/1/on/yes and false/0/off/no are normalized.
- Changing `type` on update requires new media. Video max 20 MB, image max 5 MB.
- Admin index order is `is_active` desc then `id` desc; `per_page`/`limit` clamped to 1-100; filters `is_active` or `active`, and `type`.
- `change-status` honors `is_active`, else `status`, else toggles.
- Storefront returns the newest active hero or `null` data; the cache key includes the URL and locale.

## Verification

`tests/Feature/Cms/HeroRoutesTest.php` covers auth, permission gates for 7 admin routes, index, store (201, string and JSON description, validation), update, delete, toggle, change-status, storefront and cache flush via the observer.
