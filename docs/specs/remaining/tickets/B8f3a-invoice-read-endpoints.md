# B8f3a — Invoice read endpoints, resources and PDF streaming

Part of #134 (B8 orders). Third slice of B8f (invoices). Read surface only; the PDF job, regeneration and the
mutations follow in B8f3b.

## Legacy surface

| Layer | Legacy file | Lines |
| --- | --- | --- |
| Controller | `app/Http/Controllers/Api/InvoiceController.php` — `index`, `show`, `showByUuid` | 43-97 |
| Controller | same — `myInvoices`, `verify`, `download`, `view`, signed view/download, helpers | 99-306 |
| Routes (admin) | `packages/marvel/src/Rest/Routes.php` | 501-513 |
| Routes (customer) | `routes/api.php` | 332-348 |
| Resources | `app/Http/Resources/Invoice/` — 8 classes | all |

All files read in full at port time.

## Ported

- `Modules\Invoice\Http\Resources` — all eight legacy resources: `InvoiceResource`, `AdminInvoiceResource`,
  `AdminInvoiceCollection`, `InvoiceCollection`, `CustomerInvoiceResource`, `CustomerInvoiceListResource`,
  `CustomerInvoiceCollection`, `InvoiceSnapshotResource`. Money fields are rounded to 2 decimals, dates are
  ISO-8601, and the customer list resource stays snapshot-free.
- `Modules\Invoice\Http\Controllers\AdminInvoiceController` — `index` (search over invoice number and order
  number, status/order/user/series/currency/from/to filters, sort whitelist falling back to `created_at`,
  `limit` clamped at 100), `show`, `showByUuid`.
- `Modules\Invoice\Http\Controllers\CustomerInvoiceController` — `myInvoices` (own rows only, newest first),
  `verify` (authentic path stamps `verify_count`, `verified_at`, `last_verified_at` and a timeline entry;
  tampered path is 409 with `ERROR.INVOICE_VERIFICATION_FAILED`; unknown uuid is 404), `download` / `view`
  (owner or `view-invoice-download`), the two temporary-signed streaming endpoints, and the shared PDF
  safety + streaming helpers.
- Routes at the legacy URLs: `api/v1/invoices` (index, `{id}`, `uuid/{uuid}`, `verify/{uuid}`,
  `{uuid}/view`, `{uuid}/download`), `api/v1/general/invoices/my-invoices`, and the signed
  `api/v1/general/invoices/{view,download}/{uuid}` pair. Same verbs, param constraints (`whereNumber`,
  `whereUuid`) and throttles (`30,1` on the PDF routes, `5,1` on verify).
- Tests `tests/Feature/Invoice/InvoiceEndpointsTest.php` (13 tests): auth and permission gates, pagination
  envelope, filters and sort fallback, show contract with conditional `download_url`, 404 shapes, the
  snapshot-free customer list with signed URLs, verify happy/tampered/unknown paths, the PDF ownership matrix,
  attachment vs inline streaming, and signed-URL success, tampering, expiry and unknown-uuid paths.

## Deviations (numbered)

1. Legacy had one `InvoiceController` for admin and customer routes. The port splits it into
   `AdminInvoiceController` and `CustomerInvoiceController`; every URL, verb, status code and payload is
   unchanged.
2. Legacy declared the permission gates in the controller constructor with `->middleware()`. The port declares
   them on the routes, which is how every other v2 module gates admin endpoints. The permission names are the
   same (`view-invoices`, `view-invoice`, `view-invoice-download`).
3. The admin invoice routes keep the legacy path `api/v1/invoices`, not `api/v1/admin/invoices`: legacy mounted
   `Rest/Routes.php` at `api/v1`, so the invoice group never had the `admin/` segment. Moving them would break
   every existing client.
4. `AdminInvoiceResource` omits `credit_notes_summary` and `debit_notes_summary` until the note models exist;
   they land with the debit-note endpoint in B8f3b. Every other field, including `qr_content`, `snapshot` and
   the conditional `download_url`, is present.
5. The PDF path guard and the streamed response are factored into `hasSafePdfPath()` and `streamPdf()`; the
   regex, the `..` rejection, the `Content-Type` and the `Content-Disposition` values are identical to legacy.
6. `GET api/v1/general/orders/{orderId}/invoice` (`OrderController::invoiceByOrderId`) is NOT here: it is an
   order-read endpoint and ships with the order surface (B8h). The invoice side it needs
   (`CustomerInvoiceResource`) is in this ticket.
7. The PDF render job, `POST {id}/regenerate`, `POST {id}/correct`, `POST {id}/cancel` and
   `POST {id}/debit-note` are B8f3b, together with `CreditNoteService` / `DebitNoteService`.
