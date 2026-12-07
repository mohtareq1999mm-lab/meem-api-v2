# B9c7 — packing service

Part of #135 (B9c WMS remainder). Legacy source, read in full at port time:
`app/Services/Fulfillment/PackingService.php` (865 lines).

## What was ported

`Modules\Warehouse\Services\PackingService` — verbatim:

- `createPackingTaskFromFulfillment()`: locked `picked|packing` gate, the at-most-one-open-task rule
  (`pending|assigned|packing|packed|verified`) raising `WmsConflictException`, task creation and the
  `packing` transition with reason `packing_task_created`.
- `assignToStation()`: fulfillment → task → station lock order, the `pending|assigned` gate, first-winner-wins
  (`WmsConflictException`), station active check, station/fulfillment warehouse agreement, assignment stamps.
- `startPacking()`: locked `assigned` gate plus the P6-5B "station still active" re-check.
- `completePacking()`: verified-only gate, the sealed-package point of no return, weight/dimensions/materials
  write, and the bulk `packed` mark on the fulfillment's non-cancelled items.
- `verifyPacking()`: `packing|packed` gate, sibling-open-task refusal, `assertFullyPackaged()` (packages must
  exist; every item's packed quantity inside active packages must equal its picked quantity), then the
  `verified` write with `verified_at`.
- `cancelTask()`: reason required, terminal (`packed|verified|cancelled`) refusal.
- `createPackage()`: locked `packing|picked` gate, one active (non-voided) package per fulfillment
  (`WmsConflictException`), optional task linkage validated against the fulfillment, number minting.
- `addItemToPackage()`: open-package gate, cancelled-fulfillment refusal, foreign-item and positive-quantity
  checks, the locked read-check-write of packed-vs-picked totals, the cumulative `updateOrCreate`, and the
  item's `packed|packing` mirror.
- `sealPackage()`: open gate, non-empty contents, the linked (or latest open/verified) task's verify-then-pack
  requirement, barcode minting, weight/dimension fallbacks, `sealed_at`, and the `ready_to_ship` transition
  plus announce when every active package of a `packing` fulfillment is sealed.
- `voidPackage()`: reason required, voided/open gates, item rollback from `packed` to `picked`, and the
  verified task rollback to `packing` with its verification/weight columns cleared.
- `voidOpenPackagesForFulfillment()`: voids every open package through `voidPackage()` and logs retained sealed
  packages (physical custody, never silently voided).
- `getPendingTasksForStation()`, `getAvailableStations()`, `getStationStatistics()`,
  `bulkCreatePackingTasks()` (fault-tolerant, per-fulfillment failure reasons and the
  `total/success_count/failed_count` summary).
- `generatePackageNumber()` / `generatePackageBarcode()`.

## Deviations

- **D1** — namespaces: `App\Services\Fulfillment\PackingService` → `Modules\Warehouse\Services\PackingService`,
  `App\Models\Fulfillment\*` → `Modules\Warehouse\Models\*`, `App\Exceptions\WmsConflictException` →
  `Modules\Warehouse\Exceptions\WmsConflictException`.
- **D2 (open parity item)** — `createShipment()` and its two private helpers (`destinationAddress()`,
  `generateTrackingNumber()`) are NOT in this port. They depend on
  `ShipmentService::createForFulfillment`, which B8g deliberately left out
  (`Modules/Order/app/Services/ShipmentService.php` header, B8g deviations 3-7). Both land together in the
  shipments ticket of this queue; `PackingService::createShipment()` must be added there, calling the ported
  `createForFulfillment()` with the same argument shape and the same `verified` gate.
- **D3** — the constructor injects only `FulfillmentTransition`. The legacy second dependency
  (`App\Services\Shipment\ShipmentService`) is unused once D2's method is out, so it is not injected until the
  shipments ticket restores it.
- **D4** — `Package` / `PackageItem` gained generic relation docblocks and one scoped, commented `phpstan.neon`
  ignore for the legacy `?->quantity ?? 0` read, so static analysis resolves the ported relation reads.

## Tests

`tests/Feature/Warehouse/PackingTest.php` (prefix `pck`, 14 tests / 100 assertions): task creation plus the
open-task conflict, the non-picked refusal, station assignment with conflict/foreign-warehouse/inactive
refusals, start-only-from-assigned with the station re-check, one-open-package plus task-mismatch, package
filling with the cumulative/over-pack/foreign-item/positive-quantity guards, verification with the
no-packages and quantity-mismatch refusals, completion with the unverified and sealed refusals, sealing with
the empty/unverified/unpacked chain and the `ready_to_ship` advance, voiding with item and task rollback plus
the voided/non-open refusals, cancellation-time voiding, the station reads and statistics, task cancellation,
and the bulk creator's per-fulfillment failures.
