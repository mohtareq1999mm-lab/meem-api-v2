# B9d1 — Shipment exceptions and provider-event evidence

Part of #135. Legacy source, read in full at port time:
`app/Services/Shipment/ShippingProviderEventProcessor.php` (452 lines),
`app/Services/Shipment/ShipmentExceptionService.php` (131),
`app/Services/Shipment/ShippingWebhookMatchCorrectionService.php` (114),
`app/Models/Shipping/{ShippingProviderEvent,ShipmentException}.php`,
`app/Exceptions/{CarrierConfigurationException,CarrierReturnLinkSkipped}.php`,
`app/Services/Shipment/Contracts/LinksCarrierReturns.php`,
migrations `2026_11_23_000002_create_shipping_provider_events_table.php`,
`2026_11_23_100001_add_ordering_fields_to_shipping_provider_events.php`,
`2026_11_23_000003_create_shipment_exceptions_table.php`,
`2026_11_24_000002_add_owner_team_to_shipment_exceptions.php`, and the legacy tests
`tests/Feature/Shipping/{ShippingProviderEventProcessorTest,ShipmentExceptionLifecycleTest}.php`.

This closes B9c15 deviation D8: the webhook inbox now has the processor that turns a stored,
signature-verified delivery into provider-event evidence, an optional canonical shipment transition, and an
operational exception when the event cannot be mapped safely. Nothing here fabricates a transition.

Neither service has an HTTP surface in legacy: no route, controller, request or resource references them, and
no production caller exists either (only the legacy feature tests drive the processor). They are ported as the
same service seams, with the same behaviour, and the ported tests are their driver.

## What was ported

- `Modules\Order\Services\Shipment\ShippingProviderEventProcessor` — accept-once by `webhook_event_id`,
  versioned status mapping through the ported `CarrierStatusMapper`, a mode-mismatch check through
  `CarrierGatewayFactory::assertShipmentMode`, the canonical transition through
  `ShipmentService::updateStatus` with `provider_status_map_version:<version>` as the note, and a
  `ShipmentException` for every fail-closed path: `MODE_MISMATCH`, the mapper's own classification
  (`UNKNOWN_STATUS`, `LOST_OR_DAMAGED`, `AMBIGUOUS_STATUS`, `INVALID_MAPPING_CONFIG`,
  `UNREGISTERED_PROVIDER`), `UNMATCHED_SHIPMENT`, `TERMINAL_STATE_REVERSAL`, `OUT_OF_ORDER_EVENT`, and the
  transition failure path. The #239 numeric ordering tuple is ported as written: latest applied event first,
  then the order timeline baseline, then the shipment baseline, then the missing-timestamp guard.
- `Modules\Order\Services\Shipment\ShipmentExceptionService` — `markInvestigating`, `resolve`, `dismiss`, the
  transition table, the append-only notes (`[status] note` appended to the diagnostic notes that opened the
  exception), `owner_id` on investigation, `resolved_at`/`resolved_by` on resolution or dismissal, the
  warehouse scope through `WarehouseAccess`, and `ModelNotFoundException` (never 403) for an out-of-scope
  actor.
- `Modules\Order\Services\Shipment\ShippingWebhookMatchCorrectionService` — the #161 manual match: notes and a
  real actor are required, only a correctable match status may be corrected, the target shipment must be in
  the actor's warehouse scope, a cross-provider link is refused, `MATCHED_MANUAL` plus an append-only note is
  written, an unlinked provider event is linked, and a replay is delegated to the processor's accept-once
  guard (never a second provider event).
- `Modules\Order\Models\{ShippingProviderEvent,ShipmentException}` with the legacy casts and relations and the
  model-level snapshot guard.
- Migrations `2026_12_06_000013_create_shipping_provider_events_table` and
  `2026_12_06_000014_create_shipment_exceptions_table`.
- `Modules\Order\Exceptions\CarrierReturnLinkSkipped` and the `LinksCarrierReturns` seam already existed in v2;
  both are now used.

## Deviations

- **D1** — namespaces: `App\Services\Shipment\*` → `Modules\Order\Services\Shipment\*`,
  `App\Models\Shipping\{ShippingProviderEvent,ShipmentException}` → `Modules\Order\Models\*`,
  `App\Exceptions\CarrierReturnLinkSkipped` → `Modules\Order\Exceptions\CarrierReturnLinkSkipped`. The
  `CarrierConfigurationException` the processor catches is the one B9c12 already ported to
  `Modules\Order\Exceptions`, not a second copy.
- **D2** — the two provider-event migrations (create + ordering fields) are folded into one create migration,
  and `owner_team` (#191) is folded into the shipment-exceptions create migration. The legacy incremental
  migrations use `after()` column ordering and `hasColumn` probes that sqlite cannot express. Same columns,
  defaults, unique keys and indexes.
- **D3** — the legacy `shipping_provider_events` MySQL `BEFORE UPDATE` trigger that restored the identity and
  payload snapshot is enforced by the model's `updating` guard instead. Same protection for every application
  write; a raw SQL update bypasses it, exactly as recorded for the webhook inbox in B9c15 D3.
- **D4** — the processor's evidence dependency is the ported seam `RecordsCarrierEvidence`, not the concrete
  `CarrierEvidenceRecorder`. The legacy recorder reads the returns domain (`GuestCarrierReturnService`), the
  delivery-attempt and POD tables and the COD cash evidence service, none of which are ported yet, so it
  arrives with those tickets. `NullCarrierEvidenceRecorder` is bound in the meantime: recording is a
  deliberate no-op, which is behaviourally identical to today's state because none of the evidence tables
  exist. The call site keeps the legacy shape, including the `try/catch (\Throwable) { report(...) }` guard
  that keeps evidence from poisoning a normalized transition.
- **D5** — `LinksCarrierReturns` is bound to `NullCarrierReturnLinker`, which throws
  `CarrierReturnLinkSkipped`. That is exactly the legacy "no suitable return request" branch the processor
  catches, so a `returned` status still lands on the shipment and the link is skipped until the returns
  domain is ported. **Superseded in B9d2**, which ports the real `CarrierReturnLinkService` and removes this
  placeholder.
- **D6** — `orderingKey()` reads `received_at` without a null-coalesce: the column is `NOT NULL`, and PHPStan
  proved the legacy `?? 0` unreachable. `occurred_at` keeps its null-coalesce (nullable column).
- **D7** — one scoped PHPStan `notIdentical.alwaysTrue` ignore on `ShippingWebhookMatchCorrectionService`: the
  legacy null-provider guard exists for pre-provider shipments while the inbox column is `NOT NULL`. The guard
  is kept as written rather than removed.
- **D8** — the exception and match-correction services remain service seams with no HTTP surface, matching
  legacy. If the owner wants an operator endpoint later it is a new ticket, not a silent addition here.

## Tests

`tests/Feature/Order/ShippingProviderEventTest.php` (prefix `spev`, 8 tests / 33 assertions): a mapped status
advances the shipment and stamps `applied_at`; an untranslatable status opens a `LOST_OR_DAMAGED` exception
with the operational owner team and an SLA due date while the shipment stays put; an unmatched delivery opens
`UNMATCHED_SHIPMENT`; a mode mismatch is recorded instead of applied; a terminal shipment refuses a reversal;
a transition the lifecycle does not allow becomes `INVALID_MAPPING_CONFIG`; a replay returns the same event
with one row and no second transition; a `returned` status lands with the unported return linker skipped.

`tests/Feature/Order/ShipmentExceptionTest.php` (prefix `shex`, 6 tests / 30 assertions): the open →
investigating → resolved walk keeps the diagnostic notes and never touches the shipment; a reasonless action
and a reopen are refused; a foreign warehouse actor gets `ModelNotFoundException`; an unmatched exception is
reachable only by a global manager; a manual match attaches the shipment, writes `MATCHED_MANUAL` and links
the provider event; a cross-provider link and a reasonless match are refused and leave the row unmatched.

Full suite green locally (1712 tests, 8286 assertions; the only failure is `tests/Unit/EnvironmentTest`,
which asserts PHP 8.5 and this box runs 8.4). Pint clean, PHPStan level 5 clean on a cold cache.
