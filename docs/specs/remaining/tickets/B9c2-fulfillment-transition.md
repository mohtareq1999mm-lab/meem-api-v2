# B9c2 — fulfillment transition owner, barcode resolver and picking exceptions

Part of #135 (B9c WMS remainder). Legacy sources, all read in full at port time:

- `app/Services/Fulfillment/FulfillmentTransition.php` (74 lines)
- `app/Services/Warehouse/BarcodeResolver.php` (120 lines)
- `app/Exceptions/PickingValidationException.php` (20 lines)
- `app/Exceptions/UnknownBarcodeException.php` (12 lines)

## Why this comes first

`FulfillmentService` (legacy 738 lines) injects `BatchPickingService` and `PackingService`, and both of those
inject `FulfillmentTransition`. Porting the fulfillment HTTP surface first would leave it depending on classes
that do not exist, so the B9c split now runs in dependency order: the transition owner and the picking engine
land first, then the picking/batch/packing services, and the fulfillment controller, requests, resources and the
seven `v1/admin/fulfillments` routes land once their dependencies exist. Same one-PR-per-module separation and
the same ticket numbering, only reordered. Recorded as deviation D1.

## What was ported

- `Modules\Warehouse\Services\FulfillmentTransition` — verbatim: the single authoritative status writer, row
  lock + `lockForUpdate`, idempotent same-state no-op, the `canTransitionTo` gate with the
  `wms.fulfillment.invalid_transition` refusal, the per-target timestamp map (picking/picked/packing/
  ready_to_ship/shipped/delivered/cancelled) and the audit log line.
- `Modules\Warehouse\Services\BarcodeResolver` — verbatim resolution order: location barcode, warehouse-scoped
  location code, any location code, product/variant SKU (or numeric id), fulfillment number, package
  barcode/number, order number, then `UnknownBarcodeException`.
- `Modules\Warehouse\Exceptions\PickingValidationException` and `UnknownBarcodeException` — verbatim, including
  the machine-stable `reason` context and the 200-character cap on scanned input in the message.

## Deviations

- **D1** — ticket ordering: see above. The fulfillment service layer is ported bottom-up instead of
  controller-first, because legacy's `FulfillmentService` constructor injects the batch and packing services.
- **D2** — namespace placement: `App\Services\Fulfillment\*` and `App\Services\Warehouse\*` →
  `Modules\Warehouse\Services\*`, `App\Exceptions\*` → `Modules\Warehouse\Exceptions\*`,
  `Marvel\Database\Models\{Order,Product,ProductVariant}` → `Modules\{Order,Product}\Models\*`,
  `App\Models\Fulfillment\*` → `Modules\Warehouse\Models\*`.
- **D3** — `product_barcodes` (legacy `App\Models\ProductBarcode`, piece/carton barcode lookup) has no v2 model
  and no v2 migration, though the workbook export/import already reads the table by name. The lookup is kept
  behind a `Schema::hasTable('product_barcodes')` probe so it behaves identically wherever the table exists and
  degrades to the SKU/id lookups where it does not.

## Tests

`tests/Feature/Warehouse/FulfillmentTransitionTest.php` (prefix `ftr`, 9 tests / 47 assertions): the full
pending → picking → picked → packing → ready_to_ship → shipped → delivered walk with each timestamp stamped, the
idempotent same-state no-op (no timestamp written), the illegal-transition refusal with the legacy message and
no state change, cancellation from every open state, location/product/variant/fulfillment/package/order barcode
resolution, the unknown-barcode and empty-code exceptions, and the picking-validation exception context.
