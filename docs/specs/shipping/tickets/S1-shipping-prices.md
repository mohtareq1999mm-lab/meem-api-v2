# S1: Shipping prices (5 routes)

## What

`GET/POST /shipping-prices`, `GET/PUT/DELETE /shipping-prices/{id}` — legacy
`packages/marvel/src/Rest/Routes.php` line 238, permission `manage-shipping-prices`.
The controller also carries a `bulkStatus` method that has **no route** in the legacy
file; it is ported and documented as unrouted, not exposed.

## Legacy sources (read 2026-12-03)

| Legacy source (`/tmp/catch`) | Lines | v2 target (pending placement answer) |
| --- | --- | --- |
| `packages/marvel/src/Rest/Routes.php` | 238 | module `routes/api.php` |
| `packages/marvel/src/Http/Controllers/ShippingPriceController.php` | 1-137 | controller |
| `packages/marvel/src/Database/Repositories/ShippingPriceRepository.php` | 1-70 | repository (thin, per ADR 0024 and the owner's answer) |
| `packages/marvel/src/Database/Models/ShippingPrice.php` | 1-38 | already ported in `Modules/Geo/app/Models/ShippingPrice.php` (G1) |
| `packages/marvel/src/Http/Resources/ShippingPriceResource.php` | 1-19 | already ported in `Modules/Geo/app/Http/Resources/ShippingPriceResource.php` (G1) |
| `packages/marvel/src/Http/Requests/BulkStatusRequest.php` | 1-45 | already ported in `Modules/Geo/app/Http/Requests/BulkStatusRequest.php` (G1) |
| `packages/marvel/src/Http/Requests/ShippingPriceStoreRequest.php` | 1-60 | module requests |
| `packages/marvel/src/Http/Requests/ShippingPriceUpdateRequest.php` | 1-70 | module requests |
| `packages/marvel/database/migrations/2026_05_23_100004_create_shipping_prices_table.php` | 1-35 | already shipped with G1 (governorates nest a shipping price) |

## Dependencies

Governorates (done). No orders, products or shops. Self-contained apart from the
governorate relation.

## Quirks to pin

- `index` paginates 15 per page and filters by `status` and `governorate_id`.
- `store` rejects a second shipping price for the same governorate (`findByGovernorateId`), and `update` excludes the current row from that check.
- `destroy` answers 404 when the row is missing.
- `bulkStatus` exists in the controller but is unrouted in legacy.

## Tests

`tests/Feature/Shipping/ShippingPriceRoutesTest.php`: 401 matrix, per-route 403 permission
matrix, index envelope + filters, store/update validation, duplicate-governorate rejection,
show/destroy 404s, parity rows.
