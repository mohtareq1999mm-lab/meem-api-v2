# B8f3b2 — Invoice PDF pipeline and regeneration

Part of #134 (B8 orders). Fifth slice of B8f (invoices). Completes B8f.

## Legacy surface

| Layer | Legacy file | Lines |
| --- | --- | --- |
| Job | `app/Jobs/GenerateInvoicePdfJob.php` | all |
| View | `resources/views/pdf/invoice.blade.php` | all 202 |
| Route | `packages/marvel/src/Rest/Routes.php` — `POST {id}/regenerate` | 507 |
| Controller | `app/Http/Controllers/Api/InvoiceController.php` — `regenerate` | 306-333 |
| Translations | `resources/lang/ar.json` — invoice labels | all invoice keys |

All files read in full at port time.

## Ported

- `mpdf/mpdf ^8.3` added to `composer.json` (the legacy engine).
- `resources/views/pdf/invoice.blade.php` — the legacy blade, byte for byte: header with the correction badge,
  invoice/order details, customer and shipping blocks, the items table with gift markers, the totals block,
  notes, correction reason and footer.
- `resources/lang/ar.json` — the invoice label block from the legacy JSON translations (invoice labels only;
  the product-update keys in that file belong to their own surface).
- `Modules\Invoice\Jobs\GenerateInvoicePdfJob` — same contract as legacy: `tries = 3`, `backoff = [30, 120,
  300]`, `timeout = 120`, dispatched on `config('queue.queues.high')`; writes `invoices/<number>.pdf` on the
  public disk, records status `ready`, `pdf_path`, the md5 `pdf_checksum`, `pdf_generated_at`, increments
  `generation_attempts` and clears `last_generation_error`; on failure it records status `failed`, the
  truncated (1000 char) error, increments the counter and rethrows so the queue retries; `failed()` logs the
  invoice identity and error.
- `POST api/v1/invoices/{id}/regenerate` behind `permission:regenerate-invoice`: only `failed`, `ready` and
  `generated` may regenerate (422 with `ERROR.ERROR_ADDING_ITEMS_TO_ORDER` otherwise), sets
  `pdf_generating`, bumps the attempt counter, clears the last error, records the `pdf_regenerated` timeline
  entry and dispatches the job.
- The job is dispatched after commit from `InvoiceService::generateFromOrder()` and `correctInvoice()`, in the
  same `DB::afterCommit` block that dispatches `InvoiceCreated`, wrapped in the legacy `try/catch report()`.
- Tests `tests/Feature/Invoice/InvoicePdfTest.php` (7 tests): a real mPDF render asserting the stored file,
  the `%PDF-` header and the checksum; the failure bookkeeping (status, counter, error) when the render breaks;
  the job being queued for a generated invoice and for a correction; regeneration from the allowed states; the
  422 guard; and the auth/permission/404 matrix.

## Deviations (numbered)

1. Font: the legacy Segoe UI files were never in the repo and are not redistributable. The approved
   replacement (Noto Naskh Arabic) cannot be loaded by mPDF 8.3 — it throws `GPOS Lookup Type 5, Format 3 not
   supported`, and the static build crashes mPDF's TrueType parser. The port therefore uses the DejaVu Sans
   build bundled with mPDF, which shapes Arabic correctly and covers Latin in one face. Recorded in
   `docs/adr/0047-invoice-pdf-font-substitution.md`; verified by rendering the real blade in `ar` and
   inspecting the page.
2. `storage_path('app/mpdf-temp')` is still the mPDF temp directory (legacy value). It is created by mPDF on
   demand; no deploy step is needed.
3. The blade is kept verbatim, including its `font-family: Arial, DejaVu Sans, sans-serif` declaration: with
   `default_font = dejavusans` mPDF resolves the unknown `Arial` to the default font, exactly as legacy
   resolved it to Segoe UI.
4. The test queue runs jobs inline, so tests that only care about the invoice service call `Queue::fake()`
   before generating; the PDF tests exercise the real render.
