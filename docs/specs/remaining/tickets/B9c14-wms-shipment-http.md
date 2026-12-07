# B9c14 — WMS shipment HTTP surface

Part of #135. Legacy source, read in full at port time:
`app/Http/Controllers/Api/Admin/Wms/ShipmentController.php` (360 lines),
`app/Http/Controllers/Api/Admin/ShippingProviderOverrideController.php` (91),
`app/Http/Requests/Admin/Wms/{ListShipmentsRequest,CreateShipmentRequest,BulkCreateShipmentsRequest,BulkShipmentActionRequest,ShipmentNotesRequest,ManualShipmentCorrectionRequest,BatchCommandRequest}.php`,
`app/Http/Requests/Shipment/OverrideShippingProviderRequest.php`,
`app/Http/Resources/Wms/{ShipmentResource,ShipmentDetailResource}.php`,
`app/Http/Resources/Shipment/ProviderOverrideResource.php`,
`packages/marvel/src/Rest/Routes.php` lines 708-728, `app/Http/Controllers/Api/Admin/Wms/WmsAdminController.php`.

This is the HTTP adapter over the authority B9c13 ported: it validates, resolves warehouse scope, and
delegates. It owns no transactions, no lifecycle writes and no provider calls.

## What was ported

- `Modules\Warehouse\Http\Controllers\ShipmentController` — `index`, `show`, `store`, `bulkCreateShipments`,
  `bulkDispatch`, `bulkDeliver`, `dispatchShipment`, `markDelivered`, `cancelShipment`, `manualCorrection`.
  Scope resolves `shipment.fulfillment_id → fulfillment.warehouse_id`; an order-only label (null
  fulfillment_id) is not part of the WMS surface and 404s here. `index` keeps the three legacy resolution
  branches: fulfillment-scoped, warehouse-scoped (the actor's home warehouse unless a global reader names
  another), and global for `view-all-shipments` / `manage-warehouse` holders, decided by `WarehouseAccess`.
  `store` keeps the #147 replay contract: keyed same-fulfillment replay returns the canonical row with 200,
  an unkeyed repeat does the same, a key bound to another fulfillment is 409, a non-ready or cancelled
  fulfillment is 422.
- `Modules\Warehouse\Http\Controllers\ShippingProviderOverrideController` — the #148 audited override, with
  the AWB lock mapped to 409 and an unavailable provider to 422. A null warehouse scope (order-only label)
  fails closed in `WarehouseAccess`, so write denials stay 403 and no object existence is disclosed.
- The seven request classes and the three resources, verbatim (the WMS list shape, the WMS detail shape and
  the four-field override shape).
- `Modules\Order\Models\Shipment::fulfillment()` — the relation `index` needs for the warehouse-scoped
  `whereHas` branch (the legacy model had it; the v2 model only had `order()`).
- Routes in `Modules/Warehouse/routes/api.php` (legacy 708-728, same URLs, verbs, `whereNumber`
  constraints, permission gates and route names): `v1/admin/fulfillments/create-shipments`,
  `v1/admin/fulfillments/{id}/shipments`, and the `v1/admin/shipments` group
  (`/`, `{id}`, `{id}/provider-override`, `bulk-dispatch`, `bulk-deliver`, `{id}/dispatch`, `{id}/deliver`,
  `{id}/cancel`, `{id}/manual-correction`).

## Deviations

- **D1** — namespaces: `App\Http\Controllers\Api\Admin\Wms\ShipmentController` →
  `Modules\Warehouse\Http\Controllers\ShipmentController`,
  `App\Http\Controllers\Api\Admin\ShippingProviderOverrideController` →
  `Modules\Warehouse\Http\Controllers\ShippingProviderOverrideController`,
  `App\Http\Requests\Admin\Wms\*` → `Modules\Warehouse\Http\Requests\*`,
  `App\Http\Requests\Shipment\OverrideShippingProviderRequest` →
  `Modules\Warehouse\Http\Requests\OverrideShippingProviderRequest`,
  `App\Http\Resources\Wms\*` → `Modules\Warehouse\Http\Resources\*`,
  `App\Http\Resources\Shipment\ProviderOverrideResource` →
  `Modules\Warehouse\Http\Resources\ProviderOverrideResource`.
- **D2** — the legacy controller-constructor permission middleware is registered per route instead, the
  same effective gate and the convention this module already follows (B8g/B9c8b/B9c11). The legacy
  `WmsAdminController` base is reused as is (`Modules\Warehouse\Http\Controllers\WmsAdminController`).
- **D3** — `BatchCommandRequest` is the one request the WMS module already had (batch cancel/retry); it is
  reused for `{id}/cancel` exactly as legacy did, rather than duplicated into a shipment-specific class.
- **D4** — parity fix outside the ticket's own files: `Modules\Warehouse\Services\WarehouseAccess::allows()`
  was missing the legacy "global permission crosses warehouses" branch (legacy lines 190-202: a
  `manage-warehouse` holder passes every scoped gate, including a null scope). The earlier WMS port dropped
  it, which made a `manage-warehouse` actor fail object-scope checks that legacy allowed, and left an unused
  `$hasPerm`. It is now restored verbatim. Every existing `tests/Feature/Warehouse` and `tests/Feature/Order`
  test still passes with it.
- **D5** — `Modules\Order\Models\ShipmentManualCorrection` gained `@property` docblocks (the manual
  correction response reads seven of its columns; PHPStan level 5 needs the types declared). No behaviour
  change.
- **D6** — `wms.shipment.updated` (the manual-correction message) exists in neither the legacy nor the v2
  lang files, so the response carries the raw key, exactly as legacy did. Recorded rather than invented,
  because adding the key would change the response body of a ported endpoint.

## Tests

`tests/Feature/Warehouse/ShipmentRoutesTest.php` (prefix `wsh`, 6 tests / 35 assertions): create over HTTP
returns 201 and a keyed replay 200 for the same row, while a key bound to another fulfillment is 409 and a
picked fulfillment is 422; the fulfillment-scoped list and the detail read return the row for its own
warehouse actor and 404 for a foreign one; dispatch, deliver and cancel walk the lifecycle (a delivered
shipment refuses cancellation with 422, a fresh one cancels with its reason recorded); the bulk
create/dispatch/deliver commands report per row; a manual correction records its row and a reasonless one is
422; a provider override refuses an AWB-bearing shipment with 409 and re-assigns an AWB-free one, while an
unconfigured provider never reaches the service (422).

`tests/Feature/Warehouse` + `tests/Feature/Order` + `tests/Feature/Payment` green locally (584 tests, 3485
assertions). Pint clean, PHPStan level 5 clean on a cold cache.
