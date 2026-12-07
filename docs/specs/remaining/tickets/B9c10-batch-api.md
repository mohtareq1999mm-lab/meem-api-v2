# B9c10 — batch (wave) HTTP surface

Part of #135 (B9c WMS remainder). Legacy source, read in full at port time:
`app/Http/Controllers/Api/Admin/Wms/BatchController.php` (488 lines),
`app/Http/Requests/Admin/Wms/{ListBatchesRequest,AssignBatchRequest,BatchCommandRequest,ConfirmLocationPickRequest,CreateBatchRequest}.php`,
`app/Http/Resources/Wms/{BatchResource,BatchDetailResource}.php`, and the route block
`packages/marvel/src/Rest/Routes.php` lines 663-675.

`BatchPickingService` landed in B9c6; this ticket adds only the HTTP adapter.

## What was ported

`Modules\Warehouse\Http\Controllers\BatchController` — verbatim:

- `index()`: batches scoped to `manage-warehouse` (optional `warehouse_id` filter) or pinned to the actor's home
  warehouse (null home → 403, foreign filter → anti-enumeration 404). Filters `status` and `assigned_to`, plus
  `mine`; `limit` clamped to 100.
- `show()`: the batch detail with its tasks ordered by sequence; 404 on a foreign warehouse.
- `nextTask()`: the next open task from `BatchPickingService::getNextTask`, or the legacy no-pending-tasks message
  with no data.
- `pendingFulfillments()`: the pending fulfillments for the resolved warehouse (`warehouse_id` or the default),
  scope-checked to 404 for a foreign warehouse, `limit` clamped to 1-100.
- `store()`: batch creation from `fulfillment_ids` or `order_ids`; 201 on creation, 200 on an idempotent replay of
  the same `idempotency_key` (read-only probe, the service stays the authority under lock), and the narrow
  duplicate-key fallback (MySQL 1062 / SQLite 19 / PostgreSQL 23505 only) so a lost race still replays instead of
  failing.
- `assign()`: first-winner-wins with 409 on contention; `reassign: true` additionally requires `batch.manage`
  (checked before the service call, so the pre-lock snapshot cannot be relied on); a wrong-state batch is 422.
- `start()`, `refreshProgress()`, `complete()`: the service commands, 422 on refusals, detail payloads.
- `cancel()` / `retry()`: reason required; `retry` maps the exactly-one-open-task contention to 409 through
  `WmsConflictException` and everything else to 422.
- `confirmLocation()`: consolidated location pick, guarded to `assigned`/`in_progress`/`picking` batches, with the
  override flag gated by `fulfillment-override`.

`Modules\Warehouse\Http\Requests\*` — the five form requests, rules verbatim (including `required_without` on both
id arrays, the `distinct` id rules and the `in:wave` type).

`Modules\Warehouse\Http\Resources\{BatchResource,BatchDetailResource}` — verbatim.

Routes appended under `api`, `auth:sanctum`, `throttle:admin`, `v1/admin/batches`, with `pending-fulfillments`
registered before `{id}` so the literal segment wins:

| method | URI | permission |
| --- | --- | --- |
| GET | `/api/v1/admin/batches` | `batch.index` |
| POST | `/api/v1/admin/batches` | `batch.create` |
| GET | `/api/v1/admin/batches/pending-fulfillments` | `batch.pending-fulfillments` |
| GET | `/api/v1/admin/batches/{id}` | `batch.show` |
| GET | `/api/v1/admin/batches/{id}/next-task` | `batch.next-task` |
| POST | `/api/v1/admin/batches/{id}/assign` | `batch.assign` |
| POST | `/api/v1/admin/batches/{id}/start` | `batch.start` |
| POST | `/api/v1/admin/batches/{id}/refresh-progress` | `batch.refresh-progress` |
| POST | `/api/v1/admin/batches/{id}/complete` | `batch.complete` |
| POST | `/api/v1/admin/batches/{id}/cancel` | `batch.cancel` |
| POST | `/api/v1/admin/batches/{id}/retry` | `batch.retry` |
| POST | `/api/v1/admin/batches/{id}/confirm-location` | `batch.confirm-location` |

## Deviations

- **D1** — namespaces: `App\Http\Controllers\Api\Admin\Wms\*` → `Modules\Warehouse\Http\Controllers\*`,
  `App\Http\Requests\Admin\Wms\*` → `Modules\Warehouse\Http\Requests\*`,
  `App\Http\Resources\Wms\*` → `Modules\Warehouse\Http\Resources\*`,
  `App\Services\Fulfillment\*` → `Modules\Warehouse\Services\*`,
  `App\Models\Fulfillment\*` → `Modules\Warehouse\Models\*`, `Marvel\Enums\Permission` →
  `App\Enums\Permission`, `App\Exceptions\{WmsConflictException,PickingValidationException}` →
  `Modules\Warehouse\Exceptions\*`.
- **D2** — the index payload is paginated through `->response()->getData(true)` for the v2
  `data`/`links`/`meta` envelope (same as B9c8b D2 and B9c9 D2); field payloads unchanged.
- **D3** — `whereNumber('id')` on every `{id}` route.
- **D4** — the legacy `resolveOverride()` used the controller's `authorize('fulfillment-override')` gate; the port
  checks `auth()->user()->can('fulfillment-override')` and throws `AuthorizationException` itself, because the v2
  `WmsAdminController` base does not pull in the `AuthorizesRequests` trait. The outcome is identical: 403 without
  the permission, `false` without the flag.

- **D5** — the legacy `store()` carried a third `catch (QueryException)` holding the duplicate-key replay fallback. It was
  unreachable: `QueryException` extends `PDOException` extends `RuntimeException`, so the preceding branch owned every
  database failure — in legacy too, a lost idempotency race returned 422 and never replayed. The dead branch and its
  now-unused `isDuplicateKey()` helper are removed (PHPStan `catch.alreadyCaught`), which preserves the behaviour that
  actually ran; the read-only replay probe above the service call is what serves a genuine replay.

## Tests

`tests/Feature/Warehouse/BatchRoutesTest.php` (prefix `btr`, 9 tests / 70 assertions): creation with the 200
replay and the empty-payload 422, the home-warehouse scoped list with `status` filters, detail plus `next-task` and
the 404, pending fulfillments with and without `warehouse_id`, assignment with the 409 contention and the
`start` transition, reassignment refused without `batch.manage` and accepted with it, refresh-progress plus the
strict-completion 422 and its completion, retry of a skipped task with the missing-reason 422, the consolidated
location pick, cancellation with and without a reason, and the per-route permission gates.
