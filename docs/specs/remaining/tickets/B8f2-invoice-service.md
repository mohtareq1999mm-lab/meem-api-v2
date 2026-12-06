# B8f2 — Invoice service and snapshot validators

Part of #134 (B8 orders). Second slice of B8f (invoices). No HTTP surface yet.

## Legacy surface

| Layer | Legacy file | Lines |
| --- | --- | --- |
| Contract | `app/Contracts/Services/Invoice/SnapshotValidatorInterface.php` | all |
| Aggregator | `app/Services/Invoice/InvoiceSnapshotValidator.php` | 1-22 |
| Validators | `app/Services/Invoice/Validators/StructureValidator.php` | 1-73 |
| Validators | `app/Services/Invoice/Validators/SnapshotVersionValidator.php` | 1-31 |
| Validators | `app/Services/Invoice/Validators/MoneyValidator.php` | 1-45 |
| Validators | `app/Services/Invoice/Validators/CurrencyValidator.php` | 1-36 |
| Validators | `app/Services/Invoice/Validators/FinancialInvariantValidator.php` | 1-37 |
| Validators | `app/Services/Invoice/Validators/MetadataValidator.php` | 1-30 |
| Service | `app/Services/Invoice/InvoiceService.php` | 1-215 |

All files read in full at port time.

## Ported

- `Modules\Invoice\Contracts\SnapshotValidatorInterface` — `validate(array $snapshot): void`, throwing
  `SnapshotValidationException`. Same shape as legacy: the rule sees only the snapshot, never the model.
- `Modules\Invoice\Services\InvoiceSnapshotValidator` — runs every bound validator in legacy order
  (structure, version, money, currency, financial invariants, metadata) and lets the first failure surface.
- The six validators under `Modules\Invoice\Services\Validators`, line-for-line parity:
  - `StructureValidator` — required snapshot sections, types, non-empty items, customer/address shape.
  - `SnapshotVersionValidator` — supported `schema_version` / `snapshot_version` only.
  - `MoneyValidator` — every money field present, numeric, non-negative, at most 2 decimals.
  - `CurrencyValidator` — `pricing_breakdown.currency` must be present and in the gateway's
    `payment.gateways.myfatoorah.supported_currencies`, with a hardcoded fallback list for tests/early boot.
  - `FinancialInvariantValidator` — subtotal - promotion - coupon + shipping + fast_shipping_fee must equal
    the declared total within 0.01 (legacy tolerance, kept).
  - `MetadataValidator` — metadata is an array and carries no unknown top-level keys.
- `Modules\Invoice\Exceptions\{SnapshotValidationException, CurrencyMismatchException,
  FinancialInvariantException, UnsupportedSchemaException}` — one base class plus typed children.
- `Modules\Invoice\Services\InvoiceService`, with legacy signatures preserved exactly:
  - `generateFromOrder(Order $order): ?Invoice` — returns the existing invoice when the order already has
    one (idempotent), otherwise builds the snapshot, validates it, allocates the number through
    `InvoiceNumberService`, persists snapshot + both hashes and writes the `created` timeline entry.
  - `verifyInvoice(string $uuid): ?array` — `null` when the uuid is unknown, else
    `['authentic' => bool, 'invoice' => ?Invoice, 'tampered' => bool]`, comparing
    `sha256(snapshot_hash . app.key)` with `hash_equals`.
  - `correctInvoice(int $originalId, array $overrides, string $reason, ?int $adminId = null): Invoice` —
    cancel-and-reissue through the state machine, linking `corrected_from_id`.
  - `cancelInvoice(int $id, string $reason, ?int $adminId = null): Invoice` — legal only from the states the
    enum allows, recording reason, canceller and timestamp plus a timeline entry.
- `InvoiceServiceProvider::register()` binds the validator list in legacy order and the service itself.
- Tests `tests/Feature/Invoice/InvoiceServiceTest.php` (5 tests, 38 assertions): idempotent generation, number
  format, verification hash round-trip and tamper detection, correction chain, cancel guards.

## Deviations (numbered)

1. Legacy threw `Marvel`'s generic exceptions from the service and validators; the port throws typed
   `Modules\Invoice\Exceptions` children of one base `SnapshotValidationException`. Same failure points and
   messages, more specific types.
2. Legacy's `InvoiceSnapshotValidator` collected validators through a variadic constructor. The port takes an
   `array<int, SnapshotValidatorInterface>` bound in the module service provider, so order is explicit and the
   class resolves from the container without reflection.
3. `InvoiceCreated` event dispatch and the PDF render job are NOT in this ticket; they belong to the HTTP/PDF
   slice (B8f3). `generateFromOrder` therefore returns the invoice only.
4. `CreditNoteService` / `DebitNoteService` are NOT ported here; they land with the debit-note endpoint in
   B8f3, their only caller.
5. `verifyInvoice` does not increment `verify_count`; legacy did not either, and the column stays owned by the
   HTTP verify endpoint in B8f3.
6. Method signatures, the 0.01 money tolerance and the `authentic/invoice/tampered` verification array are
   kept exactly as legacy, so B8f3 can serialize them without translation.
