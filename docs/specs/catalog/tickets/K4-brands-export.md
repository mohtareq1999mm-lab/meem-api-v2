# K4: Brands export (5 of the 10 brands import/export routes)

Status: export half done (2026-12-05). The import half (legacy `Rest/Routes.php` 160-164:
`brands/import`, `brands/import/sample`, `brands/import/{id}`, `/{id}/cancel`, `/{id}/download-errors`)
is the follow-up half of this ticket, the same split K6c/K6c2 used for products.

## Routes

Legacy `Rest/Routes.php` lines 165-169, admin group (`auth:sanctum`, `throttle:admin`, `lang`),
registered before the `brands` apiResource so `brands/export` is not captured by `brands/{brand}`.
Every method was gated on `export-brand` through the legacy controller constructor; the gate lives on
the routes here (the same v2 convention as S26) and the constructor keeps it too.

| Method | Path | Route name | Permission |
|---|---|---|---|
| GET | `/api/v1/brands/export` | `admin.brands.export` | `export-brand` |
| POST | `/api/v1/brands/export` | `admin.brands.export.post` | `export-brand` |
| GET | `/api/v1/brands/export/{id}` | `admin.brands.export.status` | `export-brand` |
| GET | `/api/v1/brands/export/{id}/download` | `admin.brands.export.download` | `export-brand` |
| POST | `/api/v1/brands/export/{id}/cancel` | `admin.brands.export.cancel` | `export-brand` |

`{id}` carries `whereNumber`, as legacy.

## Port log (legacy `/tmp/catch` to v2)

| Legacy source | Lines | v2 target |
|---|---|---|
| `packages/marvel/src/Http/Controllers/BrandExportController.php` | 1-213 | `Modules/Catalog/app/Http/Controllers/BrandExportController.php` |
| `packages/marvel/src/Exports/BrandsExport.php` | 1-80 | `Modules/Catalog/app/Exports/BrandsExport.php` |
| `packages/marvel/src/Jobs/ExportBrandsJob.php` | 1-283 | `Modules/Catalog/app/Jobs/ExportBrandsJob.php` |

The file-operation foundation (`Import` model, `ImportPolicy`, `FileOperationType`, `FileOperationEvent`,
`OperationHeartbeat`, `BroadcastsFileOperationProgress`, the `imports` disk) shipped with K2b and is
reused unchanged.

## Deviations

None for this half. Two port-level notes:

- `BrandsExport::collection()` declares `: \Illuminate\Support\Collection`. maatwebsite/excel v4
  requires the `FromCollection::collection(): Enumerable` signature; the legacy method was untyped
  and cannot satisfy the interface. Return type only, same values.
- PHPStan keeps a path-scoped ignore for the magic `Brand::status` read and for the legacy
  existence guards inside the job's cleanup blocks (both kept line for line).

## Pinned quirks (each covered by a test)

- `export` creates a `brand-export` operation row with empty `file_path`/`file_name`, status
  `pending`, `created_by` = caller, broadcasts `brand.export.queued` and dispatches `ExportBrandsJob`;
  it answers 202 with `export_id` and `status`.
- A repeated `Idempotency-Key` (or `X-Idempotency-Key`) within 24 hours replays the first export id
  instead of creating a second operation; without the header every call intentionally creates a new
  operation.
- `status` answers a hand-built envelope with `successful_rows`, `error_count`, `completed_at` only
  when the row is terminal, and `Cache-Control: no-cache, no-store, must-revalidate`, `Pragma: no-cache`,
  `Expires: 0`. A cancel signal in flight reports `cancelling`.
- Non super admins only see their own operations (404 otherwise); a super admin still needs
  `export-brand` on the route because the role only widens the ownership scope.
- `download` answers 409 `MESSAGE.EXPORT_NOT_READY` unless the row is `completed`, has a `file_path`
  and the file exists on the `imports` disk; otherwise it serves the XLSX with the spreadsheet
  content type.
- `cancel` writes the `cancel` heartbeat signal, broadcasts `brand.export.cancelling` then
  `brand.export.cancelled`, and answers 409 `MESSAGE.IMPORT_CANNOT_CANCEL` on a terminal row.
- The job verifies the operation type (a mismatch marks the row `failed`), honours a pre-existing
  cancel signal, transitions to `processing` atomically, writes the workbook, verifies the artifact is
  a real XLSX package (ZIP plus `[Content_Types].xml` and `xl/workbook.xml`), deletes the artifact
  when a cancel lands mid-flight, and only then writes the terminal `completed` row with row counts.
  A failure deletes the partial artifact, marks the row `failed` and rethrows; `failed()` repeats the
  terminal write for a `processing` row.
- The workbook has the `brands` sheet with the legacy headings
  `name_en, name_ar, details_en, details_ar, status, image_desktop_url, image_mobile_url`, EN/AR
  translations resolved with the legacy fallback to the raw JSON column, `status` as `0`/`1` and the
  current media URLs for both brand collections.

## Tests

`tests/Feature/Catalog/BrandExportTest.php` (18 tests, 56 assertions): the 401 and `export-brand`
matrices on all five routes, export start plus job dispatch, idempotency replay, the status envelope
and its no-cache headers, ownership scoping with the super-admin view, cancel (pending plus terminal
409), download (409 plus the XLSX attachment), the full job run writing a readable workbook with the
legacy headings and translations, and the type-guard failure path.

Full suite: 656 tests / 2368 assertions. PHPStan: no errors. Pint: clean.
