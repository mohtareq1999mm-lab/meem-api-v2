# S2: Fast shipping settings (2 routes)

## What

`GET /fast-shipping/settings` and `PUT /fast-shipping/settings` — legacy
`packages/marvel/src/Rest/Routes.php` lines 145-146. **No permission middleware** in the
legacy file: any authenticated admin token reaches both.

## Legacy sources (read 2026-12-03)

| Legacy source (`/tmp/catch`) | Lines | v2 target |
| --- | --- | --- |
| `packages/marvel/src/Rest/Routes.php` | 145-146 | module `routes/api.php` |
| `packages/marvel/src/Http/Controllers/FastShippingController.php` | 1-45 | controller |
| `packages/marvel/src/Database/Repositories/FastShippingRepository.php` | 1-120+ | settings surface only (owner answer: option أ) |
| `app/Enums/ShippingMethod.php` (legacy) | — | port with the settings surface |

## Owner decision (ADR 0038)

Option أ: port only the settings read/write surface — `getSettings`, `updateSettings` and
the setting keys (`enabled`, `duration_minutes`, `fee`, `start_hour`, `end_hour`) plus the
working-hours helpers — and leave the product/governorate availability helpers for the
products module, recorded as a numbered deviation.

## Dependencies and deviations

- Settings storage: reuses the v2 `App\Models\Settings` options JSON (owner answer, option أ).
- The legacy repository imports the legacy `Product` model; the ported version must not.
  Every method that reads products is deferred, not stubbed, so nothing invents product schema.

## Quirks to pin

- Both routes are open to any authenticated admin (no permission middleware).
- Defaults when the setting is missing: `enabled` false, `duration_minutes` 120, `fee` 0,
  `start_hour` 08:00, `end_hour` 22:00.
- The settings response is read through the same settings store the rest of the app uses, so
  a write here is visible to the governorate fast-shipping toggle from G2.

## Tests

`tests/Feature/Shipping/FastShippingSettingsTest.php`: 401 matrix, 200 for an admin without
any shipping permission (pinning the missing middleware), defaults on an empty settings row,
update round-trip, validation.
