# K4: Brands import (the remaining 5 of the 10 brands import/export routes)

Status: done (2026-12-05). Completes K4; the export half is `K4-brands-export.md`. Together they cover
the 10 routes the catalog spec counted for brands.

## Routes

Legacy `Rest/Routes.php` lines 160-164, admin group (`auth:sanctum`, `throttle:admin`, `lang`),
registered before the export block and the `brands` apiResource so `brands/import` is not captured by
`brands/{brand}`. Every method was gated on `import-brand` through the legacy controller constructor;
the gate lives on the routes here (the same v2 convention as S26) and the constructor keeps it too.

| Method | Path | Route name | Permission |
|---|---|---|---|
| POST | `/api/v1/brands/import` | `admin.brands.import` | `import-brand` |
| GET | `/api/v1/brands/import/sample` | `admin.brands.import.sample` | `import-brand` |
| GET | `/api/v1/brands/import/{id}` | `admin.brands.import.status` | `import-brand` |
| POST | `/api/v1/brands/import/{id}/cancel` | `admin.brands.import.cancel` | `import-brand` |
| GET | `/api/v1/brands/import/{id}/download-errors` | `admin.brands.import.download-errors` | `import-brand` |

`{id}` carries `whereNumber`, as legacy.

## Port log (legacy `/tmp/catch` to v2)

| Legacy source | Lines | v2 target |
|---|---|---|
| `packages/marvel/src/Http/Controllers/BrandImportController.php` | 1-406 | `Modules/Catalog/app/Http/Controllers/BrandImportController.php` |
| `packages/marvel/src/Http/Requests/BrandImportRequest.php` | 1-34 | `Modules/Catalog/app/Http/Requests/BrandImportRequest.php` |
| `packages/marvel/src/Jobs/ImportBrandsJob.php` | 1-320 | `Modules/Catalog/app/Jobs/ImportBrandsJob.php` |
| `packages/marvel/src/Services/Import/BrandImportService.php` | 1-131 | `app/Services/Import/BrandImportService.php` |
| `packages/marvel/src/Services/Import/BrandRowWriter.php` | 1-423 | `app/Services/Import/BrandRowWriter.php` |
| `packages/marvel/src/Services/Import/FinalizesImportOutcome.php` | 1-92 | `app/Services/Import/FinalizesImportOutcome.php` |
| `packages/marvel/src/Imports/BrandsImport.php` | 1-30 | `Modules/Catalog/app/Imports/BrandsImport.php` |
| `packages/marvel/src/Imports/Sheets/BrandSheetImport.php` | 1-30 | `Modules/Catalog/app/Imports/Sheets/BrandSheetImport.php` |
| `config/marvel.php` | brand sample path | `config/import.php` `samples.brand` (see S34) |
| `packages/marvel/resources/brands/brand-import-sample.xlsx` | - | `Modules/Catalog/resources/brands/brand-import-sample.xlsx` |

`FinalizesImportOutcome` finally lands here: it had no consumer in the product jobs (K6c2), and an
unused trait fails the `trait.unused` PHPStan rule. The brand job is its first consumer, exactly as
planned in the K6c2 doc.

## Numbered deviations

| # | Deviation | Legacy |
|---|---|---|
| S41 | The error report is downloaded through `Storage::disk('local')->path()`. v2 roots the `local` disk at `storage/app/private`, so the legacy `storage_path("app/{$filename}")` would point at a file the exporter never wrote (same reasoning as S36 for products). | `BrandImportController.php` 375 |

S33 applies to this job too: `invalidateFrontendCaches()` keeps the brands/brands-products/products
tags and the `api_cache_version` bump but no longer calls `HomeService::clearCache()` (ADR 0039).

## Pinned quirks (each covered by a test)

- The sample route answers the XLSX attachment, and 404 with `IMPORT.SAMPLE_NOT_FOUND` when the
  configured file is missing (path from `config('import.samples.brand')`).
- `import` validates `file|mimes:xlsx,xls,ods|max:20480` with the three legacy messages, stores the
  workbook on the private `imports` disk, creates the row as `pending` with the client filename,
  writes the `progress` heartbeat signal, broadcasts `brand.import.queued` and dispatches
  `ImportBrandsJob`; it answers 202 with `import_id` and `status`.
- A repeated `Idempotency-Key` (or `X-Idempotency-Key`) replays the first import id, and a repeat of
  the same file hash within 10 minutes replays the recent pending/processing row.
- `status` computes `progress` from the heartbeat plus the row state (100 for completed states, the
  stored value for failed/cancelled, the stored value or 99 while processing, otherwise 0), reports
  `cancelling` when the cancel signal exists, and answers with `Cache-Control: no-cache, no-store,
  must-revalidate`, `Pragma: no-cache`, `Expires: 0`.
- Non super admins only see their own operations (404 otherwise); a super admin still needs
  `import-brand` on the route.
- `cancel` writes the `cancel` signal, broadcasts `brand.import.cancelling` then `brand.import.cancelled`,
  and answers 409 `MESSAGE.IMPORT_CANNOT_CANCEL` on a terminal row.
- `download-errors` answers 404 `MESSAGE.IMPORT_NO_ERRORS` when the row has no errors, otherwise an
  XLSX named `failed_brand_import_rows_{id}_{uniqid}.xlsx` with the Sheet/Row/Name (EN)/Name (AR)/Error
  Message columns.
- The job verifies the operation type (marking the row failed with a `system` error), honours a
  pre-existing cancel signal, transitions to `processing` atomically, resolves the workbook across the
  disks, counts rows from the workbook, runs the threshold progress protocol (1 → 2 → 10 → 80 → 99 →
  finalize), imports through the `brands` sheet, writes the terminal row through
  `FinalizesImportOutcome`, and deletes the workbook on the terminal path. Cancellation rolls back the
  brands created in this run before writing the cancelled terminal; an exhausted retry budget writes a
  `system` error and cleans up.
- The row writer: normalized `name_en` is the identity. Both names are required, duplicate names in the
  file are rejected, `status` accepts 1/0/true/false/yes/no/on/off, image URLs must be valid
  http/https. Existing name → update in place when the derived slug is free; new name → create with
  `Str::slug(name_en)` and reject a slug already taken. Images download best-effort, attach to
  `brands-desktop`/`brands-mobile` on the `brands` disk, and never fail an otherwise good brand.
- `BrandsImport` carries the `Maatwebsite\Excel\Concerns\Import` marker that maatwebsite/excel v4
  requires on import objects (the same v4 rule as ADR 0046 for exporters).

## Tests

`tests/Feature/Catalog/BrandImportTest.php` (19 tests, 54 assertions): the 401 and `import-brand`
matrices on all five routes, the sample attachment and its 404, upload + row + stored file + job
dispatch, idempotency replay, the status envelope with its no-cache headers, cancel (pending plus
terminal 409), the error report (404 without errors, XLSX with errors), a full job run over a real
workbook (two brands created, one row rejected as `completed_with_errors`, translations and status
persisted), in-place re-import of an existing brand, and the type-guard failure path.

Full suite: 675 tests / 2423 assertions. PHPStan: no errors. Pint: clean.
