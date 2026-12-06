# ADR 0047 — Invoice PDF font: DejaVu Sans instead of the legacy Segoe UI

- Status: accepted
- Date: 2026-12-06
- Ticket: B8f3b2 (invoice PDF pipeline)

## Context

The legacy invoice PDF (`app/Jobs/GenerateInvoicePdfJob.php`) rendered the `pdf.invoice` blade through mPDF
with a custom font entry named `segoeui`, pointing at `storage/app/fonts/segoeui.ttf` and
`segoeuib.ttf`. Those files lived only on the legacy server: they are not in the repository, and Segoe UI is
not redistributable, so the port cannot ship them.

The replacement had to keep the two properties the legacy font provided: correct Arabic shaping (the invoice
labels are Arabic in `ar`) and Latin coverage for invoice numbers, currency codes and customer data.

## Decision

Use the DejaVu Sans build that ships inside `mpdf/mpdf` (`default_font => dejavusans`). No font files are
vendored, nothing needs provisioning on deploy, and the licence (Bitstream Vera / public domain additions) is
redistributable.

## Alternatives considered

1. **Noto Naskh Arabic** (the first choice). Downloaded both the static Google Fonts build and the variable
   font. mPDF 8.3 cannot load either: the static build crashes its TrueType parser, and both builds throw
   `Mpdf\Exception\FontException: GPOS Lookup Type 5, Format 3 not supported` — mPDF's OTL engine does not
   implement the Arabic mark-positioning lookup these fonts use. With OTL disabled the letters would not join,
   so the font is unusable for Arabic invoices with this engine.
2. **Amiri.** Same `GPOS Lookup Type 5, Format 3` failure.
3. **A different PDF engine** (wkhtmltopdf, Dompdf + Arabic shaping). Out of scope for a parity port and would
   add a binary dependency to every deploy.

## Consequences

- Arabic renders correctly: verified by rendering the real blade in `ar` and inspecting the page (joined
  letters, right-to-left order, bold headings).
- DejaVu Sans is not a Naskh typeface: the invoice looks like a generic sans-serif, not like the legacy Segoe
  UI output. Layout, sizes and colours are unchanged because they come from the blade's CSS.
- Latin and Arabic share one face, so no mPDF substitution pass is needed and mixed strings stay consistent.
- If a Naskh face is required later, the job takes the font from `mpdfConfig()`; swapping it means adding a
  font whose GPOS tables mPDF supports (or upgrading mPDF), not touching the blade.
