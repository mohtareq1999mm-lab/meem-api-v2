# B9c9 — picking HTTP surface

Part of #135 (B9c WMS remainder). Legacy source, read in full at port time:
`app/Http/Controllers/Api/Admin/Wms/PickingController.php` (510 lines),
`app/Http/Requests/Admin/Wms/{ListPickingTasksRequest,ConfirmPickRequest,RecordPickRequest,SkipTaskRequest,ReallocateTaskRequest,AssignPlacementRequest}.php`,
`app/Http/Resources/Wms/PickingTaskDetailResource.php`, and the route blocks
`packages/marvel/src/Rest/Routes.php` lines 646-661 (fulfillment picking commands and the picking-tasks group).

The domain authorities (`OrderPickingService`, `PickingExecutionService`, `BatchPickingService`,
`FulfillmentService::assignPlacement`) landed in B9c4-B9c8; this ticket adds only the HTTP adapter.

## What was ported

`Modules\Warehouse\Http\Controllers\PickingController` — verbatim:

- `index()`: scoped list of picking tasks. `manage-warehouse` holders see everything (with an optional
  `warehouse_id` filter); every other actor is pinned to `users.warehouse_id` through
  `fulfillmentItem.fulfillment.warehouse_id`, and a null home warehouse is a hard 403. Filters: `batch_id` and
  `fulfillment_id` (both scope-checked first, 404 on a foreign row), `status`, `assigned_to` (fulfillment or batch
  assignee), `mine` (claimant or assignee), `limit` clamped to 100.
- `show()`: the picking-task detail (task fields, `location` block with code/name/barcode, `op_seq`, `scan_log`,
  `notes`, and the single formatted item with product/variant). Foreign warehouse is a 404.
- `createTasks()`: `POST admin/fulfillments/{id}/create-tasks` — delegates to
  `OrderPickingService::createTasksForFulfillment`; `WmsConflictException` → 409, every other `RuntimeException`
  (invalid state, empty fulfillment, awaiting placement, no remaining work) → 422. Never a silent empty success.
- `claim()` / `releaseClaim()`: terminal tasks refuse with 422 at the read gate, the service's own terminal guard
  is the authoritative one, and the race backstop re-reads the fresh status so a lost race is still a 422 rather
  than a spurious 409/403. A non-claimant release rethrows as an `AuthorizationException` (403).
- `confirm()`: scanner payload (location code/barcode, product SKU or id, quantity, `op_seq`) → 422 on any
  `PickingValidationException` / `UnknownBarcodeException`.
- `recordPick()`: batch recording with `op_seq` replay protection → 422 on business refusals.
- `skip()`: reason required → 422 on refusals.
- `reallocate()`: new placement id → 422 on refusals.
- `completePicking()`: `POST admin/fulfillments/{id}/complete-picking`, gated by `manage-fulfillment`, returns the
  bounded fulfillment detail.
- `assignPlacement()`: `POST admin/fulfillment-items/{id}/assign-placement`, gated by `manage-fulfillment`,
  returns the updated item.
- `resolveOverride()`: an `override` flag only takes effect with the `fulfillment-override` permission; otherwise
  403 — never a silent elevation.
- Constructor permission middleware mirrors the route gates, as in legacy.

`Modules\Warehouse\Http\Requests\*` — the six form requests, rules verbatim.

`Modules\Warehouse\Http\Resources\PickingTaskDetailResource` — the task detail resource, reusing the merged
`PickingTaskResource` and the shared `FormatsWmsProductVariant` trait.

Routes appended to `Modules/Warehouse/routes/api.php` under `api`, `auth:sanctum`, `throttle:admin`:

| method | URI | permission |
| --- | --- | --- |
| POST | `/api/v1/admin/fulfillments/{id}/create-tasks` | `fulfillments.create-tasks` |
| POST | `/api/v1/admin/fulfillments/{id}/complete-picking` | `fulfillments.complete-picking` |
| POST | `/api/v1/admin/fulfillment-items/{id}/assign-placement` | `fulfillment-items.assign-placement` |
| GET | `/api/v1/admin/picking-tasks` | `picking-tasks.index` |
| GET | `/api/v1/admin/picking-tasks/{id}` | `picking-tasks.show` |
| POST | `/api/v1/admin/picking-tasks/{id}/claim` | `picking-tasks.claim` |
| POST | `/api/v1/admin/picking-tasks/{id}/release` | `picking-tasks.release` |
| POST | `/api/v1/admin/picking-tasks/{id}/confirm` | `picking-tasks.confirm` |
| POST | `/api/v1/admin/picking-tasks/{id}/record-pick` | `picking-tasks.record-pick` |
| POST | `/api/v1/admin/picking-tasks/{id}/skip` | `picking-tasks.skip` |
| POST | `/api/v1/admin/picking-tasks/{id}/reallocate` | `picking-tasks.reallocate` |

## Deviations

- **D1** — namespaces: `App\Http\Controllers\Api\Admin\Wms\*` → `Modules\Warehouse\Http\Controllers\*`,
  `App\Http\Requests\Admin\Wms\*` → `Modules\Warehouse\Http\Requests\*`,
  `App\Http\Resources\Wms\*` → `Modules\Warehouse\Http\Resources\*`,
  `App\Services\Fulfillment\*` → `Modules\Warehouse\Services\*`,
  `App\Models\Fulfillment\*` → `Modules\Warehouse\Models\*`,
  `Marvel\Enums\Permission` → `App\Enums\Permission`, `App\Exceptions\WmsConflictException` →
  `Modules\Warehouse\Exceptions\WmsConflictException`.
- **D2** — the index payload is paginated through `->response()->getData(true)` so it carries the v2
  `data`/`links`/`meta` envelope, matching every other paginated v2 admin list (same as B9c8b D2). Field payloads
  are unchanged.
- **D3** — `whereNumber('id')` on every `{id}` route, the v2 route convention.

## Tests

`tests/Feature/Warehouse/PickingRoutesTest.php` (prefix `pkr`, 9 tests / 69 assertions): scoped list with the
`fulfillment_id`, `status`, `limit` and `mine` filters, the detail with its location and item blocks plus the
foreign-warehouse 404, task creation with the empty and awaiting-placement refusals, single-winner claim with the
409 conflict and the terminal 422, release by the owner and the 403 for another worker, confirm with the
mismatched-location 422, record-pick (including the claim requirement and the zero-quantity 422), reallocate and
skip (with the missing-reason 422), complete-picking with the placement assignment, and the per-route permission
gates.
