# B9d2 — Returns domain and carrier-return linking

Part of #135. Legacy source, read in full at port time:
`app/Services/Fulfillment/ReturnService.php` (524 lines),
`app/Services/Fulfillment/CarrierReturnProcessor.php` (37),
`app/Services/Fulfillment/GuestCarrierReturnService.php` (171),
`app/Services/Shipment/CarrierReturnLinkService.php` (154),
`app/Models/Fulfillment/{ReturnRequest,ReturnItem}.php`, and the migrations
`2026_09_22_192635_create_return_requests_table.php`, `2026_09_22_192643_create_return_items_table.php`,
`2026_11_23_000006_add_provider_return_to_return_requests.php`.

The `return_requests` / `return_items` tables and both models were already ported (B9b/B9c13 work) and needed
no schema change; this ticket ports the services that own them. Legacy exposes no HTTP surface for returns: no
route, controller, request or resource references `ReturnService` or either carrier service, so the port adds
none either.

## What was ported

- `Modules\Warehouse\Services\ReturnService` — the whole lifecycle: `createReturnRequest` (requires a shipped
  or delivered fulfillment, generates the `RET-YYYYMMDD-XXXXXXXX` number, snapshots the fulfillment's
  warehouse), `approveReturnRequest` (approval quantities capped at the returned quantity),
  `rejectReturnRequest`, `markAsReceived`, `startInspection`, `inspectReturnItem`, `restockReturnItem`,
  `completeReturnRequest`, `cancelReturnRequest`, `linkCarrierReturn`, `getPendingReturns` and
  `getReturnStatistics`. `restockReturnItem` keeps the full P2-1/Phase 12 order: the restockable guard, the
  duplicate-restock guard, the approved-quantity cap, the cross-warehouse refusal *before* any write, the
  SKU-level occupied-location guard, the central inventory restore first and the placement projection second,
  the SKU-pair unique backstop (reload the winner on 1062, rethrow anything else) and the denormalised
  warehouse guard.
- `Modules\Warehouse\Services\CarrierReturnProcessor` — metadata-only linking, never a lifecycle write.
- `Modules\Warehouse\Services\GuestCarrierReturnService` — a guest order's carrier return is operational
  evidence: the guest-order guard, the provider-event identity guard, the external-id identity guards, the
  "already has a suitable return request" short-circuit, the provider-event dedupe and the JSON notes payload
  with the safe external-id whitelist.
- `Modules\Order\Services\Shipment\CarrierReturnLinkService` — the real `LinksCarrierReturns` implementation,
  replacing the B9d1 placeholder. Parameter validation (positive shipment id, non-empty provider code/mode/
  reference, non-empty external ids, metadata array), the `ReturnService::linkCarrierReturn` call, and
  `CarrierReturnLinkSkipped` when no suitable request exists or the shipment is missing.
- `OrderServiceProvider` now binds `LinksCarrierReturns` to `CarrierReturnLinkService`;
  `NullCarrierReturnLinker` is deleted.

## Deviations

- **D1** — namespaces: `App\Services\Fulfillment\{ReturnService,CarrierReturnProcessor,GuestCarrierReturnService}`
  → `Modules\Warehouse\Services\*`; `App\Services\Shipment\CarrierReturnLinkService` →
  `Modules\Order\Services\Shipment\CarrierReturnLinkService`; `App\Models\Fulfillment\{ReturnRequest,ReturnItem}`
  stay as the already-ported `Modules\Warehouse\Models\*`.
- **D2** — `app(\App\Services\Inventory\InventoryRestoreService::class)` becomes the container-resolved
  `Modules\Order\Services\InventoryRestoreService`. Behaviour is unchanged: the restore is a no-op unless the
  order is in the committed inventory state, exactly as before.
- **D3** — typed relation docblocks were added to the two already-ported models (`ReturnItem::returnRequest/
  orderItem/product/fulfillmentItem`, `ReturnRequest::order/fulfillment/shipment/warehouse/returnItems`). No
  behaviour change; PHPStan level 5 needs the generics to resolve the service's relation reads.
- **D4** — one scoped PHPStan ignore block on `ReturnService` for `function.alreadyNarrowedType` (the legacy
  `is_string($key)` guard over array keys) and `nullsafe.neverNull` (the legacy defensive nullsafe chains over
  `orderItem`/`fulfillmentItem`/`returnRequest`, which exist for rows written before those links were set).
  The code stays as legacy wrote it.
- **D5** — `NullCarrierReturnLinker` (B9d1 D5) is removed now that the real adapter exists; B9d1's doc records
  that it was a placeholder. The provider-event processor needs no change: it already calls the contract and
  catches `CarrierReturnLinkSkipped`.
- **D6** — `getReturnStatistics()` gained an `@return array<string,int>` docblock. No behaviour change.
- **D7** — `CarrierEvidenceRecorder` is **not** ported here, as planned: it needs `ShipmentDeliveryAttempt`,
  `ShipmentPod` and `CodCashEvidenceService`, none of which exist yet. The `RecordsCarrierEvidence` seam keeps
  its no-op binding until the delivery-attempt/POD/COD ticket lands.

## Tests

`tests/Feature/Warehouse/ReturnsDomainTest.php` (prefix `rts`, 8 tests / 66 assertions): a return walks
request → approve (quantity capped at the returned amount) → receive → inspect → restock → complete with the
placement quantity written; a request without a shipped or delivered fulfillment is refused; the
approval/rejection/receive transitions are guarded; an unsafe restock is refused (foreign warehouse before any
write, unsellable condition, quantity over approval, second restock of the same approval); completion is
refused while an item is unrestocked; `linkCarrierReturn` attaches the suitable request, preserves existing
provider metadata keys and refuses a request bound to another shipment or a cancelled one; the container-bound
`LinksCarrierReturns` links end to end and throws `CarrierReturnLinkSkipped` when nothing is suitable while
rejecting bad parameters; a guest carrier return records one `guest_carrier_return` exception with its JSON
notes, dedupes on the provider event and refuses a registered order.

Full suite green locally (1720 tests, 8352 assertions; the only failure is `tests/Unit/EnvironmentTest`,
which asserts PHP 8.5 and this box runs 8.4). Pint clean, PHPStan level 5 clean on a cold cache.
