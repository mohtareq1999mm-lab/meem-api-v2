# B9c1 — fulfillment data layer (WMS models and migrations)

Part of #135 (B9c WMS remainder). Legacy sources, all read in full at port time:

- migrations: `2026_09_22_130803_create_fulfillments_table`, `2026_09_22_130826_create_fulfillment_items_table`,
  `2026_09_22_190340_create_fulfillment_batches_table`, `2026_09_22_190356_create_picking_tasks_table`,
  `2026_09_22_190932_create_packing_stations_table`, `2026_09_22_190957_create_packing_tasks_table`,
  `2026_09_23_000004_create_packages_tables`, `2026_09_22_192635_create_return_requests_table`,
  `2026_09_22_192643_create_return_items_table`, `2026_09_23_000001_add_wms_fields_to_fulfillments_table`,
  `2026_09_23_000003_add_claim_fields_to_picking_tasks`, `2026_10_03_000001_fulfillment_warehouse_hardening`,
  `2026_10_07_000001_add_cancel_audit_to_fulfillments_table`,
  `2026_10_13_000001_add_idempotency_to_fulfillment_batches`,
  `2026_10_16_000002_add_workflow_version_to_fulfillments_table`,
  `2026_11_23_000006_add_provider_return_to_return_requests`,
  `2026_09_22_191253_add_fulfillment_fields_to_shipments_table`
- models: `app/Models/Fulfillment/{Fulfillment,FulfillmentItem,FulfillmentBatch,PickingTask,PackingTask,PackingStation,Package,PackageItem,ReturnRequest,ReturnItem}.php`

`app/Models/Fulfillment/{Warehouse,Location,ProductLocation}.php` are not re-ported here: their v2 equivalents
already exist in `Modules\Warehouse\Models` (B9a/B9b) and the ported models point at them.

## What was ported

Migrations (Warehouse module, `2026_12_06_000010`-`000015`):

| v2 migration | Legacy sources folded in |
| --- | --- |
| `000010_create_fulfillments_table` | `130803` + `2026_09_23_000001` (idempotency_key, ready_to_ship_at) + `2026_10_03_000001` hardening (warehouse_code/warehouse_name) + `2026_10_07_000001` cancel audit (cancelled_by, cancel_source) + `2026_10_16_000002` (warehouse_workflow_version_id) |
| `000011_create_fulfillment_items_table` | `130826` |
| `000012_create_fulfillment_batches_table` | `190340` + `2026_10_13_000001` idempotency |
| `000013_create_picking_tasks_table` | `190356` + `2026_09_23_000003` claim/order-picking columns |
| `000014_create_packing_tables` | `190932`, `190957`, `2026_09_23_000004` |
| `000015_create_return_tables` | `192635`, `192643` + `2026_11_23_000006` provider return |

Models (`Modules\Warehouse\Models`): `Fulfillment`, `FulfillmentItem`, `FulfillmentBatch`, `PickingTask`,
`PackingTask`, `PackingStation`, `Package`, `PackageItem`, `ReturnRequest`, `ReturnItem` — verbatim, including
`Fulfillment`'s write-once warehouse snapshot and pinned workflow version (`booted()`), the
`allowedTransitions()` DAG, the portable `byPriority()` `CASE` ordering, every scope, and the batch/item
progress helpers.

## Deviations

- **D1** — legacy applied these tables incrementally across seventeen migrations; v2 is a fresh schema, so each
  table is created once with its final legacy column set (the fold map above). Column types, nullability,
  defaults, unique keys, indexes and FK actions match the legacy end state. The one exception is the
  `2026_10_03_000001` warehouses single-default backstop, which v2 `warehouses` already carries (B9a), so only
  its fulfillment snapshot columns are re-created here.
- **D2** — namespace placement: `App\Models\Fulfillment\*` → `Modules\Warehouse\Models\*` (flat, so the sibling
  relations resolve unqualified), `Marvel\Database\Models\{Order,OrderProduct,Product,ProductVariant,User}` →
  `Modules\{Order,Product,Users}\Models\*`, `App\Models\Shipment` → `Modules\Order\Models\Shipment`.
  `HasFactory` is dropped: legacy shipped no factories for these models and v2 has none.
- **D3** — `shipments.fulfillment_id` / `shipments.packing_task_id` already exist in v2
  (`Modules\Order\database\migrations\2026_12_06_000008_create_shipment_tables`, deviation D1 of the B9a shipments
  ticket): they are plain `unsignedBigInteger` columns without FK constraints, because fulfillments did not exist
  when shipments was ported. The FK constraints legacy adds in `2026_09_22_191253` are therefore still absent.
  Adding them is a schema change on an existing table; it is listed for the B9c6 shipments ticket rather than
  done here.
- **D4** — `fulfillment_batches.idempotency_key` is nullable-unique, as legacy `2026_10_13_000001` left it. The
  `FulfillmentBatch` model's `fillable` lists it (legacy did too) even before that migration existed.
- **D5** — `Package::create()` leaves `status` unset on the in-memory instance (the `open` default comes from the
  column), exactly as legacy behaves. Callers read it back from the database or pass it explicitly.

## Tests

`tests/Feature/Warehouse/FulfillmentDataTest.php` (prefix `ful`, 11 tests / 100 assertions): every table and the
folded columns exist, the warehouse snapshot and pinned workflow version stay write-once, the transition DAG
matches legacy row for row, `byPriority()` ordering, the two nullable-unique idempotency keys, item remaining
quantity and scopes, batch progress/completion, the single picking-task model with claim fields and order-picking
denormalization, packing station/task/package/package-item wiring plus the `(package_id, fulfillment_item_id)`
unique, the shipment back-links, the return lifecycle helpers and return-item conditions, and every fulfillment
relation resolving to a real model.

## Ripple

`tests/Feature/Order/OrderTransitionConsequencesTest.php` asserted the documented fulfillment-cascade seam was
inert because "no fulfillments table in v2 yet". The table now exists, so that test asserts the current truth
instead: the order cancel still commits and `OrderDomainConsequences::fulfillmentsCancelled()` logs its
"not yet ported" warning. The real cascade replaces that hook in B9c2.
