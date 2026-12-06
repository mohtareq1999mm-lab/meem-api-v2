# B8f1 — Invoice module foundation (schema, models, numbering, snapshots)

Part of #134 (B8 orders). First slice of B8f (invoices). No HTTP surface yet.

## Legacy surface

| Layer | Legacy file | Lines |
| --- | --- | --- |
| Schema | `database/migrations/2026_07_16_000001_create_invoice_sequences_table.php` .. `2026_11_11_000002_make_invoices_user_id_nullable.php` (8 migrations) | all |
| Models | `app/Models/Invoice.php`, `InvoiceSequence.php`, `InvoiceTimeline.php` | all |
| State machine | `app/Enums/InvoiceStatus.php` | all |
| Numbering | `app/Services/Invoice/InvoiceNumberService.php` | all |
| Integrity | `app/Services/Invoice/SnapshotIntegrityService.php` | all |
| Timeline | `app/Services/Invoice/InvoiceTimelineService.php` | all |
| Snapshot | `app/Services/Invoice/InvoiceSnapshotService.php` | all |

All files read in full at port time.

## Ported

- New module `Modules/Invoice` (module.json, composer.json, `InvoiceServiceProvider`,
  `RouteServiceProvider`, empty `routes/api.php` for B8f2, entry in `modules_statuses.json`).
- One consolidated migration `2026_12_06_000008_create_invoice_tables.php` with the legacy FINAL shape:
  `invoice_sequences` (composite PK series+year), `invoices` (uuid unique, `order_id` indexed but not unique
  because corrections add a second row, nullable `user_id` for guest orders, snapshot + both hashes, PDF
  tracking, correction/cancellation columns, lifecycle timestamps, `verify_count`, every legacy index) and
  `invoice_timeline` (nullable morph actor, metadata, ip).
- `Modules\Invoice\Enums\InvoiceStatus` — the full state machine with `allowedTransitions()` /
  `canTransitionTo()`.
- `Modules\Invoice\Models\{Invoice, InvoiceSequence, InvoiceTimeline}` — uuid on create, save-time guard
  against an illegal status transition, route key `uuid`, all relations.
- `Modules\Invoice\Services\{InvoiceNumberService, SnapshotIntegrityService, InvoiceTimelineService,
  InvoiceSnapshotService}` — `SERIES-YEAR-000000` numbering under a row lock, key-order-independent
  SHA-256 snapshot hashing, the append-only timeline writers, and the 2.1.0 / schema-3 snapshot builder
  (order, customer, addresses, fulfillment, pickup, items, pricing breakdown, payment, taxes, metadata,
  notes, audit).
- Tests `tests/Feature/Invoice/InvoiceFoundationTest.php` (5 tests, 39 assertions).

## Deviations (numbered)

1. The eight legacy migrations are folded into one consolidated migration, following the same approach the
   orders foundation used. The final shape is preserved, including the dropped unique index on `order_id`
   and the nullable `user_id`.
2. `Invoice::boot()` became `booted()` with early returns; behaviour is identical (uuid on create, transition
   guard on save).
3. `InvoiceSequence` declares `$keyType = 'string'` because its primary key is the `series` string (legacy
   relied on the default `int` and worked only because the key was never cast).
4. The snapshot builder reads `address` defensively (`?? []`) and the governorate name through `data_get`, so
   a phone-only order with no address JSON and no governorate cannot fatal. Legacy had the same intent but
   relied on the column always being an array.
5. `InvoiceTimelineService` resolves the ambient user once and records `getAuthIdentifier()`; legacy used
   `$request?->user()?->id`. Same values, no nullsafe on a non-nullable request.
6. `InvoiceService` (generate/verify/correct/cancel), the six snapshot validators, the PDF job and every HTTP
   endpoint are NOT in this ticket: B8f2 brings the service + validators, B8f3 the endpoints and the PDF
   pipeline.
7. Adding a module means the composer merge plugin must pick up `Modules/Invoice/composer.json`; CI's
   `composer install` does that automatically, and the local checkout needed one `composer dump-autoload`.
