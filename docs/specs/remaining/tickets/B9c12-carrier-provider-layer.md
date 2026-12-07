# B9c12 — carrier provider layer

Part of #135. Legacy source, read in full at port time:
`app/Services/Shipment/CarrierGatewayFactory.php` (556 lines), `CarrierStatusMapper.php` (156),
`ProviderPollingCapabilityResolver.php` (120), `ProviderAssignmentService.php` (239),
`ShipmentManualCorrectionService.php` (59), `Providers/{InternalDeliveryGateway,NullCarrierGateway}.php`,
`app/Support/ProviderCode.php`, `app/Enums/Shipping/*` (14 enums), `app/DTOs/Shipping/*` (15 DTOs),
`app/Services/Shipment/Contracts/*` (12 capability contracts), `app/Exceptions/{CarrierConfigurationException,
ProviderOverrideConflictException}.php`, `app/Models/Shipping/ShipmentManualCorrection.php`,
`database/migrations/2026_11_23_100000_create_shipment_manual_corrections_table.php`, `config/shipping.php`
(243 lines), `config/shipping-retention.php`, `resources/lang/{en,ar}/shipping.php`.

This is the layer the WMS shipment surface stands on. It is ported dark: no carrier credentials exist in
code, the shipped defaults resolve the built-in local `internal` provider, and every unconfigured carrier
fails closed with `CarrierConfigurationException` before any outbound call could be made.

## What was ported

- `App\Support\ProviderCode` — verbatim (the provider-code policy shared by config, override input and
  event mapping).
- `Modules\Order\Enums\Shipping\*` — the 14 legacy shipping enums (capabilities, provider mode, override
  kind, outbox operation types and statuses, webhook ingest/match/status, rate-limit and delivery outcomes).
- `Modules\Order\DTOs\Shipping\*` — the 15 carrier DTOs (gateway context, shipment, label, quote, tracking,
  pickup, return link, bulk result, COD evidence, webhook event, status mapping, polling/webhook results).
- `Modules\Order\Services\Shipment\Contracts\*` — the 12 narrow capability contracts plus
  `CarrierGatewayContract`; there is still no fat "does everything" carrier interface.
- `Modules\Order\Exceptions\{CarrierConfigurationException,ProviderOverrideConflictException}` — verbatim,
  including the fail-closed factories (`unknownProvider`, `disabled`, `missingCredentials`, `mixedModes`,
  `invalidMode`, `modeMismatch`, `missingMappingVersion`, `unverifiedCapability`,
  `missingProductionVerification`, `missingProductionApprovals`, channel/geography/adapter failures, and the
  internal-mode reservations). No message ever carries a credential value.
- `Modules\Order\Services\Shipment\CarrierGatewayFactory` — verbatim: the only place that reads carrier
  config, with single-mode validation, production enablement evidence (verification + recorded approvals),
  credential presence, capability verification, channel/geography allowlists, adapter class checks and a
  context/provider-code consistency check on the instantiated gateway.
- `Modules\Order\Services\Shipment\CarrierStatusMapper` — verbatim versioned raw-status translation. Unknown,
  ambiguous, lost/damaged and invalid-map cases never produce a canonical status; they return the internal
  exception classification the caller must record.
- `Modules\Order\Services\Shipment\ProviderPollingCapabilityResolver` — verbatim polling capability model
  (cursor type, pagination, replay overlap), including the rule that internal mode never resolves polling.
- `Modules\Order\Services\Shipment\ProviderAssignmentService` — verbatim: `resolve()`, `forProvider()` and
  `override()`, with the AWB conflict, the immutable mode snapshot (internal → carrier may be established
  once, cross-environment never), the audit activity snapshot and the non-customer-visible
  `shipment.override` timeline row.
- `Modules\Order\Services\Shipment\ShipmentManualCorrectionService` — verbatim: reason required, status moved
  through `ShipmentService::updateStatus` under the shipment lock with `source = manual_correction`, and the
  correction row linked to the timeline event it produced.
- `Modules\Order\Services\Shipment\Providers\NullCarrierGateway` — verbatim local placeholder (no
  capabilities, no outbound calls).
- `Modules\Order\Models\ShipmentManualCorrection` and the `shipment_manual_corrections` migration.
- `config/shipping.php` and `config/shipping-retention.php` — verbatim. The legacy defaults are already the
  dark configuration: `default_provider = internal`, every external carrier mode block disabled, and
  credentials only ever as env references.
- `lang/{en,ar}/shipping.php` — verbatim.

## Deviations

- **D1** — namespaces: `App\Enums\Shipping\*` → `Modules\Order\Enums\Shipping\*`, `App\DTOs\Shipping\*` →
  `Modules\Order\DTOs\Shipping\*`, `App\Services\Shipment\*` → `Modules\Order\Services\Shipment\*`,
  `App\Exceptions\{CarrierConfigurationException,ProviderOverrideConflictException}` →
  `Modules\Order\Exceptions\*`, `App\Models\Shipping\ShipmentManualCorrection` →
  `Modules\Order\Models\ShipmentManualCorrection`, `App\Models\Shipment` → `Modules\Order\Models\Shipment`,
  `App\Models\OrderTrackingEvent` → `Modules\Order\Models\OrderTrackingEvent`, `App\Models\User` →
  `Modules\Users\Models\User`, `App\ValueObjects\TransitionActor` → `Modules\Order\ValueObjects\TransitionActor`.
  `App\Support\ProviderCode` and `App\Audit\*` keep their legacy namespaces (both already live in `app/`).
- **D2** — `Providers\InternalDeliveryGateway` is deferred to the ticket that ports the fulfillment-scoped
  `ShipmentService` methods: every method it implements delegates back into
  `createForFulfillment`/`dispatch`/`markDelivered`/`cancelShipment`, which do not exist in the v2 service yet
  (its own docblock lists them as deviations 3-7). `Providers\UnboundShippingProviderPoller` is deferred to
  the polling ticket (it needs `App\Contracts\Shipping\ShippingProviderPoller`). Both stay referenced by
  `config/shipping.php`, so building the internal gateway fails closed (`invalidAdapter`) until the adapter
  lands, while assignment still resolves it — `resolve()` never builds a gateway.
- **D3** — the `shipment_manual_corrections` migration is registered as
  `Modules/Order/database/migrations/2026_12_06_000009_create_shipment_manual_corrections_table.php` so it
  runs after the module's shipment tables; the schema is verbatim and the legacy file's UTF-8 BOM was dropped.
- **D4** — scoped PHPStan ignores for the legacy defensive style, kept line for line: `is_string()`/`is_array()`
  guards on values the ported PHPDoc already types (`function.alreadyNarrowedType` in
  `Modules/Order/app/DTOs/Shipping/*` and `Modules/Order/app/Services/Shipment/*`), the `?->value ?? ...` read
  on the delivery-attempt enum and `$user?->name` on the `Authenticatable` contract
  (`nullsafe.neverNull`), and the `Authenticatable::$name` read (`property.notFound` on
  `ProviderAssignmentService`). Behaviour is pinned by the tests below.

## Tests

`tests/Feature/Order/CarrierProviderLayerTest.php` (prefix `cpl`, 6 tests / 39 assertions): an undefined
provider fails closed with the legacy message; the configured local provider resolves with its mode, service
level and mapping version and projects a status read without exposing evidence; the shipped default resolves
the built-in internal provider while building its gateway fails closed until the adapter lands; status
mapping yields the canonical status for a registered raw value and keeps unknown and lost/damaged outcomes as
exceptions; an override demands a reason and refuses a shipment that already carries an AWB; a manual
correction writes its row and moves the shipment status.

Full `tests/Feature/Order` + `tests/Feature/Warehouse` green locally (420 tests, 2429 assertions). Pint clean,
PHPStan level 5 clean on a cold cache with only the scoped ignores above.
