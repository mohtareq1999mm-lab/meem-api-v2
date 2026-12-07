# B9c8b — fulfillment admin HTTP surface

Part of #135 (B9c WMS remainder). Legacy source, read in full at port time:
`app/Http/Controllers/Api/Admin/Wms/FulfillmentController.php` (371 lines),
`app/Http/Requests/Admin/Wms/{ListFulfillmentsRequest,ReleaseFulfillmentRequest,CancelFulfillmentRequest,AssignFulfillmentRequest}.php`,
`app/Http/Resources/{FulfillmentResource,FulfillmentItemResource,FulfillmentDetailResource}.php`, and the route block
`packages/marvel/src/Rest/Routes.php` lines 639-646.

This closes the surface B9c8 deferred as D2: the service layer landed there, the HTTP adapter lands here.

## What was ported

`Modules\Warehouse\Http\Controllers\FulfillmentController` — verbatim:

- `index()`: `manage-warehouse` sees every warehouse with an optional `warehouse_id` filter; every other actor is
  pinned to `users.warehouse_id` (no home warehouse is a hard refusal, not an empty list) and a foreign
  `warehouse_id` filter goes through the anti-enumeration scope check. Filters: `order_id`, `status`,
  `assigned_to`, `mine`, and `batch_id` (batch membership resolved through the batch's picking tasks, with the
  batch itself scope-checked to 404 on a foreign warehouse). `limit` is clamped to 100, default 15. Items and
  shipments are counted on the query, never loaded.
- `show()`: the bounded detail (`loadDetail()`): header, order summary, items with product/variant formatting and
  their location, picking tasks, packages and shipments. Foreign-warehouse read is a 404.
- `release()`: single `order_id` or bulk `order_ids` (mutually exclusive, at most 200 per call). Single: 201 on
  creation, 200 on an idempotent replay (`findReplay()` matches the `idempotency_key`, or the automatic key, on the
  same order + warehouse), 422 when the order is not releasable. Bulk: 200 with `released`, `failed` (per-order
  code and message) and a `summary` block; the duplicate-key race is caught and re-read as a replay
  (`isDuplicateKey()`).
- `cancel()`: reason required, 200 with the cancelled detail; service-level refusals (live shipment, sealed
  package, packed task) surface as 422.
- `assign()`: 200 with the assigned detail; the first-winner `already_assigned` refusal maps to 409.
- Constructor permission middleware mirrors the route gates, as in legacy.

`Modules\Warehouse\Http\Requests\*` — the four form requests, including the release request's `withValidator`
rule that rejects sending both `order_id` and `order_ids`, the `order_ids.*` array cap, and the cancel request's
required `reason`.

`Modules\Warehouse\Http\Resources\*` — `FulfillmentResource`, `FulfillmentItemResource`, `FulfillmentDetailResource`
(the last reusing `Modules\Order\Http\Resources\ShipmentResource` and the shared
`Modules\Warehouse\Http\Resources\Concerns\FormatsWmsProductVariant` trait).

Routes, appended to `Modules/Warehouse/routes/api.php` under
`v1/admin/fulfillments` with `api`, `auth:sanctum`, `throttle:admin` and the per-route permission gate:

| method | URI | permission |
| --- | --- | --- |
| GET | `/api/v1/admin/fulfillments` | `fulfillments.index` |
| POST | `/api/v1/admin/fulfillments/release` | `fulfillment.create` |
| GET | `/api/v1/admin/fulfillments/{id}` | `fulfillments.show` |
| POST | `/api/v1/admin/fulfillments/{id}/cancel` | `fulfillment.cancel` |
| POST | `/api/v1/admin/fulfillments/{id}/assign` | `fulfillments.assign` |

Legacy lines 646-647 (`admin/fulfillments/create-tasks`, `admin/fulfillments/{id}/complete-picking`) and 648-650
(`admin/fulfillment-items/{id}/assign-placement`) belong to `PickingController` and stay deferred to B9c9 with the
rest of the picking surface; a comment in the route file records that.

## Deviations

- **D1** — namespaces: `App\Http\Controllers\Api\Admin\Wms\*` → `Modules\Warehouse\Http\Controllers\*`,
  `App\Http\Requests\Admin\Wms\*` → `Modules\Warehouse\Http\Requests\*`, `App\Http\Resources\*` →
  `Modules\Warehouse\Http\Resources\*`, `App\Services\Fulfillment\FulfillmentService` →
  `Modules\Warehouse\Services\FulfillmentService`, `Marvel\Database\Models\Order` → `Modules\Order\Models\Order`,
  `App\Models\Shipment` → `Modules\Order\Models\Shipment`. The legacy `ApiResponse` trait is the v2
  `WmsAdminController` base (which already provides `apiResponse`, `actorId`, `authorizeWarehouseScope`, 409 and
  422 mapping).
- **D2** — the index payload is paginated through `FulfillmentResource::collection(...)->response()->getData(true)`
  so `data` carries the v2 `data`/`links`/`meta` envelope, matching every other paginated v2 admin list. The legacy
  controller embedded the resource collection directly, which serialises to a bare array with no pagination block
  and loses the meta; the payload fields themselves are unchanged.
- **D3** — the five routes carry `->whereNumber('id')`, the v2 route convention, so a non-numeric id 404s at the
  router instead of hitting the int-typed controller argument.
- **D5** — the bulk-release loop carried two catches with identical bodies (`RuntimeException` then
  `QueryException`). Since `QueryException` extends `PDOException` extends `RuntimeException`, the second was dead
  code (PHPStan `catch.alreadyCaught`); it is removed with a comment. Behaviour is unchanged — the surviving branch
  already reports every database failure with the same per-order reason. The single-release path keeps its own
  `QueryException` branch, where it runs before `RuntimeException` and owns the duplicate-key replay.
- **D4** — legacy permission constants come from `Marvel\Enums\Permission`; v2 uses `App\Enums\Permission`
  (`FULFILLMENTS_INDEX`, `FULFILLMENTS_SHOW`, `FULFILLMENT_CREATE`, `FULFILLMENT_CANCEL`,
  `FULFILLMENTS_ASSIGN`), whose string values are identical.

## Tests

`tests/Feature/Warehouse/FulfillmentRoutesTest.php` (prefix `fulh`, 9 tests / 56 assertions): list with counts and
every documented filter (status, order, limit, batch membership), home-warehouse scoping plus the foreign read
404, the bounded detail (items, packages, no picking tasks), single release 201 / replay 200 / validation 422,
bulk release with per-order failures, the unreleasable-order 422, cancel validation and cancellation (status,
`cancel_source`, `cancelled_by`), assignment plus the 409 conflict and the 422 on a missing `user_id`, and the
per-route permission gates.
