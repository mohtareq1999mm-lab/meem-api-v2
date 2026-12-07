# B9c5 — shared picking engine (claim, confirm, reallocate, sweep)

Part of #135 (B9c WMS remainder). Legacy source, read in full at port time:
`app/Services/Fulfillment/PickingExecutionService.php` (458 lines). Config: `config/fulfillment.php`
(`claim_lease_minutes`, `sweep_limit`).

## What was ported

`Modules\Warehouse\Services\PickingExecutionService` — verbatim:

- `claim()`: row lock, the terminal-state guard (`picked|skipped|cancelled` never reopen, even with override),
  same-worker lease refresh, the free-claim / expired-lease / override gate with the `already_claimed` refusal,
  the `assigned` write with claim/lease stamps, and the item's `pending → picking` progress mark.
- `releaseClaim()`: terminal guard (`release_terminal`), the owner check (`claimed_other`, overridable), and the
  reset to `pending` with the claim columns cleared.
- `confirm()`: row lock, `op_seq` replay short-circuit, the claimed-by checks, location resolution through
  `BarcodeResolver` (`wrong_location`), product/variant resolution (`wrong_product`), the P4-7 placement
  revalidation (product, SKU variant, location activeness/placeability, fulfillment warehouse, placement
  consistency), the quantity bounds (`invalid_quantity`), the partial-vs-complete status/timestamp update, the
  append-only `scan_log`, and the fulfillment item increment with its own picked/picking mark.
- `reallocateTask()`: terminal guard, same-product and exact-SKU target checks, same-warehouse enforcement, the
  active-and-placeable location rule, and the placement/location warehouse agreement.
- `sweepExpiredClaims()` + `releaseIfStillExpired()`: bounded selection, then the P4-5 locked re-check of status,
  expiry and claim identity before releasing, so a stale snapshot releases nothing.
- `reject()`: the audit log line with the scanned evidence, then `PickingValidationException` with a
  machine-stable reason.

## Deviations

- **D1** — namespace placement: `App\Services\Fulfillment\*` → `Modules\Warehouse\Services\*`,
  `App\Exceptions\{PickingValidationException,UnknownBarcodeException}` → `Modules\Warehouse\Exceptions\*`,
  `App\Models\Fulfillment\*` → `Modules\Warehouse\Models\*`.
- **D2** — `config/fulfillment.php` did not exist in v2; it is added with the two legacy keys and the same env
  names (`FULFILLMENT_CLAIM_LEASE_MINUTES`, `FULFILLMENT_SWEEP_LIMIT`) and defaults.
- **D3** — `ProductLocationService::assertConsistent` (already ported in B9b) is injected as `$placements` and
  used exactly as legacy does in the P4-7 revalidation.

## Tests

`tests/Feature/Warehouse/PickingExecutionTest.php` (prefix `pex`, 10 tests / 41 assertions): single-winner claim
with the item moved to picking, second-worker refusal plus same-worker lease refresh, terminal tasks never
reopening (claim and release, both with override), release ownership, partial then completing confirmation with
item mirroring, `op_seq` replay, the wrong-location / wrong-product / over-quantity rejections leaving the task
untouched, the unclaimed confirm refusal, same-warehouse reallocation plus the cross-warehouse refusal, and the
sweeper releasing only the genuinely expired claim.
