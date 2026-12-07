# B9c8 — fulfillment lifecycle service

Part of #135 (B9c WMS remainder). Legacy source, read in full at port time:
`app/Services/Fulfillment/FulfillmentService.php` (738 lines).

## What was ported

`Modules\Warehouse\Services\FulfillmentService` — verbatim:

- `automaticReleaseKey()` / `isAutomaticKey()`: the reserved `auto-release-order-{id}` namespace and its anchored
  pattern.
- `releaseForOrder()`: keyed replay, the locked order read, `assertReleasable()`, warehouse resolution, the
  OF-001 automatic-key convergence (an automatic or keyless release adopts an existing pending/active row
  instead of opening a duplicate, NULL-only key adoption), the P2-3 single-warehouse guard for non-split
  releases, the WAREHOUSE-WORKFLOW-SWITCH refusal before any new row exists, creation, key stamping, and the
  after-commit `released` announce.
- `assertReleasable()`: closed orders refused; deferred methods (`cod`, `pay_at_cashier`) need `active` or
  `committed` inventory; capture methods need `payment-success` + `committed` inventory.
- `createFromOrder()`: ACTIVE-default/explicit warehouse resolution, fulfillment-number minting, the write-once
  warehouse identity snapshot through `forceFill`, the guarded workflow-version pin, the D1 digital-line filter,
  per-line location allocation with the partial-allocation fallback path (including the `PLACEMENT_MISMATCH`
  error-level log and the per-placement distribution), and the `no_physical` refusal that rolls the header back.
- `updateStatus()`: thin delegation to `FulfillmentTransition`.
- `cancelFulfillment()`: reason required; the locked-row guards for a live shipment (P7-4), sealed packages and
  packed tasks (P7-6); the transition with actor context; the `cancelled_by`/`cancel_source` audit (P7-8); the
  P5-3 parent-batch cancellation through `BatchPickingService::cancelBatch()`; the picking-task skip with claim
  clearing (P7-3); open-package voiding through `PackingService::voidOpenPackagesForFulfillment()` before the
  packing-task mass cancel; and the leftover-packed race report.
- `assignToUser()`: first-winner-wins under lock with the `already_assigned` refusal.
- `assignPlacement()`: the picked/open-task guards, product and exact-SKU match, warehouse agreement, the
  active-and-placeable location rule, the placement consistency assertion, and the item-only write (no
  inventory authority touched).
- `generateFulfillmentNumber()`, `determinePriority()`.

## Deviations

- **D1** — namespaces: `App\Services\Fulfillment\*` → `Modules\Warehouse\Services\*`,
  `App\Models\Fulfillment\*` → `Modules\Warehouse\Models\*`, `Marvel\Database\Models\Order` →
  `Modules\Order\Models\Order`, `Marvel\Enums\ItemType` → `App\Enums\ItemType`, `App\Models\Shipment` →
  `Modules\Order\Models\Shipment`.
- **D2** — the service layer lands in this PR and the HTTP surface (`FulfillmentController`, its form requests
  and resources, and the seven `v1/admin/fulfillments` routes) lands in the immediately following ticket
  B9c8b, so each stays reviewable on its own. Nothing in the service depends on the controller.
- **D3** — one scoped, commented `phpstan.neon` ignore keeps the legacy `$location->type === null` placement
  guard, which the ported model documents as non-nullable.

## Tests

`tests/Feature/Warehouse/FulfillmentServiceTest.php` (prefix `fsv`, 10 tests / 62 assertions): release with
allocation and snapshot, key/pending/automatic convergence with the no-overwrite rule, the unreleasable and
second-warehouse refusals, the deferred-method path, digital-line filtering plus the `no_physical` refusal, the
partial-allocation fallback, operational cancellation with picking-task skipping, claim clearing, package
voiding and packing-task cancellation, the three cancellation refusals (live shipment, sealed package, packed
task), assignment first-winner-wins, the full placement-hint guard chain, and the transition delegation.
