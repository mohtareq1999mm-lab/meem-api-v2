# S1: Shipping prices (5 routes)

## What

`GET/POST /shipping-prices`, `GET/PUT/DELETE /shipping-prices/{id}` — legacy
`packages/marvel/src/Rest/Routes.php` line 238, permission `manage-shipping-prices`.
The controller also carries a `bulkStatus` method that has **no route** in the legacy
file; it is ported and documented as unrouted, not exposed.

## Placement (owner answer, ADR 0040)

Option ج: the new `Modules/Shipping` owns the shipping pieces. `ShippingPrice`,
`ShippingPriceResource`, `BulkStatusRequest` and the `shipping_prices` migration moved out of
`Modules/Geo` into Shipping; Geo imports them for the governorate flow.

## Legacy sources (read 2026-12-03)

| Legacy source (`/tmp/catch`) | Lines | v2 target |
| --- | --- | --- |
| `packages/marvel/src/Rest/Routes.php` | 238 | module `routes/api.php` |
| `packages/marvel/src/Http/Controllers/ShippingPriceController.php` | 1-137 | controller |
| `packages/marvel/src/Database/Repositories/ShippingPriceRepository.php` | 1-70 | repository (thin, per ADR 0024 and the owner's answer) |
| `packages/marvel/src/Database/Models/ShippingPrice.php` | 1-38 | `Modules/Shipping/app/Models/ShippingPrice.php` (moved from Geo, ADR 0040) |
| `packages/marvel/src/Http/Resources/ShippingPriceResource.php` | 1-19 | `Modules/Shipping/app/Http/Resources/ShippingPriceResource.php` (moved from Geo) |
| `packages/marvel/src/Http/Requests/BulkStatusRequest.php` | 1-45 | `Modules/Shipping/app/Http/Requests/BulkStatusRequest.php` (moved from Geo; countries and governorates import it from here) |
| `packages/marvel/src/Http/Requests/ShippingPriceStoreRequest.php` | 1-60 | module requests |
| `packages/marvel/src/Http/Requests/ShippingPriceUpdateRequest.php` | 1-70 | module requests |
| `packages/marvel/database/migrations/2026_05_23_100004_create_shipping_prices_table.php` | 1-35 | `Modules/Shipping/database/migrations/` (moved from Geo; timestamp keeps it after governorates) |

## Dependencies

Governorates (done). No orders, products or shops. Self-contained apart from the
governorate relation.

## Quirks pinned

- The legacy `apiResource` carries `permission:manage-shipping-prices` on the whole resource, so **reads are gated too**, even though the controller constructor only lists the write methods.
- `index` passes the paginated resource collection straight into `apiResponse`, so the payload is a **flat `data` list with no links/meta**, newest id first, 15 per page (`per_page` overrides), filtered by `status` and `governorate_id`. The eager load (`governorate.country`) saves queries but the resource never renders the governorate.
- `store` answers **201** (unlike the currency routes, which answer 200).
- `store` rejects a second shipping price for the same governorate (validation `unique` on `shipping_prices.governorate_id`); `update` ignores the current row.
- `show`, `update` and `destroy` answer 404 `NOT_FOUND` for a missing row.
- `bulkStatus` exists in the controller but has **no route** in the legacy file; it is ported and documented as unrouted.
- The OpenApi annotations on the legacy controller are dropped: v2 does not install `zircote/swagger-php`.

## Tests

`tests/Feature/Shipping/ShippingPriceRoutesTest.php` — 14 tests / 55 assertions: 401 matrix,
the 403 matrix for all five routes plus a 200 pass with the permission, the flat-list index
shape and filters, store (201) and its validation matrix, duplicate-governorate rejection,
show/update/delete with 404s.
