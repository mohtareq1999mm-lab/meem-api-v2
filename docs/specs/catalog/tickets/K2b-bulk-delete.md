# K2b: Categories bulk delete (3 routes) on the file-operation foundation

Status: done (2026-12-04).

## What

The bulk-delete trio split out of K2 (ADR 0043 decision 2), ported from legacy
`CategoryController` lines 223-314 and legacy `Rest/Routes.php` lines 195-197, under the admin
group (`auth:sanctum`, `throttle:admin`, `lang`), all three gated on `permission:delete-category`:

| Method | Path | Route name | Controller |
|---|---|---|---|
| POST | `/api/v1/categories/bulk-delete` | `admin.categories.bulk-delete` | `bulkDelete` |
| GET | `/api/v1/categories/bulk-delete/{id}` | `admin.categories.bulk-delete.status` | `bulkDeleteStatus` |
| POST | `/api/v1/categories/bulk-delete/{id}/cancel` | `admin.categories.bulk-delete.cancel` | `cancelBulkDelete` |

They are registered before the `categories` `apiResource`, in legacy order, so `{category}` never
swallows the `bulk-delete` segment.

The same ticket lands the **file-operation foundation** the trio needs and that K4 (brands
import/export), K5 (categories import/export) and K7 (products import/export) reuse unchanged:
the `imports` table and `Import` model, `FileOperationType` and `ImportStatus` enums,
`OperationHeartbeat` (JSON signal files under `storage/app/imports`), `FileOperationEvent` and
the `BroadcastsFileOperationProgress` trait.

## Port log (legacy source → v2 target)

| Legacy source (`/tmp/catch`) | Lines | v2 target |
|---|---|---|
| `packages/marvel/src/Rest/Routes.php` | 195-197 | `Modules/Catalog/routes/api.php` |
| `packages/marvel/src/Http/Controllers/CategoryController.php` | 223-314 | `Modules/Catalog/app/Http/Controllers/CategoryController.php` |
| `packages/marvel/src/Http/Requests/BulkDeleteCategoriesRequest.php` | 1-42 | `Modules/Catalog/app/Http/Requests/BulkDeleteCategoriesRequest.php` |
| `packages/marvel/src/Jobs/BulkDeleteCategoriesJob.php` | 1-251 | `Modules/Catalog/app/Jobs/BulkDeleteCategoriesJob.php` |
| `packages/marvel/src/Database/Models/Import.php` | 1-189 | `app/Models/Import.php` |
| `packages/marvel/src/Enums/FileOperationType.php` | 1-58 | `app/Enums/FileOperationType.php` |
| `packages/marvel/src/Enums/ImportStatus.php` | 1-16 | `app/Enums/ImportStatus.php` |
| `app/Support/OperationHeartbeat.php` | 1-92 | `app/Support/OperationHeartbeat.php` |
| `app/Events/FileOperationEvent.php` | 1-114 | `app/Events/FileOperationEvent.php` |
| `app/Traits/BroadcastsFileOperationProgress.php` | 1-351 | `app/Traits/BroadcastsFileOperationProgress.php` |
| `database/migrations/2026_06_27_000001_create_imports_table.php` | 1-33 | `database/migrations/2026_12_03_000004_create_imports_table.php` |

`app/` targets are the v2 root `App\` namespace (`app/Support`, `app/Events`, `app/Traits`,
`app/Models`, `app/Enums`) because the layer is shared by every module; the catalog-specific job
and request live in the module.

## Deviations (numbered, owner rule)

| # | Deviation | Legacy reference |
|---|---|---|
| S9 | The file-operation foundation is added to v2 as a shared root-level layer rather than copied into the Catalog module. This is an addition, not a strip: the four tickets that need it (K2b, K4, K5, K7) use one copy, which is what ADR 0043 decision 2 asked for. | `Database/Models/Import.php`; `app/Support/OperationHeartbeat.php`; `app/Events/FileOperationEvent.php`; `app/Traits/BroadcastsFileOperationProgress.php` |
| S10 | `Import::creator()` pointed at `App\Models\User` after the namespace move; it now points at `Modules\Users\Models\User`, which is where the v2 user model lives. Relation name, key (`created_by`) and behaviour are unchanged. | `Database/Models/Import.php` 161-164 |
| S11 | The job's terminal-status branch is written as `if (! empty($errors)) { $status = $successCount > 0 ? 'completed_with_errors' : 'failed'; }` instead of legacy's `if (... && $successCount > 0) ... elseif (... && $successCount === 0)`. Same three outcomes for the same inputs; the rewrite only removes a comparison PHPStan proves is always true. | `Jobs/BulkDeleteCategoriesJob.php` 208-216 |
| S12 | The `imports` table has no `operation_type` column, exactly as legacy's migration, so `Import::hasOperationTypeColumn()` returns false on every write and the model's `operation_type` mirroring is dead code kept for parity with the shared layer. | `2026_06_27_000001_create_imports_table.php` 12-29; `Import.php` 52-95 |

The category import and export routes (legacy `Rest/Routes.php` 185-194) stay out of this ticket;
they are K5.

## Pinned legacy quirks (each covered by a test)

- `bulkDelete` answers **202** with `MESSAGE.CATEGORY_BULK_DELETE_STARTED` and
  `{bulk_delete_id, status}`, creating the `Import` row as `pending` and writing the requested ids
  to the `ids` heartbeat signal before dispatching the job. `file_path`/`file_name` are empty
  strings, not null.
- The request rejects a duplicated id (`ids.*` `distinct`), so the controller's `array_unique` is
  defensive only; `total_rows` is the deduplicated count.
- `bulkDeleteStatus` is a plain `response()->json()` envelope (`status`/`message`/`success`/`data`)
  with `Cache-Control: no-cache, no-store, must-revalidate`, `Pragma: no-cache`, `Expires: 0`.
  Because it bypasses `apiResponse`, the message goes out as the **untranslated constant**
  `MESSAGE.CATEGORY_BULK_DELETE_STATUS_FETCHED`, unlike the two `apiResponse` siblings.
- The progress signal wins over the stored counters (`processed_rows`, `successful_rows`,
  `failed_rows` are read from `progress` when it exists), `errors`/`error_count` come from the
  row, `completed_at` is `null` until a terminal status, and a pending `cancel` signal makes the
  reported status `cancelling` while the row still says `processing`.
- `cancelBulkDelete` writes the `cancel` signal and answers 200 with `cancelling`; on a terminal
  row (`completed`, `completed_with_errors`, `failed`, `cancelled`) it answers **409** with
  `MESSAGE.IMPORT_CANNOT_CANCEL` and writes nothing.
- The job processes ids in chunks of 100, ordered by `level` desc then `id` asc, skips already
  soft-deleted rows as successes, records `CATEGORY_BULK_DELETE_HAS_CHILDREN` for a category that
  still has children (it is not deleted, since categories soft-delete and children survive) and
  `CATEGORY_BULK_DELETE_NOT_FOUND` for an id that vanished between validation and the job.
- Terminal status: no errors → `completed`; some errors with at least one success →
  `completed_with_errors`; errors only → `failed`. A cancel signal seen before or during the run
  ends the job as `cancelled`, and an import already terminal is left untouched.
- Job errors are translated in the app locale (ar outside a request); the two `apiResponse`
  messages follow the admin group's `lang` middleware (en).
- Job queue is `config('queue.queues.medium')`, with `tries = 3`, `timeout = 900` and
  backoff `[30, 60, 120]`, as legacy.

## Tests

`tests/Feature/Catalog/CategoryBulkDeleteTest.php` — 25 tests / 102 assertions: the 401 matrix,
the `delete-category` gate on all three routes, ids validation (missing, empty, non-array,
non-integer, unknown id, duplicated id), the 202 create path (import row, `ids` signal, job
dispatch, no `operation_type` write), 404s on both `{id}` routes, the status envelope with its
no-cache headers and the progress-signal override, the `cancelling` overlay, cancel success and
its 409 matrix, and the job: leaf deletion, the children/not-found error mix, `failed`, a
pre-existing cancel signal, and the already-terminal no-op.

Full suite after this ticket: 505 tests / 1832 assertions, PHPStan level 5 clean, Pint clean.
