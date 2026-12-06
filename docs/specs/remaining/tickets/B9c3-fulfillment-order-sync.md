# B9c3 — fulfillment to order convergence (sync service, event, listener)

Part of #135 (B9c WMS remainder). Legacy sources, all read in full at port time:

- `app/Services/Fulfillment/FulfillmentOrderSyncService.php` (332 lines)
- `app/Events/Fulfillment/FulfillmentProgressed.php` (36 lines)
- `app/Listeners/SyncOrderWithFulfillmentProgress.php` (88 lines)

## What was ported

- `Modules\Warehouse\Services\FulfillmentOrderSyncService` — verbatim: the `sync()` walker (`MAX_STEPS = 12`,
  fresh read per iteration, `advanceFulfillment` intents only, illegal transitions logged as visible skips, the
  locked `maybeCompleteOrder` delivered step), the aggregate tier derivation
  (`processing` → `packed` → `shipped` → `out_for_delivery`), the cancelled-fulfillment exclusion, the
  `shipmentsAtOutForDelivery` blocking rules, and the defensive `announce()`.
- `Modules\Warehouse\Events\FulfillmentProgressed` — verbatim, `ShouldDispatchAfterCommit`, readonly
  order/milestone/fulfillment id.
- `Modules\Warehouse\Listeners\SyncOrderWithFulfillmentProgress` — verbatim: high queue, `afterCommit`, 5 tries,
  the 10/30/60/120/300 backoff, the shared `FulfillmentProgressed | PaymentSucceeded` handler and `failed()`.
- Listener registration: `WarehouseServiceProvider::boot()` now binds `FulfillmentProgressed` to the listener.
  v2 had no event listener wiring for this event yet.

## Deviations

- **D1** — namespace placement: `App\Services\Fulfillment\*` → `Modules\Warehouse\Services\*`,
  `App\Events\Fulfillment\*` → `Modules\Warehouse\Events\*`, `App\Listeners\*` → `Modules\Warehouse\Listeners\*`,
  `App\Services\Order\OrderTransitionService` → `Modules\Order\Services\OrderTransitionService`,
  `App\Services\OrderFlow\OrderFlowService` → `Modules\Order\Services\OrderFlowService`,
  `App\Services\Shipment\ShipmentService` → `Modules\Order\Services\ShipmentService`,
  `App\ValueObjects\TransitionActor` → `Modules\Order\ValueObjects\TransitionActor`,
  `Marvel\Database\Models\Order` / `App\Models\Shipment` → `Modules\Order\Models\*`.
- **D2 (corrected)** — the legacy `EventServiceProvider` maps `FulfillmentProgressed` to two listeners and both
  are now registered: `SyncOrderWithFulfillmentProgress` and `CaptureTamaraOnShipment`. The first pass left the
  Tamara listener out as payment-surface work; the owner's standing payment decision (full payment code ported
  verbatim, dark without keys, failing closed) makes leaving it out a parity gap that would only surface once
  real keys exist, so it is ported in full: `App\Listeners\CaptureTamaraOnShipment` (legacy 330 lines), driven
  entirely through `PaymentGatewayFactory` and the ported `TamaraGateway`, with the full-shipment gate, the
  payment-row gates, the invalid-gateway-id guard, the `already exists` dedupe, the `_captures` ledger append
  under the transaction row lock and the bounded retry/`failed()` contract. With no Tamara credentials the
  adapter fails closed, so the listener is inert: it logs the refusal and writes nothing.
- **D3** — `PaymentSucceeded` is already ported in `Modules\Order\Events`; the listener accepts it exactly as
  legacy does, so payment completion and fulfillment milestones share one convergence path.

## Tests

`tests/Feature/Warehouse/FulfillmentOrderSyncTest.php` (prefix `fos`, 7 tests / 11 assertions): the listener is
registered on the module provider, `announce()` dispatches the after-commit event with its payload, a missing
order reports `order_missing` instead of advancing, cancelled and delivered orders are left untouched, an order
with no live fulfillment never advances, cancelled fulfillments are excluded from the aggregate tiers, and a
pending/in-transit shipment does not count as out-for-delivery progress.

## Dark-payment coverage

`tests/Feature/Payment/TamaraShipmentCaptureTest.php` (prefix `tam`, 6 tests / 9 assertions): the listener is
registered on `FulfillmentProgressed`, it stays inert with no Tamara credentials (no ledger entry, no capture
state, gateway id untouched), non-shipped milestones return immediately, a still-packing fulfillment defers the
capture, an order without a captured-eligible Tamara row is skipped, and a cancelled or missing order never
throws.
