# K6c2: Products import (6 routes)

Status: done (2026-12-05). Second half of the products import/export ticket. The export half is K6c
(5 routes, `products/export*`). Together they cover the 11 routes the catalog spec counted.

## Routes

Legacy `Rest/Routes.php` line 262 (sample) and lines 268-274, admin group (`auth:sanctum`,
`throttle:admin`, `lang`), registered before the `products` apiResource so `products/{product}`
never swallows them.

| Method | Path | Route name | Permission |
|---|---|---|---|
| GET | `/api/v1/products/import/sample` | `admin.products.import.sample` | `import-product` |
| POST | `/api/v1/products/import` | `admin.products.import` | `import-product` |
| GET | `/api/v1/products/import/{id}` | `admin.products.import.status` | `import-product` |
| POST | `/api/v1/products/import/{id}/cancel` | `admin.products.import.cancel` | `import-product` |
| POST | `/api/v1/products/import/{id}/retry` | `admin.products.import.retry` | `import-product` |
| GET | `/api/v1/products/import/{id}/download-errors` | `admin.products.import.download-errors` | `import-product` |

## Port log (legacy `/tmp/catch` to v2)

| Legacy source | Lines | v2 target |
|---|---|---|
| `packages/marvel/src/Http/Controllers/ProductImportController.php` | 1-479 | `Modules/Product/app/Http/Controllers/ProductImportController.php` |
| `packages/marvel/src/Http/Requests/ProductImportRequest.php` | 1-34 | `Modules/Product/app/Http/Requests/ProductImportRequest.php` |
| `packages/marvel/src/Jobs/ImportProductsJob.php` | 1-538 | `Modules/Product/app/Jobs/ImportProductsJob.php` |
| `packages/marvel/src/Jobs/FinalizeProductImportJob.php` | 1-219 | `Modules/Product/app/Jobs/FinalizeProductImportJob.php` |
| `packages/marvel/src/Jobs/ImportProductImagesJob.php` | 1-97 | `Modules/Product/app/Jobs/ImportProductImagesJob.php` |
| `packages/marvel/src/Services/Import/ProductImportService.php` | 1-551 | `app/Services/Import/ProductImportService.php` |
| `packages/marvel/src/Services/Import/ProductRowWriter.php` | 1-510 | `app/Services/Import/ProductRowWriter.php` |
| `packages/marvel/src/Services/Import/ImportReport.php` | 1-268 | `app/Services/Import/ImportReport.php` |
| `packages/marvel/src/Services/Import/RunOutcome.php` | 1-192 | `app/Services/Import/RunOutcome.php` |
| `packages/marvel/src/Services/Import/ImportProgressReporter.php` | 1-278 | `app/Services/Import/ImportProgressReporter.php` |
| `packages/marvel/src/Services/Import/ImportTaxonomyLinker.php` | 1-130 | `app/Services/Import/ImportTaxonomyLinker.php` |
| `packages/marvel/src/Services/Import/ImageImporter.php` | 1-168 | `app/Services/Import/ImageImporter.php` |
| `packages/marvel/src/Services/Import/ImportImageDownloader.php` | 1-369 | `app/Services/Import/ImportImageDownloader.php` |
| `packages/marvel/src/Services/Import/SsrfGuard.php` | 1-197 | `app/Services/Import/SsrfGuard.php` |
| `packages/marvel/src/Services/Import/ImportRunLifecycle.php` | 1-92 | `app/Services/Import/ImportRunLifecycle.php` |
| `packages/marvel/src/Services/Import/DeletesImportFile.php` | 1-37 | `app/Services/Import/DeletesImportFile.php` |
| `packages/marvel/src/Exceptions/ImportCancelledException.php` | 1-15 | `app/Exceptions/ImportCancelledException.php` |
| `packages/marvel/src/Imports/ProductsImport.php` | 1-40 | `Modules/Product/app/Imports/ProductsImport.php` |
| `packages/marvel/src/Imports/ImagesSheetReader.php` | 1-117 | `Modules/Product/app/Imports/ImagesSheetReader.php` |
| `packages/marvel/src/Imports/Sheets/*` | 10 files | `Modules/Product/app/Imports/Sheets/*` |
| `packages/marvel/src/Workbook/ProductWorkbookSchema.php` | import half (283-308 plus the per-sheet `importer` entry) | `Modules/Product/app/Workbook/ProductWorkbookSchema.php` |
| `app/Support/ProductTypeSchema.php` | 1-220 | `app/Support/ProductTypeSchema.php` |
| `config/marvel.php` | 14-20 | `config/import.php` (see S34) |
| `packages/marvel/resources/products/product-import-sample.xlsx` | - | `Modules/Product/resources/products/product-import-sample.xlsx` |
| `resources/lang/{en,ar}/message.php` | `IMPORT.*`, `MESSAGE.IMPORT_*` | already present in v2 (38 `IMPORT.PRODUCT.*` keys in each locale) |

Not ported yet: `packages/marvel/src/Services/Import/FinalizesImportOutcome.php` (92 lines). It has
no consumer in the product jobs, which keep their own terminal writes as legacy does; it lands with
the first family job that uses it (K4 brands, K5 categories), because an unused trait fails the
`trait.unused` PHPStan rule.

## Numbered deviations

| # | Deviation | Legacy |
|---|---|---|
| S28 | The `item_type` immutability guard is dropped. It reads `OrderProduct` and the orders module is out of scope in v2, so a product that already has orders cannot be detected. | `ProductRowWriter.php` 122-124, 178-185 |
| S29 | `applyPricing()` passes a null flash sale. `Product::getActiveFlashSale()` belongs to the flash-sale module, stripped in K6a. | `ProductRowWriter.php` 191 |
| S30 | `syncFlashSales`, `queueFlashSales`, `syncSliders`, `queueSliders` are dropped: the workbook has no `flash_sales`/`sliders` sheets (S25) and those modules do not exist in v2. | `ProductImportService.php` 491-499, 517-525 |
| S31 | `rollbackCreatedData()` no longer detaches `flash_sales()`/`sliders()`. | `ProductImportService.php` 158-159 |
| S32 | The variant row passed a fourth argument to `validateNumeric()`, which the signature ignores. The port omits the dead argument; behaviour identical. | `ProductImportService.php` 318-319 |
| S33 | `HomeService::clearCache()` is dropped from the cache flush in both jobs. The owner deleted HomeService (ADR 0039, "لا امسحو"); the rest of the flush (product/category/brand tags plus `api_cache_version`) is kept. | `ImportProductsJob.php` 458, `ImportProductImagesJob.php` 93 |
| S34 | The sample path comes from `config('import.samples.product')`. v2 has no `config/marvel.php`, so the import block lives in its own config file; the category and brand sample paths land with K5 and K4. | `config/marvel.php` 14-20; `ProductImportController.php` 463 |
| S35 | The `import-product` gate lives on the six routes, the v2 admin-route convention (K1, K6a, K6c), instead of controller-constructor middleware. Legacy applied the permission through the constructor, so the sample route was gated too and stays gated. | `ProductImportController.php` 33-37 |
| S36 | The error report is downloaded through the local disk path (`Storage::disk('local')->path()`), because v2 roots the `local` disk at `storage/app/private`. The legacy hardcoded `storage_path("app/{$filename}")` would point at a file the exporter never wrote. | `ProductImportController.php` 303 |

`ProductsImport` implements the `Maatwebsite\Excel\Concerns\Import` marker that maatwebsite/excel v4
requires on the import object (the same v4 rule that requires `Concerns\Export` on exporters, see
ADR 0046); the anonymous error-report exporter in the controller carries the `Export` marker.

PHPStan keeps path-scoped ignores for the legacy-shaped parts: the defensive row-shape guards in
`ImageImporter`, the null `Content-Length` guard and post-`isset` host fallback in
`ImportImageDownloader`, the magic `Product` attributes in `ProductRowWriter` and
`ProductImportService`, and the `preg_match_all` fallback in `ProductTypeSchema`.

## Pinned quirks (each covered by a test)

- The sample route answers the XLSX attachment, and 404 with `IMPORT.SAMPLE_NOT_FOUND` when the
  configured file is missing.
- `import` stores the workbook on the private `imports` disk, creates the row as `pending`, writes
  the `progress` heartbeat signal, broadcasts the queued event and dispatches `ImportProductsJob`.
- A repeated `Idempotency-Key` (or `X-Idempotency-Key`) replays the first import id, and a repeat of
  the same file hash within 10 minutes replays the recent pending/processing row.
- The uploaded file is validated as `file|mimes:xlsx,xls,ods|max:20480` with the three legacy
  messages.
- `status` enforces the `processed = success + failed` invariant and caps every counter at
  `total_rows`; it answers a hand-built envelope with `Cache-Control: no-cache, no-store,
  must-revalidate`, `Pragma: no-cache`, `Expires: 0`, and reports `cancelling` when the cancel signal
  exists.
- Non super admins only see their own operations (404 otherwise); a super admin still needs
  `import-product` on the route.
- `cancel` is idempotent on an already cancelled row, answers 409 `MESSAGE.IMPORT_CANNOT_CANCEL` on a
  terminal row, writes the `cancel` signal, broadcasts `cancelling` then `cancelled`.
- `retry` only accepts a `failed` row whose workbook still exists on one of the three disks; it
  resets the counters and `run_uuid`, re-queues, and answers 409 otherwise.
- `download-errors` answers 404 `MESSAGE.IMPORT_NO_ERRORS` when the row has no errors, otherwise an
  XLSX attachment named `failed_import_rows_{id}.xlsx` with the Sheet/Row/SKU/Error Message columns.
- The job verifies the operation type, honours a pre-existing cancel signal, guards the
  `product_type` ENUM before any row is written (keeping the workbook so the admin can retry), runs
  the core phase without the Excel transaction handler, finalizes variants, then hands the image
  work to a `Bus::batch` and defers the terminal write to `FinalizeProductImportJob`.
- The finalizer is bound to one attempt through `run_uuid`, lets a cancel signal win, merges the
  image-chunk errors into the persisted report, prepends `IMPORT.PRODUCT.IMAGE_CHUNKS_FAILED` when a
  chunk exhausted its retries, and deletes the workbook on the terminal path.
- `RunOutcome` owns the terminal status (`completed`, `completed_with_errors`, `failed`), the
  `processed = success + failed` clamp and the 1000-error cap.

## Tests

`tests/Feature/Product/ProductImportTest.php` (41 tests): the 401 matrix and the `import-product` gate
on all six routes, sample download and its 404, upload + row + job dispatch, validation (missing file,
disallowed extension), status shape and counter invariant, ownership scoping plus the super-admin
view, cancel (pending, idempotent repeat, terminal 409), retry (happy path, not-failed 409, missing
workbook 409), the error report (404 without errors, XLSX with errors), the workbook importer map and
image-cell contract, `RunOutcome` status/clamp/cap, `ImportReport::mergePersisted`, and the SSRF
guard's private/reserved ranges.

Full suite: 611 tests / 2119 assertions. PHPStan: no errors. Pint: clean.
