# B9b: barcode scan (part of #135)

Legacy: `Routes.php` 609-613, `BarcodeScanController` (59 lines), `BarcodeScanService` (388), `ScanBarcodeRequest`, `BarcodeScanResource`.

Ported into `Modules/Warehouse`: `POST` and `GET /api/v1/admin/barcode/scan` (gate `barcode.scan`, names kept), service, request, resource, tests `BarcodeScanTest.php` (helpers `bcs*`).

## Deviations
1. `scanPackage` reads `packages` and `fulfillments` through `DB::table` and returns null while those tables do not exist (they arrive with the fulfillment/packing tickets). The legacy `Package` model is not ported yet.
2. The legacy if-chains for heuristic routing are one `tryInOrder` helper. The order and the `detected_by` values (`pattern`, `fallback`, `lookup`, `explicit`) are the same.
3. `BarcodeResolver` (120 lines) is not ported here. It resolves fulfillment, package and order codes for the picking and packing services and is ported with its first consumer (B9c).
4. Product and variant attributes are read with `getAttribute` for PHPStan; values are the same.
5. Legacy quirk pinned (not fixed): the rack regex precedes the package prefixes, so `PKG-123` is detected as a location (falls back to package on lookup).
