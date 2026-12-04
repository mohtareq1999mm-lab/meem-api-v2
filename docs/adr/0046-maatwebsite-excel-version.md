# ADR 0046: maatwebsite/excel v4 for the product workbook

Status: accepted (2026-12-04). Context: K6c products export (and the K6c2 import that follows).

## Decision

The product import/export workbook uses `maatwebsite/excel` `^4.0` (resolved 4.0.7), the line that
supports this application's Laravel 13 / PHP 8.5 stack. Legacy pinned `3.1.48` on Laravel 8.

The port keeps the legacy API surface: `Excel::store`, `WithMultipleSheets`, `FromQuery`,
`WithHeadings`, `WithMapping`, `WithTitle`, `WithCustomValueBinder` and `PhpSpreadsheet` readers
all behave as legacy uses them. The two differences found so far:

1. The export class must implement the `Maatwebsite\Excel\Concerns\Export` marker interface
   (`ProductsExport` does).
2. `FromQuery::query()` declares a return type, so every sheet exporter declares
   `Illuminate\Database\Eloquent\Builder` (Eloquent sheets) or `Illuminate\Database\Query\Builder`
   (join sheets).

## Why not hand-roll the workbook

The legacy contract is a nine-sheet XLSX workbook with per-sheet headings, chunked reads,
a value binder that keeps barcodes as text, and streaming exports over large catalogs. Rebuilding
that on top of PhpSpreadsheet directly would be new code with no legacy reference, which the parity
rule rules out.

## Consequences

- One new runtime dependency and its transitive tree (phpoffice/phpspreadsheet, markbaker/*,
  phpoffice/wmf). `composer.lock` records it.
- The generated workbook is byte-compatible in structure with legacy (XLSX, one sheet per key,
  headings from the schema), so the existing admin tooling and the import side keep working.
- The export disk is the private `imports` disk (`storage/app/private/imports`), added in the same
  ticket, matching legacy's `config/filesystems.php` lines 44-48.
