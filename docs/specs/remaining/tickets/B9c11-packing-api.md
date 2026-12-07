# B9c11 — packing (tasks, stations, packages) HTTP surface

Part of #135 (B9c WMS remainder). Legacy source, read in full at port time:
`app/Http/Controllers/Api/Admin/Wms/PackingController.php` (360 lines),
`app/Http/Controllers/Api/Admin/Wms/PackingStationController.php` (162 lines),
`app/Http/Controllers/Api/Admin/Wms/PackageController.php` (216 lines),
their twelve form requests `app/Http/Requests/Admin/Wms/{AssignPackingTaskRequest,BulkCreatePackingTasksRequest,CompletePackingRequest,ListPackingStationsRequest,ListPackingTasksRequest,VerifyPackingRequest,CreatePackingStationRequest,UpdatePackingStationRequest,AddPackageItemRequest,CreatePackageRequest,ListPackagesRequest,SealPackageRequest}.php`,
their five resources `app/Http/Resources/Wms/{PackingStationResource,PackingTaskResource,PackingTaskDetailResource,PackageResource,PackageDetailResource}.php`,
and the route block `packages/marvel/src/Rest/Routes.php` lines 676-706.

`PackingService` landed in B9c6 (`createPackingTaskFromFulfillment`, `assignToStation`, `startPacking`,
`completePacking`, `verifyPacking`, `cancelTask`, `createPackage`, `addItemToPackage`, `sealPackage`,
`voidPackage`, `bulkCreatePackingTasks`); this ticket adds only the HTTP adapter.

## What was ported

`Modules\Warehouse\Http\Controllers\PackingController` — verbatim:

- `createTask()`: one packing task for a picked fulfillment (`fulfillments.create-packing-task`), with the legacy
  warehouse scope check and the service refusal mapped to 422.
- `bulkCreateTasks()`: `fulfillment_ids` in, per-fulfillment result out, same guards and the same partial-success
  payload as legacy.
- `index()`: tasks filtered by `warehouse_id` (or the actor's home warehouse), `status`, `assigned_to`, `station_id`,
  `fulfillment_id`, `mine`, `limit` clamped to 1-100, ordered newest first.
- `show()`: detail resource with items and fulfillment, 404 outside the actor's warehouse scope.
- `assign()`: first-winner-wins through the service; `WmsConflictException` → 409, wrong state → 422.
- `start()`, `pack()` (`completePacking`), `verify()`: the service commands, 422 on refusals, detail payloads.
- `cancel()`: reason required, 422 on refusals.

`Modules\Warehouse\Http\Controllers\PackingStationController` — verbatim `index`/`store`/`show`/`update`/`destroy`,
with the warehouse scope checks, the duplicate-name 422 and the legacy refusal to delete a station that still has
active tasks.

`Modules\Warehouse\Http\Controllers\PackageController` — verbatim `index`/`store`/`show`/`addItem`/`seal`/`void`.
One package per fulfillment is enforced by the service; sealing and voiding keep the legacy state guards (only
`OPEN` packages can be voided, sealed custody is never silently destroyed), and the row plus its items are retained
for audit.

`Modules\Warehouse\Http\Requests\*` — the twelve form requests, rules verbatim.

`Modules\Warehouse\Http\Resources\{PackingStationResource,PackingTaskResource,PackingTaskDetailResource,PackageResource,PackageDetailResource}`
— verbatim, including the shared `FormatsWmsProductVariant` concern on the two detail resources.

Routes appended under `api`, `auth:sanctum`, `throttle:admin`:

| method | URI | permission |
| --- | --- | --- |
| POST | `/api/v1/admin/fulfillments/create-packing-tasks` | `fulfillments.create-packing-tasks` |
| POST | `/api/v1/admin/fulfillments/{id}/create-packing-task` | `fulfillments.create-packing-task` |
| GET | `/api/v1/admin/packing-tasks` | `packing-tasks.index` |
| GET | `/api/v1/admin/packing-tasks/{id}` | `packing-tasks.show` |
| POST | `/api/v1/admin/packing-tasks/{id}/assign` | `packing-tasks.assign` |
| POST | `/api/v1/admin/packing-tasks/{id}/start` | `packing-tasks.start` |
| POST | `/api/v1/admin/packing-tasks/{id}/pack` | `packing-tasks.pack` |
| POST | `/api/v1/admin/packing-tasks/{id}/verify` | `packing-tasks.verify` |
| POST | `/api/v1/admin/packing-tasks/{id}/cancel` | `packing-tasks.cancel` |
| GET | `/api/v1/admin/packing-stations` | `packing-stations.index` |
| POST | `/api/v1/admin/packing-stations` | `packing-stations.create` |
| GET | `/api/v1/admin/packing-stations/{id}` | `packing-stations.show` |
| PUT | `/api/v1/admin/packing-stations/{id}` | `packing-stations.update` |
| DELETE | `/api/v1/admin/packing-stations/{id}` | `packing-stations.delete` |
| GET | `/api/v1/admin/packages` | `packages.index` |
| POST | `/api/v1/admin/packages` | `packages.create` |
| GET | `/api/v1/admin/packages/{id}` | `packages.show` |
| POST | `/api/v1/admin/packages/{id}/add-item` | `packages.add-item` |
| POST | `/api/v1/admin/packages/{id}/seal` | `packages.seal` |
| POST | `/api/v1/admin/packages/{id}/void` | `packages.void` |

`create-packing-tasks` is a literal segment registered before the `{id}` routes on the fulfillments prefix, so it
wins over `{id}`.

## Deviations

- **D1** — namespaces: `App\Http\Controllers\Api\Admin\Wms\*` → `Modules\Warehouse\Http\Controllers\*`,
  `App\Http\Requests\Admin\Wms\*` → `Modules\Warehouse\Http\Requests\*`,
  `App\Http\Resources\Wms\*` → `Modules\Warehouse\Http\Resources\*`,
  `App\Services\Fulfillment\*` → `Modules\Warehouse\Services\*`,
  `App\Models\Fulfillment\*` → `Modules\Warehouse\Models\*`, `Marvel\Enums\Permission` →
  `App\Enums\Permission`, `App\Exceptions\WmsConflictException` → `Modules\Warehouse\Exceptions\WmsConflictException`.
- **D2** — the three list endpoints (`packing-tasks` index, `packing-stations` index, `packages` index) build the
  paginated payload through `->response()->getData(true)` for the v2 `data`/`links`/`meta` envelope (same as B9c8b D2,
  B9c9 D2, B9c10 D2). Field payloads unchanged.
- **D3** — `whereNumber('id')` on every `{id}` route.
- **D4** — the shared variant formatter moved from `App\Http\Resources\Wms\Traits\FormatsWmsProductVariant` to
  `Modules\Warehouse\Http\Resources\Concerns\FormatsWmsProductVariant` (imported by `PackingTaskDetailResource` and
  `PackageDetailResource`); the trait body is verbatim.
- **D5** — `PackageController::store()` referenced `\App\Models\Fulfillment\PackingTask` inline in legacy; the port
  imports `Modules\Warehouse\Models\PackingTask` at the top. No behaviour change.

## Tests

`tests/Feature/Warehouse/PackingRoutesTest.php` (prefix `pkg`, 8 tests / 92 assertions): single and bulk task
creation from a picked fulfillment with the duplicate refusal and validation, the warehouse-scoped task list with
filters and the foreign-warehouse 404, assignment to a station plus start and the foreign-station refusal, the full
package flow (create → add item → verify → pack → seal), the fulfillment package list and voiding only open packages,
cancellation with a reason, packing-station CRUD with the active-task delete refusal, and the per-route permission
gates.
