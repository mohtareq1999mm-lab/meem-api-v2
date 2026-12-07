# B9c15 — Carrier webhooks + provider polling

Part of #135. Legacy source, read in full at port time:
`app/Http/Controllers/Api/General/ShippingWebhookController.php`,
`app/Services/Shipment/CarrierWebhookVerifier.php` (473 lines),
`app/Services/Shipment/CarrierWebhookRateLimiter.php` (160),
`app/Services/Shipment/ShippingWebhookFingerprint.php` (95),
`app/Services/Shipment/ShippingWebhookInbox.php` (256),
`app/Services/Shipment/ShippingWebhookIngestService.php` (141),
`app/Services/Shipment/ShippingProviderPollingService.php` (265),
`app/Services/Shipment/Providers/UnboundShippingProviderPoller.php`,
`app/Contracts/Shipping/{ShippingProviderPoller,ShipmentNotificationDispatcher}.php`,
`app/Services/Shipment/Contracts/VerifiesCarrierWebhooks.php`,
`app/DTOs/Shipping/{ShippingWebhookIngestResult,CarrierWebhookEvent}.php`,
`app/Enums/Shipping/{ShippingWebhookIngestOutcome,WebhookRateLimitOutcome,ShippingWebhookStatus,ShippingWebhookMatchStatus}.php`,
`app/Exceptions/{InvalidCarrierWebhookPayload,InvalidCarrierWebhookSignature}.php`,
`app/Support/WebhookResponse.php`, `app/Models/Shipping/{ShippingWebhookEvent,ShippingPollCursor}.php`,
`app/Console/Commands/PollShippingProviders.php`, `routes/api.php` lines 163-168, and the four migrations
`2026_11_22_000003_create_shipping_webhook_events_table.php`,
`2026_11_23_000001_add_raw_status_to_shipping_webhook_events.php`,
`2026_11_24_090001_add_match_resolution_to_shipping_webhook_events.php`,
`2026_11_24_000169_create_shipping_poll_cursors_table.php`.

This is the inbound half of the carrier integration: the public webhook endpoint and the scheduled poller
that both feed the same inbox. It is ported **dark** — no carrier credential exists in code or config, the
`null` provider is the only scheme the verifier knows, and with no configured secret every request is
rejected and every poll is a no-op. Nothing here calls a provider directly; polling goes through the
provider registry and the `ShippingProviderPoller` contract.

## What was ported

- `Modules\Order\Http\Controllers\ShippingWebhookController` — the single `__invoke` endpoint. Reads the raw
  body, resolves the provider scheme, rate-limits before any parsing, verifies the signature, fingerprints
  and ingests, then maps the ingest outcome to a status and body. Unknown provider is a 404, an unconfigured
  provider is a 503, a bad signature a 401, a bad payload a 422, a rate-limited caller a 429 with the
  `Retry-After` the limiter computes, and both `accepted` and `duplicate` are 202 (a duplicate is not an
  error to the carrier, exactly as legacy).
- `Modules\Order\Services\Shipment\CarrierWebhookVerifier` — provider-scheme resolution from
  `config('shipping.providers.*.webhook')`, HMAC-SHA256 over the raw body with the `X-Shipping-Signature`
  header, `v1` scheme only, timestamped signatures, a per-provider secret, constant-time comparison, and PII
  redaction of the payload before it is stored.
- `Modules\Order\Services\Shipment\CarrierWebhookRateLimiter` — the fixed-window limiter over
  `shipping.webhook_rate_limit` (`max_attempts`, `decay`), keyed on the resolved client IP, honouring
  `trusted_proxies` for `X-Forwarded-For` (right-to-left, stopping at the first untrusted hop) and returning
  a `retryAfter` for the 429.
- `Modules\Order\Services\Shipment\ShippingWebhookFingerprint` — the versioned fingerprint over the raw
  body (v1 = `APP_KEY`-keyed HMAC by default, v2/v3 from `shipping.webhook_fingerprints`), used for the
  idempotency lookup.
- `Modules\Order\Services\Shipment\ShippingWebhookInbox` — the store: fingerprint lookup, insert-or-return
  under a unique constraint, status transitions (`received → matched | unmatched | failed | ignored`),
  match resolution and notes.
- `Modules\Order\Services\Shipment\ShippingWebhookIngestService` — the orchestration: verify, rate-limit,
  fingerprint, insert, dispatch to the event processor when a shipment is matched, and report one
  `ShippingWebhookIngestResult`.
- `Modules\Order\Services\Shipment\ShippingProviderPollingService` — the poller: per-provider cursor
  (`shipping_poll_cursors`), a batch through the `ShippingProviderPoller` contract, ingest of each returned
  event through the same inbox, cursor advance on success only, and a failure recorded on the cursor without
  advancing it.
- `Modules\Order\Services\Shipment\Providers\UnboundShippingProviderPoller` — the default binding: every
  call returns an empty batch, so the poller is inert until a real provider adapter is bound.
- `App\Contracts\Shipping\ShippingProviderPoller` — the port, unchanged in shape.
- `App\Console\Commands\PollShippingProviders` — the `shipping:poll` command, per-provider and `--all`.
- `Modules\Order\Models\{ShippingWebhookEvent,ShippingPollCursor}` — with the legacy casts, status/match
  helpers, and an immutability guard on the stored snapshot.
- `Modules\Order\Exceptions\{InvalidCarrierWebhookPayload,InvalidCarrierWebhookSignature}`.
- Route `POST v1/shipping/webhooks/{provider}` in `Modules/Order/routes/api.php`, constrained to
  `[a-z0-9_-]+`, named `api.shipping.webhook`, unauthenticated as legacy was.
- Migrations `2026_12_06_000011_create_shipping_webhook_events_table` and
  `2026_12_06_000012_create_shipping_poll_cursors_table`.

## Deviations

- **D1** — namespaces: `App\Http\Controllers\Api\General\ShippingWebhookController` →
  `Modules\Order\Http\Controllers\ShippingWebhookController`; `App\Services\Shipment\*` →
  `Modules\Order\Services\Shipment\*`; `App\DTOs\Shipping\*`, `App\Enums\Shipping\*`, `App\Models\Shipping\*`,
  `App\Exceptions\InvalidCarrierWebhook*` → the same relative paths under `Modules\Order`. The two files that
  are not part of the Order module's own namespace stay where the app already expects them:
  `App\Contracts\Shipping\ShippingProviderPoller` (bound in the module provider) and
  `App\Console\Commands\PollShippingProviders` (auto-discovered by the console kernel).
- **D2** — the legacy webhook inbox was built by four migrations (`create` + `add_raw_status` +
  `add_match_resolution` + the `orders.order_number` index). They are folded into one consolidated create
  migration: the legacy `after()` column ordering and the `information_schema` guards cannot be expressed on
  sqlite, and a fresh module has no deployed rows to alter. Same final column set, same indexes, same
  nullable/default shape.
- **D3** — the legacy `shipping_webhook_events` table carried a MySQL `BEFORE UPDATE` trigger that froze the
  stored payload snapshot. Triggers are not portable across the drivers this app runs on (sqlite in tests,
  MySQL in CI and production), so the guard is enforced at the model instead: `booted()` rejects an update
  that changes the fingerprint, provider, payload or received-at columns. Same protection for every write the
  application makes; a raw SQL update would bypass it, which is recorded here rather than hidden.
- **D4** — `CarrierWebhookRateLimiter::trustedProxies()` called `IpUtils::isValidRange()`, which does not
  exist in the installed Symfony version (it would fatal on the first CIDR entry in
  `SHIPPING_WEBHOOK_TRUSTED_PROXIES`). It is replaced by a local `isValidRange()` that accepts an IPv4 CIDR
  with 0-32 bits or an IPv6 CIDR with 0-128 bits and rejects everything else, keeping the legacy fail-closed
  behaviour (one malformed entry empties the allowlist).
- **D5** — `CarrierWebhookVerifier::redactPiiValue()` is typed `: string`: the legacy method could not return
  null on any branch (PHPStan level 5 proved it), so the loose return type was narrowed rather than carrying a
  dead null path.
- **D6** — no `throttle` middleware on the route. Legacy applied the limit inside the ingest service (it must
  run before parsing and it produces the `Retry-After` value in the 429 body), so the route stays middleware-
  free and `CarrierWebhookRateLimiter` remains the single limiter. Adding Laravel's throttle on top would
  double-count.
- **D7** — `phpstan.neon` carries one new scoped ignore, `catch.neverThrown` on
  `ShippingProviderPollingService`: the legacy poller catches the provider's exception type defensively even
  though the only bound poller cannot throw it. Removing the guard would change behaviour the moment a real
  adapter is bound, so the guard stays and the ignore is scoped to that one file.
- **D8** — deferred, because they belong to domains that are not ported yet:
  `ShippingProviderEventProcessor` (452 lines), `ShippingProviderEvent`, `ShipmentException`,
  `CarrierEvidenceRecorder`, `LinksCarrierReturns` and `ShippingWebhookMatchCorrectionService` all need the
  returns domain, the shipment-exception tables and the shipment status writer that arrive with the returns
  ticket. The ingest service therefore records a matched webhook and leaves the event for the processor to
  pick up; nothing fabricates a shipment transition. `ShipmentNotificationDispatcher` is untouched and stays
  as it is until the processor lands.
- **D9** — `config/shipping.php` and `lang/en/shipping.php` already carried everything this ticket needs
  (`webhook_rate_limit`, `webhook_fingerprints`, `polling`, `exceptions`, and the
  `webhook_accepted|duplicate|invalid_signature|invalid_payload|rate_limited|unavailable` strings), so no
  config or lang file was added. The `null` provider ships with `mode: sandbox` and `enabled: false`, and its
  secret comes only from `SHIPPING_NULL_SANDBOX_WEBHOOK_SECRET`.

## Tests

`tests/Feature/Order/ShippingWebhookTest.php` (prefix `shwh`, 8 tests / 42 assertions): a correctly signed
payload is accepted and stored with its fingerprint, and the same payload replayed is a duplicate with one
row; a missing, malformed or wrong-secret signature is rejected without writing; a signed body that is not a
JSON object is 422 and an unconfigured provider is 503; a trusted-proxy boundary that is not configured fails
closed; the limiter 429s a provider and source IP once the window is spent; a stored row is matched to its
shipment by AWB while an unknown AWB stays unmatched; a bound poller's batch is ingested and the durable
cursor advances; the unbound poller fails closed and records its error on the cursor without advancing it.

Full suite green locally (1698 tests, 8223 assertions; the only failure is `tests/Unit/EnvironmentTest`,
which asserts PHP 8.5 and this box runs 8.4 — CI runs 8.5). Pint clean, PHPStan level 5 clean on a cold cache.
