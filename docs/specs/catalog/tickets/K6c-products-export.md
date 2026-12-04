# K6c: Products export (5 routes)

Status: done (2026-12-04). First half of the products import/export ticket. The import half
(`products/import*`, 6 routes, legacy `Rest/Routes.php` 268-274) is K6c2, because it is ~4000 lines
of legacy code (row writers, image downloader with an SSRF guard, finalize and chunk jobs) and
splitting it keeps both PRs reviewable. The route surface is unchanged: 5 + 6 = the 11 routes the
catalog spec counted.

## Routes

Legacy `Rest/Routes.php` lines 263-267, admin group (`auth:sanctum`, `throttle:admin`, `lang`),
registered before the `products` apiResource so `products/{product}` never swallows them.

| Method | Path | Route name | Permission |
|---|---|---|---|
| GET | `/api/v1/products/export` | `admin.products.export` | `export-product` |
| POST | `/api/v1/products/export` | `admin.products.export.post` | `export-product` |
| GET | `/api/v1/products/export/{id}` | `admin.products.export.status` | `export-product` |
| GET | `/api/v1/products/export/{id}/download` | `admin.products.export.download` | `export-product` |
| POST | `/api/v1/products/export/{id}/cancel` | `admin.products.export.cancel` | `export-product` |

## Port log (legacy `/tmp/catch` to v2)

| Legacy source | Lines | v2 target |
|---|---|---|
| `packages/marvel/src/Http/Controllers/ProductExportController.php` | 1-223 | `Modules/Product/app/Http/Controllers/ProductExportController.php` |
| `packages/marvel/src/Http/Requests/ProductExportRequest.php` | 1-24 | `Modules/Product/app/Http/Requests/ProductExportRequest.php` |
| `packages/marvel/src/Jobs/ExportProductsJob.php` | 1-297 | `Modules/Product/app/Jobs/ExportProductsJob.php` |
| `packages/marvel/src/Workbook/ProductWorkbookSchema.php` | 1-291 (export half) | `Modules/Product/app/Workbook/ProductWorkbookSchema.php` |
| `packages/marvel/src/Exports/ProductsExport.php` | 1-37 | `Modules/Product/app/Exports/ProductsExport.php` |
| `packages/marvel/src/Exports/ExportFilterApplier.php` | 1-160 | `Modules/Product/app/Exports/ExportFilterApplier.php` |
| `packages/marvel/src/Exports/Sheets/*` | 9 files | `Modules/Product/app/Exports/Sheets/*` (7 files, see S25) |
| `app/Policies/ImportPolicy.php` | 1-56 | `app/Policies/ImportPolicy.php` + `Gate::policy` in `AppServiceProvider` |
| `config/filesystems.php` | 44-48 | `config/filesystems.php` (`imports` disk) |
| `resources/lang/{en,ar}/message.php` | export/cancel keys | already present in v2; the PHP constants were added to `app/Support/constants.php` |

## Numbered deviations

| # | Deviation | Legacy |
|---|---|---|
| S25 | The workbook keeps 7 of the 9 legacy sheets. `flash_sales` and `sliders` are dropped from the schema, the export set and the filter contract because those modules are stripped in v2 (K6a S14, S16), so `flash_sale_products` and `slider_product` do not exist. The `has_flash_sale` column stays in the products sheet because the products table carries it. | `ProductWorkbookSchema.php` 40-260; `Exports/Sheets/FlashSalesSheetExport.php`, `SlidersSheetExport.php` |
| S26 | The `export-product` gate lives on the five routes, the v2 admin-route convention (K1, K6a), instead of controller-constructor middleware. Legacy applied the permission to every method through the constructor, so the effective gate is identical. | `ProductExportController.php` 33-37 |
| S27 | `ProductsExport::download()` is not ported (nothing calls it; downloads go through the controller). Path-scoped PHPStan ignores cover the legacy-shaped sheet exporters (magic model attributes) and two always-true guards the job keeps line for line. The export class implements the `Maatwebsite\Excel\Concerns\Export` marker that v4 requires, and every sheet declares its `query()` return type (see ADR 0046). | `ProductsExport.php` 29-36 |

## Pinned quirks (each covered by a test)

- The legacy controller validates manually so one method serves GET and POST, and a failed export
  validation answers its own envelope `{success:false, message:'Validation failed', errors}` with
  422, not the ApiResponse one.
- A repeated `Idempotency-Key` (or `X-Idempotency-Key`) replays the first export id and creates no
  second row; the key is cached for 24 hours.
- The status route answers a hand-built envelope with `Cache-Control: no-cache, no-store,
  must-revalidate`, `Pragma: no-cache`, `Expires: 0`, and reuses the brand export message
  `MESSAGE.BRAND_EXPORT_STATUS_FETCHED` exactly as legacy does.
- Non super admins only see their own operations (404 otherwise); a super admin still needs
  `export-product` on the route.
- `cancel` on a terminal row answers 409 with `MESSAGE.IMPORT_CANNOT_CANCEL`; otherwise it writes
  the `cancel` heartbeat signal and flips the row to `cancelled`.
- `download` answers 409 `MESSAGE.EXPORT_NOT_READY` unless the row is `completed` and the file
  exists on the private `imports` disk; the response is an XLSX attachment.
- The job writes `products-export-{id}-{Y-m-d-His}.xlsx`, validates it is a real XLSX ZIP package,
  and marks the row `completed` with `total_rows`/`processed_rows`/`success_rows` equal to the
  products-sheet row count.
- The job fails the row when the operation type is not a product export, and a pre-existing cancel
  signal cancels before any work.

## Tests

`tests/Feature/Product/ProductExportTest.php` (26 tests): the 401 matrix, the `export-product` gate
on all five routes, start + job dispatch, GET/POST filters and the manual 422 envelope, idempotency
replay, the status envelope and headers, owner scoping and the super-admin widening, cancel and its
409 matrix, download 409 and the XLSX download, the job end to end (seven sheet titles, headings and
a real row), the failed-operation path, filter application, and the schema contract.

Full suite after this ticket: 570 tests / 2036 assertions, PHPStan level 5 clean, Pint clean.
