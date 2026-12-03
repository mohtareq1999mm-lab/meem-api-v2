# S2: Fast shipping settings (2 routes)

## What

`GET /fast-shipping/settings` and `PUT /fast-shipping/settings` — legacy
`packages/marvel/src/Rest/Routes.php` lines 145-146. The routes carry no middleware of their
own; the controller gates `getSettings` on `view-fast-shipping` and `updateSettings` on
`update-fast-shipping`, so both still need an authenticated admin plus the matching permission.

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
- The legacy repository imports the legacy `Product` model; the ported version does not.
  `areProductsFastEligible()` (needs `Product`) and `validateCheckout()` (needs cart items and
  the checkout translations) are deferred to the products/checkout modules, recorded as
  deviation S1 in this spec. Nothing stubs product schema.

## Quirks pinned

- Permission gating lives in the controller, not the routes: `view-fast-shipping` for the read, `update-fast-shipping` for the write.
- Defaults when the setting is missing: `enabled` false, `duration_minutes` 120, `fee` 0, `start_hour` 08:00, `end_hour` 22:00. They are returned even when no `settings` row exists at all.
- The payload is stored under the `fast_shipping` key inside the settings `options` bag, next to keys other modules write (the currency module keeps `base_currency_code` there).
- **A partial PUT resets every key it omits back to the default**, because `updateSettings()` merges the payload over `defaults()` rather than over the stored values. Pinned by a test.
- The read is cached for an hour under `fast_shipping_settings` and through the `HasCache` tag `fast_shipping_settings`; the write forgets both.
- `updateSettings()` needs an existing `settings` row (`Settings::query()->first()` then `->options`), exactly like legacy; the read works without one.

## Tests

`tests/Feature/Shipping/FastShippingSettingsTest.php` — 12 tests / 49 assertions: 401 matrix,
the 403 matrix per permission plus the 200 passes, defaults with an empty settings row and
with no row at all, a full update round-trip (including a foreign `options` key surviving),
the partial-update reset quirk, and the validation matrix.
