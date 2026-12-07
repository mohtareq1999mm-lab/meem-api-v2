# B9c6 — batch (wave) picking service

Part of #135 (B9c WMS remainder). Legacy source, read in full at port time:
`app/Services/Fulfillment/BatchPickingService.php` (1223 lines).

## What was ported

`Modules\Warehouse\Services\BatchPickingService` — verbatim:

- `createBatchFromFulfillments()`: warehouse resolution before the replay check (explicit → ACTIVE default),
  warehouse-scoped idempotent replay on `idempotency_key`, the single-operation scope rule (same warehouse +
  same Order Flow + same stage) run before and again after locking, the bounded-retry batch-number insert with
  the idempotency-race probe, locked `pending` re-verification, placement auto-selection by SKU priority for
  items without one, remaining-quantity task creation, the exactly-one-open-task guard, `zero_pickable`
  refusal, `total_items`, per-fulfillment `pending → picking` through `FulfillmentTransition`, and the
  after-commit `picking_started` announce per order.
- `assignBatch()`: locked first-winner-wins, same-user idempotency, `WmsConflictException` for a second
  worker, privileged reassignment, and the assignee eligibility check (global `manage-warehouse` holders or a
  null home pass; a foreign home is refused).
- `startPicking()`: locked `assigned → picking` with `started_at`.
- `recordPick()`: `op_seq` replay watermark, the terminal/claim-owner guards, remaining-quantity bounds,
  positive-quantity check, task status/timestamp updates, item increment and status mirror, then batch
  progress through the single completion authority.
- `refreshBatchProgress()` / `completeBatchIfReady()`: the single batch completion authority — recount from
  task state, terminal batches never resurrect, completion only when the task-based condition holds, then
  `advanceFullyPickedFulfillments()`.
- `completeBatch()`: strict completion with `incomplete` refusal and idempotent completed no-op.
- `advanceFullyPickedFulfillments()`: one grouped read of incomplete items, then per-fulfillment `picking →
  picked` through the transition owner plus the `picked` announce.
- `skipTask()`, `retrySkippedTasks()` (one replacement per item, open-task conflict as `WmsConflictException`),
  `cancelBatch()` (reason required, open tasks released to `skipped` with claim columns cleared).
- `generateBatchNumber()` / `insertBatchRow()` / `isDuplicateKey()`: cryptographic number minting and the
  narrow duplicate-key classifier (MySQL 1062, SQLite 19, PostgreSQL 23505 — bare 23000 deliberately not
  matched).
- `getNextTask()` (with the runtime `consolidated_info` block), `confirmLocationPick()` (barcode resolution,
  placement fallback, sequence-ordered distribution, `op_seq` duplicate-scan protection, scan log entries,
  item mirroring, batch refresh), `getPendingFulfillments()`.

Supporting ports in the same PR:

- `Modules\Warehouse\Exceptions\WmsConflictException` (legacy `App\Exceptions\WmsConflictException`, all lines).
- `Modules\Warehouse\Http\Resources\PickingTaskResource` (legacy `App\Http\Resources\Wms\PickingTaskResource`,
  all lines) — needed by `confirmLocationPick`'s `next_task` key and reused by the picking route group.

## Deviations

- **D1** — namespaces: `App\Services\Fulfillment\*` → `Modules\Warehouse\Services\*`,
  `App\Exceptions\{WmsConflictException,UnknownBarcodeException}` → `Modules\Warehouse\Exceptions\*`,
  `App\Http\Resources\Wms\PickingTaskResource` → `Modules\Warehouse\Http\Resources\PickingTaskResource`,
  `App\Models\Fulfillment\*` → `Modules\Warehouse\Models\*`.
- **D2** — the legacy assignee lookup prefers `Marvel\Database\Models\User` when the package exists. The
  Marvel package is not installed in v2, so the lookup always uses `Modules\Users\Models\User` (HasRoles +
  `warehouse_id`). The `method_exists`/`hasPermissionTo` probe and the fail-closed fall-through are kept.
- **D3** — `$override` is accepted by `confirmLocationPick` but never read, exactly as legacy. It is kept in
  the signature because the controller adapter passes it.
- **D4** — the batch and picking-task models gained generic relation docblocks and the task documents its
  runtime-only `consolidated_info` attribute, so static analysis resolves the legacy relation reads without
  changing behaviour. One scoped, commented `phpstan.neon` ignore covers the legacy defensive guards.

## Tests

`tests/Feature/Warehouse/BatchPickingTest.php` (prefix `bps`, 16 tests / 94 assertions): batch creation with
one task per pickable item and the fulfillments moved to picking, remaining-quantity carry-over, placement
auto-selection plus the zero-pickable refusal, idempotent replay and the foreign-warehouse key refusal, mixed
scope and non-pending refusals, the open-task conflict, assign/reassign/conflict/cross-warehouse eligibility, start-only-from-assigned, record-pick partial/replay/completion with item mirroring and the batch auto-complete
advancing the fulfillment, the record-pick guards (terminal, foreign claim, over-quantity, non-positive), strict
completion, skip/retry/cancel, consolidated location distribution with replay protection, the consolidated
scan refusals, and the next-task consolidated summary plus pending-fulfillment listing.
