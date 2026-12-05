# K5 - Categories import/export (9 routes)

Parity port of the legacy categories import/export half. This ticket closes the
last import/export family in the catalog module; K4 did brands, K6c2/K6c/K6d/K6e
did products.

## Legacy sources (opened at port time)

| Legacy file | Lines |
| --- | --- |
| `packages/marvel/src/Rest/Routes.php` (categories block) | 171-183 |
| `packages/marvel/src/Http/Controllers/CategoryImportController.php` | 1-315 |
| `packages/marvel/src/Http/Controllers/CategoryExportController.php` | 1-186 |
| `packages/marvel/src/Http/Requests/CategoryImportRequest.php` | 1-33 |
| `packages/marvel/src/Http/Requests/CategoryExportRequest.php` | 1-17 |
| `packages/marvel/src/Jobs/ImportCategoriesJob.php` | 1-344 |
| `packages/marvel/src/Jobs/ExportCategoriesJob.php` | 1-253 |
| `packages/marvel/src/Services/Import/CategoryImportService.php` | 1-155 |
| `packages/marvel/src/Services/Import/CategoryRowWriter.php` | 1-536 |
| `packages/marvel/src/Services/Import/CategoryHierarchyLinker.php` | 1-126 |
| `packages/marvel/src/Imports/CategoriesImport.php` | 1-29 |
| `packages/marvel/src/Imports/Sheets/CategoriesSheetImport.php` | 1-30 |
| `packages/marvel/src/Exports/CategoriesExport.php` | 1-129 |
| `packages/marvel/resources/categories/category-import-sample.xlsx` | workbook |

## Routes (legacy Rest/Routes.php 172-180)

Placed after `PUT categories/feature` and before `POST categories/bulk-delete`
and the `categories` apiResource, so single-segment GETs are not swallowed by
`categories/{category}`. Legacy carries the gate on the route (`permission:`
middleware) in addition to the controller constructor; both are ported.

| Method | Path | Name | Gate |
| --- | --- | --- | --- |
| POST | `/api/v1/categories/import` | `admin.categories.import` | `import-category` |
| GET | `/api/v1/categories/import/sample` | `admin.categories.import.sample` | `import-category` |
| GET | `/api/v1/categories/import/{id}` | `admin.categories.import.status` | `import-category` |
| POST | `/api/v1/categories/import/{id}/cancel` | `admin.categories.import.cancel` | `import-category` |
| GET | `/api/v1/categories/import/{id}/download-errors` | `admin.categories.import.download-errors` | `import-category` |
| GET | `/api/v1/categories/export` | `admin.categories.export` | `export-category` |
| GET | `/api/v1/categories/export/{id}` | `admin.categories.export.status` | `export-category` |
| GET | `/api/v1/categories/export/{id}/download` | `admin.categories.export.download` | `export-category` |
| POST | `/api/v1/categories/export/{id}/cancel` | `admin.categories.export.cancel` | `export-category` |

The legacy file has no `POST categories/export` (brands has one), so neither
does v2. That asymmetry is legacy behaviour, not an omission.

## Ported files

| v2 | Legacy |
| --- | --- |
| `Modules/Catalog/app/Http/Controllers/CategoryImportController.php` | `CategoryImportController` |
| `Modules/Catalog/app/Http/Controllers/CategoryExportController.php` | `CategoryExportController` |
| `Modules/Catalog/app/Http/Requests/CategoryImportRequest.php` | `CategoryImportRequest` |
| `Modules/Catalog/app/Http/Requests/CategoryExportRequest.php` | `CategoryExportRequest` |
| `Modules/Catalog/app/Jobs/ImportCategoriesJob.php` | `ImportCategoriesJob` |
| `Modules/Catalog/app/Jobs/ExportCategoriesJob.php` | `ExportCategoriesJob` |
| `Modules/Catalog/app/Imports/CategoriesImport.php` | `CategoriesImport` |
| `Modules/Catalog/app/Imports/Sheets/CategoriesSheetImport.php` | `CategoriesSheetImport` |
| `Modules/Catalog/app/Exports/CategoriesExport.php` | `CategoriesExport` |
| `app/Services/Import/CategoryImportService.php` | `CategoryImportService` |
| `app/Services/Import/CategoryRowWriter.php` | `CategoryRowWriter` |
| `app/Services/Import/CategoryHierarchyLinker.php` | `CategoryHierarchyLinker` |
| `Modules/Catalog/resources/categories/category-import-sample.xlsx` | sample workbook |
| `config/import.php` `samples.category` | legacy `config/marvel.php` import block |

Reused from earlier tickets rather than re-ported: `ImportProgressReporter`,
`RunOutcome`, `ImportRunLifecycle`, `FinalizesImportOutcome` (landed in K4),
`ImportImageDownloader` (K6c2), `OperationHeartbeat`,
`BroadcastsFileOperationProgress`, `Modules/Catalog/Services/CategoryHierarchyService`.

## Behaviour kept from legacy

- Import controller: upload to the `imports` disk, `Import` row, heartbeat
  progress seed, queued broadcast, `ImportCategoriesJob::dispatch`, 202 with
  `import_id`; status envelope with the legacy progress guard chain (terminal
  100, failed/cancelled from the heartbeat, processing `progress ?? 99`, else 0),
  `cancelling` overlay, `no-store` headers; cancel writes the signal, broadcasts,
  flips `pending|processing` to `cancelled` and 409s on a terminal row; error
  report built from `errors` as an XLSX; sample from config.
- Import job: operation-type guard, cancel-signal handling, atomic transition to
  `processing`, row count via PhpSpreadsheet, `excel.transactions.handler` forced
  to `null` for the run, retry/backoff (3 tries, 60/120/240), per-attempt error
  append, terminal writes through `FinalizesImportOutcome`, cache flush on the
  category/product/brand-product tags plus `api_cache_version`.
- Row writer: normalized `name_en` identity map, duplicate-row detection inside
  the file, `status`/`is_featured` boolean parsing, image URL normalization and
  SSRF-screened best-effort download, slug-safety rule on update, ambiguous-name
  and slug-conflict failures, single authoritative success count in
  `attachImages`.
- Hierarchy linker: two-phase parent assignment, missing/ambiguous parent is a
  non-fatal warning (category persists as root), self-parent/cycle rejected
  through `CategoryHierarchyService::ensureHierarchyIsValid`, orphan soft-delete
  plus identity-map cleanup.
- Export: `CategoriesExport` column order and headings, EN/AR translations with
  the raw-original fallback, `parent_name_en` resolved from the level-ordered
  pass, media URLs for `categories-desktop`/`categories-mobile`; export job
  progress broadcasts, ZIP/XLSX validation of the produced file, cancel cleanup,
  terminal failure handling, download gated on `completed`.

## Deviations

| # | Deviation | Legacy line |
| --- | --- | --- |
| S33 | `HomeService::clearCache()` dropped from `invalidateFrontendCaches()` (ADR 0039: v2 has no `HomeService`). The tag flush and `api_cache_version` increment stay. | `ImportCategoriesJob.php:340` |
| S34 | Sample path reads `config('import.samples.category')` instead of the missing `config/marvel.php`. | `CategoryImportController.php:300` |
| S41 | Error report is read through `Storage::disk('local')->path()` instead of `storage_path("app/{$filename}")`, because v2 roots the `local` disk at `storage/app/private`. | `CategoryImportController.php:292` |

Two mechanical adjustments with no behaviour change: the anonymous error-report
exporter carries the `Maatwebsite\Excel\Concerns\Export` marker and a
`collection(): Collection` return type (maatwebsite/excel v4 fatals without
them), and `ImportCategoriesJob` adds the `DeletesImportFile` trait because v2
split `deleteImportFile()` out of `ImportRunLifecycle`.

## Tests

- `tests/Feature/Catalog/CategoryImportTest.php` - 21 tests / 55 assertions:
  401 and `import-category` matrices on all five routes, sample plus its 404,
  upload with row/signal/dispatch, status envelope with `no-store`, ownership
  hiding for a non-super-admin, cancel plus terminal 409, error report 404 and
  XLSX, a full job run creating a parent and child with the Arabic translation
  and `is_featured`, `completed_with_errors` with the failing Excel row number,
  in-place re-import, and the operation-type guard.
- `tests/Feature/Catalog/CategoryExportTest.php` - 13 tests / 39 assertions:
  401 and `export-category` matrices on all four routes, queued export with
  dispatch, a full export run whose workbook headings and rows are read back
  (including `parent_name_en`), status envelope with ownership hiding, download
  409 while pending and 200 when completed, cancel plus terminal 409.
