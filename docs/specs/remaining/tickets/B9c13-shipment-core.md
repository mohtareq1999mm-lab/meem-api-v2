# B9c13 — shipping outbox and the fulfillment-scoped shipment authority

Part of #135. Legacy source, read in full at port time:
`app/Services/Shipment/ShipmentService.php` (1355 lines), `app/Services/Shipment/Outbox/ShippingOutboxService.php`
(695), `Outbox/CarrierCancellationOutboxProcessor.php` (62), `Outbox/CarrierCancellationOutboxReconciler.php` (53),
`Outbox/{ShippingOutboxProcessor,ShippingOutboxReconciler,DefaultShippingOutboxProcessor,DefaultShippingOutboxReconciler,
ShippingOutboxTarget,ShippingOutboxResult,ShippingOutboxOperation,ShippingOutboxPayload}.php`,
`app/Models/Shipping/ShippingOutbox.php`, `app/Exceptions/ProviderShipmentIdConflictException.php`,
`app/Jobs/Shipping/ProcessShippingOutboxJob.php`, `app/Providers/AppServiceProvider.php` (outbox bindings),
`database/migrations/*shipping_outbox*` (three files), `app/Enums/QueueName.php`.

This closes the shipment authority: the v2 service gains the fulfillment-scoped lifecycle the WMS surface will
call (B9c14), and the durable outbox that makes a provider cancellation survive a crash. Nothing here calls a
carrier. Every provider touch goes through `CarrierGatewayFactory`, and with the shipped dark configuration it
fails closed before an outbound call exists.

## What was ported

- `Modules/Order/database/migrations/2026_12_06_000010_create_shipping_outbox_table.php` — the `shipping_outbox`
  table: operation, aggregate identity, idempotency key, authorized request id, provider code/mode snapshot,
  payload/result JSON, status, attempts, availability and the three timestamps, plus the operation-identity
  unique key, the authorized-request unique key and the recovery/aggregate indexes.
- `Modules/Order/app/Models/ShippingOutbox.php` — verbatim model (fillable set, casts, status scopes,
  `isDue()`/`markProcessing()`/`markProcessed()`/`markFailed()` helpers).
- `Modules/Order/app/Services/Shipment/Outbox/` — the whole outbox seam: the `ShippingOutboxProcessor` and
  `ShippingOutboxReconciler` interfaces, the `Default*` no-op pair (every operation is rejected as
  unsupported, never silently "done"), `ShippingOutboxTarget`, `ShippingOutboxResult`, `ShippingOutboxOperation`
  and `ShippingOutboxPayload`.
- `Modules/Order/app/Services/Shipment/Outbox/ShippingOutboxService.php` — verbatim: `record()` (idempotent
  insert, duplicate delivery returns the existing row), `recordAndDispatch()` (queue after the transaction
  commits), `processById()`, `processOne()` (idempotency-key lookup), `requeue()` (actor + reason required,
  audit row, attempt reset) and `processDue()` (batch recovery of due rows under a lock).
- `Modules/Order/app/Services/Shipment/Outbox/{CarrierCancellationOutboxProcessor,CarrierCancellationOutboxReconciler}.php`
  — the one production pair: cancel the carrier shipment through the factory-built adapter, and reconcile a
  provider lookup for rows whose result is unknown.
- `app/Jobs/Shipping/ProcessShippingOutboxJob.php` — verbatim queue job on the legacy queue name, with the
  legacy retry/backoff.
- `Modules/Order/app/Exceptions/ProviderShipmentIdConflictException.php` — verbatim.
- `Modules/Order/app/Services/Shipment/Providers/InternalDeliveryGateway.php` — restored (B9c12 D2 deferred it
  to exactly this ticket). Its methods now delegate to the fulfillment-scoped service methods below.
- `Modules/Order/app/Services/ShipmentService.php` — extended from 541 to 1379 lines with the legacy
  fulfillment-scoped lifecycle, keeping every existing v2 method and its tests intact:
  `create()` is now fulfillment-aware, and the new surface is `createForFulfillment()`, `dispatch()`,
  `markDelivered()`, `cancelShipment()`, `reconcileExternalBookingResult()`, `bulkCreateForFulfillments()`,
  `bulkDispatch()` and `bulkDeliver()`, plus the private guards the legacy service kept:
  `assertNoActiveShipment`, `assertFulfillmentCreatable`, `assertDispatchablePackages`, `assignmentAttributes`,
  `normalizeProviderShipmentId`, `assertProviderShipmentIdAvailable`, `createTrackedShipment`,
  `activeShipmentForFulfillment`, `replayCanonicalShipment`, `assertExternalBookingReconciled`,
  `assertNoExternalCarrierCallInTransaction` and `recordCancellationOutbox`. The service now takes
  `FulfillmentTransition`, `OrderTransitionService`, `DeliveryCompletionInvariant`, `ProviderAssignmentService`
  and `ShippingOutboxService` as constructor dependencies, the same collaboration set the legacy service had.
- `Modules/Order/app/Providers/OrderServiceProvider.php` — the two production outbox bindings
  (`ShippingOutboxProcessor` → `CarrierCancellationOutboxProcessor`, `ShippingOutboxReconciler` →
  `CarrierCancellationOutboxReconciler`).

Behaviour carried over verbatim, because it is the reason this ticket exists: idempotent replay of a create
against the same fulfillment returns the canonical shipment instead of a second one; a provider shipment id
already bound to another fulfillment is refused with `ProviderShipmentIdConflictException`; dispatch requires
`ready_to_ship` and every package in a dispatchable state, and moves the fulfillment through
`FulfillmentTransition` under the shipment lock; delivery writes the timeline row, mirrors the order and
announces through `FulfillmentOrderSyncService`; a cancellation demands a reason, records the
`cancel_shipment` outbox row inside the same transaction, and never performs an external carrier call inside
that transaction; an external booking that has not been reconciled cannot be treated as dispatched.

## Deviations

- **D1** — namespaces: `App\Services\Shipment\Outbox\*` → `Modules\Order\Services\Shipment\Outbox\*`,
  `App\Models\Shipping\ShippingOutbox` → `Modules\Order\Models\ShippingOutbox`,
  `App\Exceptions\ProviderShipmentIdConflictException` → `Modules\Order\Exceptions\ProviderShipmentIdConflictException`.
  `App\Jobs\Shipping\ProcessShippingOutboxJob` keeps its legacy namespace (the job lives in `app/Jobs`, which
  already exists in v2), and `App\Enums\QueueName`, `App\Support\UniqueViolation`, `App\Audit\*` are reused as is.
- **D2** — the three legacy outbox migrations are folded into one consolidated migration. One of them probes
  `information_schema.statistics` to decide whether an index exists, which is MySQL-only and cannot run under
  the sqlite test connection; the resulting schema (columns, defaults, both unique keys and both indexes) is
  identical. The legacy `down()` order is preserved.
- **D3** — `Providers\InternalDeliveryGateway` is restored here, as B9c12 D2 promised, and registered by
  `config/shipping.php` exactly as before. `Providers\UnboundShippingProviderPoller` stays deferred to the
  polling ticket (it needs `App\Contracts\Shipping\ShippingProviderPoller`, which arrives with webhook
  ingestion). With the internal adapter present, `CarrierGatewayFactory::make('internal')` now builds the
  local gateway instead of failing with `invalidAdapter`; the B9c12 test that asserted that failure is updated
  to assert the built gateway and that it still fails closed when a call names no domain row.
- **D4** — the two interface bindings live in `Modules\Order\app\Providers\OrderServiceProvider::register()`
  rather than the root `AppServiceProvider`, because the interfaces belong to the Order module. The binding
  pair itself is verbatim.
- **D5** — scoped PHPStan ignores for the legacy defensive style, kept line for line:
  `notIdentical.alwaysTrue` in `ShippingOutboxService` (the `$status !== null` guard on
  `RequestException::response()->status()`, which the ported PHPDoc types as `int`) and `nullCoalesce.offset`
  in `ShipmentService` (`$reconciliation['outcome'] ?? ''` on a key the PHPDoc marks required). Behaviour is
  pinned by the tests below.
- **D6** — `config/shipping.php`'s `internal` provider keeps its local marker credential
  (`['local' => 'internal']`) and its `internal://local-delivery` base URL. Neither is a secret and neither
  reaches a network; the factory requires a non-empty credential map, so removing them would make the shipped
  default unresolvable.

## Tests

`tests/Feature/Order/ShipmentCoreTest.php` (prefix `shc`, 6 tests / 33 assertions): a create for a
`ready_to_ship` fulfillment writes the shipment and replays the same canonical shipment on a repeated
idempotency key; a provider shipment id already bound elsewhere is refused, and a fulfillment that is not
creatable is refused; dispatch moves the shipment and its fulfillment to `shipped` and refuses a second
dispatch; the walk to `delivered` writes the timeline row and completes the order mirror; a cancel demands a
reason, records the cancellation outbox row and leaves no external carrier call in the transaction; the bulk
create/dispatch/deliver paths report per row.

`tests/Feature/Order` + `tests/Feature/Warehouse` + `tests/Feature/Payment` green locally (578 tests, 3450
assertions), including the updated `tests/Feature/Order/CarrierProviderLayerTest.php` (D3). Pint clean,
PHPStan level 5 clean on a cold cache with only the scoped ignores above.
