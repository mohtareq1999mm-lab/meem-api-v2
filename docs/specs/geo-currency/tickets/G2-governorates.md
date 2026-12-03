# G2: Governorates (8 routes)

Status: implemented.

## What

`apiResource('governorates')` (5 routes) plus `PUT governorates/change-status`, `PUT governorates/{id}/fast-shipping` and `GET governorates/{id}/cities`, under `/api/v1` inside the legacy admin group (`auth:sanctum`, `throttle:admin`, `lang`).

The nested `shipping_price` payload (create/update) and the `shipping_price` key on show needed the shipping prices table, model and resource, so those ship here as supporting pieces. Their routes stay with the shipping module.

## Legacy sources read (read 2026-12-03)

| Legacy | Lines | New file |
|---|---|---|
| `packages/marvel/src/Http/Controllers/GovernorateController.php` | 1-160 | `Modules/Geo/app/Http/Controllers/GovernorateController.php` |
| `packages/marvel/src/Database/Repositories/GovernorateRepository.php` | 1-137 | `Modules/Geo/app/Repositories/GovernorateRepository.php` |
| `packages/marvel/src/Http/Requests/GovernorateStoreRequest.php` | 1-38 | `Modules/Geo/app/Http/Requests/GovernorateStoreRequest.php` |
| `packages/marvel/src/Http/Requests/GovernorateUpdateRequest.php` | 1-42 | `Modules/Geo/app/Http/Requests/GovernorateUpdateRequest.php` |
| `packages/marvel/src/Http/Resources/ShippingPriceResource.php` | 1-19 | `Modules/Geo/app/Http/Resources/ShippingPriceResource.php` |
| `packages/marvel/src/Database/Models/ShippingPrice.php` | 1-38 | `Modules/Geo/app/Models/ShippingPrice.php` |
| `packages/marvel/database/migrations/2026_05_23_100004_create_shipping_prices_table.php` | 1-26 | `Modules/Geo/database/migrations/` (copied verbatim) |
| `packages/marvel/src/Rest/Routes.php` | 228-232 | `Modules/Geo/routes/api.php` |

The OpenAPI annotations (`@OA\Tag`, `@OA\Get`) on the legacy controller are dropped: v2 carries no swagger package and module 1's ported controllers carry none either.

## Deviations

- S4: `GovernorateController::shippingPrice()` is ported but unrouted, exactly as in the legacy file (no route references it). The shipping prices module decides later whether to expose it.
- S5: OpenAPI docblocks dropped (see above).

G1's S1 and S2 are now closed: `Governorate::shippingPrice()` and the `ShippingPriceResource` wrapper on the `shipping_price` key are real in this ticket.

## Legacy quirks pinned by tests

- The list reads `?limit=`, not the `?per_page=` the countries list uses. `per_page` is ignored.
- `change-status` answers with no `data` key (the countries version returns `{'updated': n}`), so the count is dropped on purpose.
- 404s use the generic `NOT_FOUND` notice, not a governorate-specific key.
- Deleting a governorate that still has cities throws a plain `InvalidArgumentException` in the repository, which the handler renders as a 500, not a 4xx.
- `destroy` is gated on `delete-governorate`, but `update`/`destroy` in the apiResource also accept the other governorate permissions through the route-level `view-|create-|update-|delete-` pipe.
- The `governorates` cache tag is flushed by every controller write, including the fast-shipping toggle.
- `country_id` is re-checked in the repository (`Country not found.`) even though the request already validates `exists:countries,id`; the request wins, so the repository guard is unreachable through HTTP.

## Tests

`tests/Feature/Geo/GovernorateRoutesTest.php`: 30 tests / 111 assertions. 401 per route, 403 per permission, list order + `limit` quirk + status/country/search filters, store with and without a nested shipping price, validation matrix, show with country/cities/shipping price, 404 matrix, update with shipping-price upsert, delete with and without cities (500 pin), `{id}/cities`, bulk status without data, fast-shipping toggle, cache flush.

Line-by-line check: controller, repository and requests were transformed from the legacy files (namespaces, imports, permission enum alias) and diffed after Pint; only those lines differ.
