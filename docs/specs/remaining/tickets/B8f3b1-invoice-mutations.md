# B8f3b1 — Invoice mutations, credit/debit notes and the InvoiceCreated event

Part of #134 (B8 orders). Fourth slice of B8f (invoices). No PDF rendering in this ticket.

## Legacy surface

| Layer | Legacy file | Lines |
| --- | --- | --- |
| Controller | `app/Http/Controllers/Api/InvoiceController.php` — `correct`, `cancel`, `issueDebitNote` | 306-369 |
| Service | `app/Services/Invoice/InvoiceService.php` — `correctInvoice`, `cancelInvoice` | 114-215 |
| Service | `app/Services/Invoice/CreditNoteService.php` | all |
| Service | `app/Services/Invoice/DebitNoteService.php` | all |
| Models | `app/Models/{CreditNote,DebitNote}.php` | all |
| Migrations | `database/migrations/2026_07_28_000002_create_credit_notes_table.php`, `..._000003_create_debit_notes_table.php` | all |
| Requests | `app/Http/Requests/Invoice/{CorrectInvoiceRequest,DebitNoteRequest}.php` | all |
| Event | `app/Events/InvoiceCreated.php` | all |
| Routes | `packages/marvel/src/Rest/Routes.php` | 508-510 |

All files read in full at port time.

## Ported

- `Modules\Invoice\Models\{CreditNote, DebitNote}` with the legacy columns, uuid on create, `line_items`
  array cast and the `invoice` / `createdBy` (plus `refundTransaction` on credit notes) relations.
- One consolidated migration `2026_12_06_000009_create_invoice_note_tables.php` with both legacy tables,
  their foreign keys (`invoice_id` restrict, `refund_transaction_id` / `created_by` null-on-delete) and their
  named indexes.
- `Modules\Invoice\Services\CreditNoteService` (`generateForRefund`, `generateForCancellation`) and
  `Modules\Invoice\Services\DebitNoteService::generate`, both drawing the `CN` / `DN` series from the shared
  `InvoiceNumberService` inside a transaction.
- `Modules\Invoice\Events\InvoiceCreated`, dispatched after commit from `InvoiceService::generateFromOrder()`
  and `InvoiceService::correctInvoice()` — same as legacy's `DB::afterCommit`.
- `CorrectInvoiceRequest` and `DebitNoteRequest` with the legacy rule sets verbatim.
- `AdminInvoiceController::correct` (200 + `MESSAGE.INVOICE_CORRECTED`, `ModelNotFoundException` rethrown as
  404, `RuntimeException` mapped to 422 with its own message), `cancel` (inline `reason` validation, same
  mapping) and `issueDebitNote` (status allowlist `generated|ready|verified|downloaded|printed`, 422 with
  `ERROR.INVOICE_DEBIT_NOTE_NOT_ALLOWED` otherwise, 201 with the raw note).
- Routes `POST api/v1/invoices/{id}/correct`, `/{id}/cancel`, `/{id}/debit-note` behind
  `permission:correct-invoice`, `permission:cancel-invoice`, `permission:issue-debit-note`.
- `Invoice::creditNotes()` / `debitNotes()` relations and the `credit_notes_summary` /
  `debit_notes_summary` blocks back in `AdminInvoiceResource`.
- Tests `tests/Feature/Invoice/InvoiceMutationsTest.php` (10 tests): the auth + permission matrix, the full
  correction side effects, the correction validation matrix, the double-correct / cancelled / missing guards,
  cancellation with its idempotent rejection, the debit-note series and its guards, both credit-note entry
  points, and the `InvoiceCreated` dispatch for a generated invoice and its correction.

## Deviations (numbered)

1. The two legacy note migrations are folded into one migration, same approach as the rest of B8f.
2. `InvoiceCreated` is dispatched but `GenerateInvoicePdfJob` is NOT dispatched yet: the job needs a renderer
   and the engine decision landed in B8f3b2 (mPDF + Noto Naskh Arabic, per the owner's pick-best grant). The
   dispatch site is the same `DB::afterCommit` block legacy used, so B8f3b2 adds one line per site.
3. `AdminInvoiceController` takes `InvoiceService` and `DebitNoteService` only. Legacy also injected
   `InvoiceTimelineService`, but the mutations never call it (the service records its own timeline entries);
   the download paths that do use it live in `CustomerInvoiceController`.
4. `POST {id}/regenerate` is not here: it needs the job and lands in B8f3b2.
5. `CreditNoteService` has no HTTP surface in legacy and none here: it is called from the refund flow
   (`generateForRefund`) and from cancellation (`generateForCancellation`). The refund caller arrives with B7.
