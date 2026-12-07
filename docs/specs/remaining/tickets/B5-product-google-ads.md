# B5 — Product Google Ads campaigns

Part of #131. Legacy source, read in full at port time:
`app/Http/Controllers/Api/Admin/GoogleAdsController.php` (85 lines),
`app/Services/GoogleAdsCampaignService.php` (243),
`app/Services/GoogleAds/GoogleAdsService.php` (274),
`app/Jobs/PublishGoogleAdJob.php` (65),
`app/Http/Requests/Admin/StoreGoogleAdCampaignRequest.php` (all lines),
`app/Models/GoogleAdCampaign.php` (all lines),
`app/Console/Commands/TestGoogleAdsIntegration.php` (74),
`database/migrations/2026_12_02_140000_create_google_ad_campaigns_table.php`, and
`routes/api.php` lines 393-403.

## Routes

| Method | URL | Middleware | Legacy |
| --- | --- | --- | --- |
| GET | `/api/v1/products/{product}/google-ads` (`whereNumber`) | `api`, `auth:sanctum`, `throttle:admin` | `routes/api.php:396` |
| POST | `/api/v1/products/{product}/google-ads` (`whereNumber`) | same | `routes/api.php:399` |
| PATCH | `/api/v1/google-ads/{adCampaign}/toggle` (`whereNumber`) | same | `routes/api.php:402` |

Names kept (`api.admin.products.google-ads.index`, `.store`, `api.admin.google-ads.toggle`). The legacy
group carries no permission middleware and no `lang` middleware; the port keeps that exactly, in its own
group in `Modules/Marketing/routes/api.php`.

## What was ported

- `Modules\Marketing\Models\GoogleAdCampaign` — the four status constants, fillable/casts and the `product`
  relation.
- The `google_ad_campaigns` table, as one consolidated create migration with the legacy columns, indexes,
  enum status and the cascading `product_id` foreign key.
- `Modules\Marketing\Http\Controllers\Admin\GoogleAdsController` — `index` (campaigns of one product,
  newest first), `store` (validates, resolves `product_url` or builds
  `{frontend_url}/products/{slug}`, creates the row as `PROCESSING`, dispatches the publish job, 202),
  `toggleStatus` (422 with the exception message on any failure).
- `Modules\Marketing\Http\Requests\Admin\StoreGoogleAdCampaignRequest` — same rules (budget ≥ 1,
  3-15 headlines of ≤ 30 chars, 2-4 descriptions of ≤ 90 chars, optional `product_url`).
- `Modules\Marketing\Jobs\PublishGoogleAdJob` — `tries = 3`, `timeout = 120`, `QueueName::medium()`,
  the same five-column success write and the same `failed()` handler (status `FAILED`, message truncated
  to 2000 chars).
- `Modules\Marketing\Services\GoogleAds\GoogleAdsCampaignService` — the five-step publish sequence
  (budget → PAUSED Search campaign → ad group → responsive search ad → enable) and the ENABLED/PAUSED
  toggle, both exactly as legacy ordered them.
- `Modules\Marketing\Services\GoogleAds\GoogleAdsService` — config resolution
  (`google.ads.*`, customer-id normalization to ten digits, `services.google_ads.customer_id` fallback in
  the campaign service), the access-token exchange, and every operation legacy exposed
  (`createSearchCampaign`, `updateCampaignStatus`, `updateCampaignBudget`, `listCampaigns`) plus the
  granular steps the campaign service needs.

## Deviations

- **D1** — transport. Legacy built a `googleads/google-ads-php` (V25 protobuf) client over gRPC or REST.
  That package is not a dependency of this application, and the repository's dependency graph is not
  changed by a feature ticket. The port issues the same Google Ads REST operations directly
  (`customers/{id}/{service}:mutate` and `customers/{id}/googleAds:searchStream`) with the same request
  bodies, the same operation order, the same `developer-token` / `login-customer-id` headers and the same
  returned resource names. Behaviour with credentials present is the same sequence of API calls; the
  protobuf layer is gone. If the SDK is ever added, `GoogleAdsService` is the only file that changes.
- **D2** — `google.ads.enabled` is now a real kill switch. Legacy config carried the flag and the legacy
  service never read it. The port checks it first in `client()`, `getAccessToken()` and `getCustomerId()`,
  so with the shipped default (`GOOGLE_ADS_ENABLED` unset) every call fails closed with a clear message
  before any HTTP request is attempted. This is the owner's "port it dark, fails closed safely with no
  keys" decision made mechanical, and it can only make the integration safer.
- **D3** — the OAuth access token is cached (`google-ads:access-token:{sha1}`, TTL `expires_in - 60`, floor
  60s) and reused across calls. Legacy rebuilt the client per call; the cache only avoids redundant token
  exchanges, never changes a mutation.
- **D4** — error surfacing. Legacy let `GoogleAdsException` (SDK) propagate; the port throws
  `RuntimeException` with the HTTP status and the API's `error.message` (truncated to 500 chars) for a
  failed call, and keeps `InvalidArgumentException` for local validation (unsupported status, non-positive
  budget, malformed customer id). The job's `failed()` handler and the toggle's 422 catch behave the same.
- **D5** — the v2 config's `google.ads.safety.*` knobs (test-mode-only, validate-only default, forced
  PAUSED statuses, allowed test customer ids) are **not** consulted, exactly as legacy did not consult
  them. Wiring them would change behaviour (it would stop the publish sequence from enabling the
  campaign), so it is left as an explicit follow-up rather than silently applied. Raised to Main.
- **D6** — `app/Console/Commands/TestGoogleAdsIntegration.php` (`google-ads:test`) is **not** ported: it is
  an interactive live-verification command that types against the SDK's `GoogleAdsException` and would need
  the dependency D1 rules out. No route, job or test depends on it.
- **D7** — the legacy `hasTable()` guard in the migration is dropped (migrations run once in v2) and the
  table is created by a single consolidated migration, the v2 convention.

## Tests

`tests/Feature/Marketing/ProductGoogleAdsTest.php` (prefix `gad`, 7 tests / 44 assertions): all three routes
reject anonymous callers; the listing returns only one product's campaigns newest first and 404s an unknown
product; the store endpoint validates the payload, creates the row as `PROCESSING` with the derived
`product_url` and pushes the job; the job fails closed with the integration disabled, recording `FAILED` and
the reason on the row and leaving the Google ids empty; the toggle 422s for an unpublished campaign and
while dark without touching the stored status; with configuration present and HTTP faked, a publish runs the
five operations in order (budget 50.00 → `amountMicros` `50000000` and `explicitlyShared` false, campaign
created `PAUSED` with the developer-token and login-customer-id headers, campaign then enabled with
`updateMask: status`, ad group ad carrying the product URL and three headlines) and stores every resource
name with status `ENABLED`; a toggle flips ENABLED → PAUSED → ENABLED against
`customers/{id}/campaigns/555`.

Full suite: 1739 tests green locally (only `tests/Unit/EnvironmentTest.php` fails locally, it asserts
PHP ≥ 8.5 and the local runtime is 8.4; CI runs 8.5). Cold PHPStan level 5 clean, Pint clean.
