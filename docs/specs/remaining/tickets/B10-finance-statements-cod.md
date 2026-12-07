# B10 — Finance: COD settlement statements

Part of #136. Legacy source, read in full at port time:
`packages/marvel/src/Rest/Routes.php` lines 747-761,
`app/Http/Controllers/Api/Admin/Finance/CodSettlementController.php` (169 lines),
`app/Services/Settlement/CodSettlementService.php` (1336),
`app/Services/Settlement/SettlementFileImportService.php` (210),
`app/Services/Settlement/SettlementOrderMatcher.php` (149),
`app/Services/Settlement/SettlementParserFactory.php` (32),
`app/Services/Settlement/Parsers/CsvSettlementStatementParser.php` (109),
`app/Services/Settlement/ShipmentCodAdjustmentService.php` (191),
the six `app/Http/Requests/Admin/Finance/*` requests, the three
`app/Http/Resources/Settlement/*` resources, the five settlement models, all ten settlement migrations,
the seven `App\Enums\Cod*` / `SettlementMode` enums, the three settlement exceptions,
`app/Contracts/Settlement/SettlementStatementParser.php`, both settlement DTOs,
`config/settlement.php`, `config/finance.php`, and `lang/{en,ar}/cod_settlement.php`.

## Routes

Prefix `admin/cod-settlements`, group middleware `api`, `auth:sanctum`, `throttle:admin` (legacy group has
no `lang` middleware; the port keeps that). All seven names kept.

| Method | URL | Permission | Legacy |
| --- | --- | --- | --- |
| GET | `/api/v1/admin/cod-settlements/statements` | `cod-settlement.view` | 748 |
| GET | `/api/v1/admin/cod-settlements/statements/{id}` (`whereNumber`) | `cod-settlement.view` | 749 |
| POST | `/api/v1/admin/cod-settlements/statements/import` | `cod-settlement.match` | 754 |
| POST | `/api/v1/admin/cod-settlements/statements/{id}/lines/{lineId}/match` (`whereNumber`) | `cod-settlement.match` | 755 |
| POST | `/api/v1/admin/cod-settlements/statements/{id}/close` (`whereNumber`) | `cod-settlement.close` | 756 |
| POST | `/api/v1/admin/cod-settlements/statements/{id}/accept` (`whereNumber`) | `cod-settlement.accept` | 757 |
| POST | `/api/v1/admin/cod-settlements/statements/{id}/reject` (`whereNumber`) | `cod-settlement.accept` | 758 |

The four permission constants already exist in `App\Enums\Permission` (lines 830-836); no permission is
added or renamed.

## What was ported

- **Module**: `Modules/Finance` (`module.json`, `FinanceServiceProvider`, `RouteServiceProvider`,
  `EventServiceProvider`), enabled in `modules_statuses.json`.
- **Enums** (`Modules\Finance\Enums`): `SettlementMode` (sandbox, production), `CodOverlapRule`,
  `CodStatementAcceptanceStatus`, `CodStatementType`, `CodSettlementMatchMethod`,
  `CodSettlementMatchStatus`, `CodSettlementStatementStatus`.
- **Exceptions**: `CodSettlementPrecisionException`, `AmbiguousSettlementMatchException`,
  `CodSettlementVarianceException` with the same factories and the same messages.
- **Contracts/DTOs**: `SettlementStatementParser`, `SettlementParseResult`, `SettlementImportResult`.
- **Models**: `CodSettlementStatement`, `CodSettlementLine`, `CodSettlementMatchAudit`,
  `SettlementImportFile`, `ShipmentCodAdjustment`.
- **Services**: `SettlementParserFactory` (config-selected default adapter, provider-code lookup),
  `Parsers\CsvSettlementStatementParser` (`order_id,expected,received` header, malformed-row reporting,
  `csv-v1`), `SettlementOrderMatcher`, `SettlementFileImportService` (private storage, SHA-256
  idempotency, MIME/extension/size/UTF-8 validation, deterministic storage path),
  `ShipmentCodAdjustmentService` (append-only adjustment evidence with two-person approval),
  `CodSettlementService` (statement creation with scope lock + duplicate/overlap rules, import by file
  hash, paginated reads, AWB → provider shipment id → order number → order id matching, manual match with
  audit row, closure gated on matched lines plus an approved per-currency variance tolerance and an
  approval reference, explicit acceptance/rejection with supersession).
- **HTTP**: `CodSettlementController` (`index`, `show`, `manualMatch`, `close`, `accept`, `reject`,
  `import`), the six FormRequests with the legacy rules, and the three resources.
- **Migration**: `2026_12_07_000002_create_cod_settlement_tables.php` — the five tables, the
  `orders.order_number` index and the MySQL `chk_cod_line_match_order` CHECK constraint.
- **Config**: `config/settlement.php`, `config/finance.php` (break-glass hours and the per-currency
  variance tolerances), `config/cod_settlement.php`.
- **Lang**: `lang/{en,ar}/cod_settlement.php` copied from legacy unchanged.

No route moves money, calls a provider, or reads a secret. The whole surface writes settlement evidence
and review state only; it never touches payment, order, shipment, fulfillment or inventory state.

## Deviations

- **D1** — namespaces. Legacy `App\Services\Settlement\*`, `App\Http\Controllers\Api\Admin\Finance`,
  `App\Http\Resources\Settlement`, `App\Http\Requests\Admin\Finance`, `App\Models\*`, `App\Enums\Cod*`,
  `App\Exceptions\*`, `App\Contracts\Settlement\*` and `App\DTOs\*` move into `Modules\Finance\*`.
  `Marvel\Traits\ApiResponse` becomes the v2 `App\Traits\ApiResponse` with the same
  `apiResponse($message, $status, $success, $data)` shape. `App\Support\Money\ExactMoney` becomes the v2
  flattened `App\Support\ExactMoney`. Mechanical only.
- **D2** — migrations. Ten legacy incremental migrations are folded into one create migration. The legacy
  set used `after()` column ordering, `information_schema` probes and per-step enum widening, none of
  which survive a fresh schema build; the resulting table shape, indexes, unique keys and CHECK
  constraint are identical.
- **D3** — `config/cod_settlement.php` is new. The legacy service already read
  `config('cod_settlement.scope_lock_timeout', 5)` but no config file existed, so the default was the only
  value. The port ships the file with the same default (5) and an env override; behaviour without the env
  var is unchanged.
- **D4** — `ShipmentCodAdjustmentService::decimalPlacesFor()` now calls
  `App\Support\ExactMoney::currencyDecimalPlaces()` instead of a local `Currency` query. The rule is the
  same: a missing currency row or a precision outside 0-4 throws `CodSettlementPrecisionException`.
- **D5** — `CodSettlementService::providerEventsFor()` returns an array keyed by shipment id instead of an
  Eloquent collection grouped by `shipment_id`. Internal only; callers read the same event groups in the
  same order, and the level-5 static analysis contract needs the plain array.
- **D6** — the `ImportCodSettlementRequest` `max:` rule is derived in kilobytes from
  `settlement.imports.max_bytes` so the validator never rejects a file the service would accept. The
  service keeps the exact byte limit and re-validates extension, MIME and content.
- **D7** — `SettlementOrderMatcher` and `ShipmentCodAdjustmentService` are ported because they are part of
  the legacy settlement layer, but legacy exposes no route for either and no legacy caller reaches them
  (only `Permission::COD_ADJUSTMENT_APPROVE` references the adjustment concept). They stay inert in v2 as
  well; nothing wires them to a route or a listener.

## Tests

`tests/Feature/Finance/CodSettlementRoutesTest.php` (helper prefix `cds`), 8 tests:
token required on every route, per-route permission gating, list filters plus show with lines,
manual match with audit row and 422s, accept/reject idempotency and isolation, closure blocked on
unmatched lines and on unapproved variance then closing a clean statement, import idempotency by file
hash, and rejection of a wrong-extension and a non-statement CSV.

The Accounts parity gate (`tests/Feature/Parity/RouteParityTest.php`) now lists `Finance` among the
modules that own their own spec, the same way Geo, Currency, Shipping and the rest are listed.

## Verification

Pint clean on every touched path, PHPStan level 5 clean on a cold cache, and the full Pest suite green
locally apart from the pre-existing `tests/Unit/EnvironmentTest.php`, which asserts PHP >= 8.5 and only
runs green on the CI image.
