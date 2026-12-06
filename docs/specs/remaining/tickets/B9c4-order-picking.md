# B9c4 — single-order picking service

Part of #135 (B9c WMS remainder). Legacy source, read in full at port time:
`app/Services/Fulfillment/OrderPickingService.php` (255 lines).

## What was ported

`Modules\Warehouse\Services\OrderPickingService` — verbatim:

- `createTasksForFulfillment()`: fulfillment row lock (P4-9), the `pending|picking` status gate with the legacy
  `invalid_transition` refusal, per-item locks, the unallocated-item path (SKU placements ordered by location
  priority then placement quantity, sufficient-placement assignment, multi-location split into extra
  fulfillment items with their own tasks), the open-task reuse that prevents double picking across order and
  batch flows (Phase 9), the `pending → picking` transition through the transition owner (P4-1), the
  `picking_started` milestone announcement, the observability logging (`skipped_unallocated`, partial-placement
  warning) and the three empty-result refusals (`wms.picking.empty`, `wms.picking.awaiting_placement`,
  `wms.picking.no_tasks`).
- `completePicking()`: locked fulfillment, the "every item fully picked" check with
  `wms.fulfillment.incomplete_picking`, the `picking → picked` transition through the owner with the default
  `order_picking_completed` reason, and the `picked` announcement.

Task-level confirmation stays in `PickingExecutionService` (next ticket), exactly as legacy splits it.

## Deviations

- **D1** — namespace placement: `App\Services\Fulfillment\*` → `Modules\Warehouse\Services\*`,
  `App\Models\Fulfillment\*` → `Modules\Warehouse\Models\*`. `ProductLocationService` is not a constructor
  dependency here in legacy either; the placement queries use the already-ported model scopes
  (`ProductLocation::forSku`, `availableQuantity()`, `Location::placeable()`).
- **D2** — the legacy `app(\App\Services\Fulfillment\FulfillmentOrderSyncService::class)` service locator calls
  now resolve the ported `Modules\Warehouse\Services\FulfillmentOrderSyncService`; the calls are kept as service
  locators (not injected) so the class graph matches legacy.

## Tests

`tests/Feature/Warehouse/OrderPickingTest.php` (prefix `ops`, 7 tests / 26 assertions): one pending standalone
task per allocated item with the fulfillment moved to `picking` and `picking_started_at` stamped, existing open
task reuse, the shipped-fulfillment refusal, the empty and awaiting-placement refusals, automatic allocation of
an unplaced item from warehouse placements, and completion gated on full picked quantity with the idempotent
repeat.
