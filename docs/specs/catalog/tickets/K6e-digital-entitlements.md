# K6e: Digital entitlements (5 routes)

Status: done (2026-12-05). Admin entitlement management: list, show, download-limit override,
revoke and restore. Fulfillment (granting entitlements when an order is delivered) belongs to the
orders module, which is out of scope in v2.

## Routes

Legacy `Rest/Routes.php` lines 291-296, admin group (`auth:sanctum`, `throttle:admin`, `lang`),
registered after the digital-assets block as legacy orders them. All five are gated on
`manage-digital-access`; the controller keeps the legacy constructor middleware, so `index` and
`show` also require `view-orders`.

| Method | Path | Route name | Permission |
|---|---|---|---|
| GET | `/api/v1/digital-entitlements` | `admin.digital-entitlements.index` | `manage-digital-access` + `view-orders` |
| GET | `/api/v1/digital-entitlements/{uuid}` | `admin.digital-entitlements.show` | `manage-digital-access` + `view-orders` |
| PATCH | `/api/v1/digital-entitlements/{uuid}/limit` | `admin.digital-entitlements.limit` | `manage-digital-access` |
| POST | `/api/v1/digital-entitlements/{uuid}/revoke` | `admin.digital-entitlements.revoke` | `manage-digital-access` |
| POST | `/api/v1/digital-entitlements/{uuid}/restore` | `admin.digital-entitlements.restore` | `manage-digital-access` |

`{uuid}` carries `whereUuid`, as legacy.

## Port log (legacy `/tmp/catch` to v2)

| Legacy source | Lines | v2 target |
|---|---|---|
| `packages/marvel/src/Http/Controllers/DigitalEntitlementController.php` | 1-99 | `Modules/Product/app/Http/Controllers/DigitalEntitlementController.php` |
| `packages/marvel/src/Http/Requests/DigitalEntitlementLimitRequest.php` | 1-29 | `Modules/Product/app/Http/Requests/DigitalEntitlementLimitRequest.php` |
| `packages/marvel/src/Http/Resources/DigitalEntitlementResource.php` | 1-34 | `Modules/Product/app/Http/Resources/DigitalEntitlementResource.php` |
| `app/Services/Digital/DigitalEntitlementService.php` | 1-115 | `app/Services/Digital/DigitalEntitlementService.php` |
| `app/Services/Digital/DigitalFulfillmentService.php` | 87-95 (`revoke` only) | `app/Services/Digital/DigitalFulfillmentService.php` (see S39) |

The `DigitalEntitlement` model and its migrations shipped with K6d (S37 there).

## Numbered deviations

| # | Deviation | Legacy |
|---|---|---|
| S39 | `DigitalFulfillmentService` keeps only `revoke()`. `fulfill()`, `allocateLicenseKeys()` and the D7 refund interlock run when an order is delivered and need the orders module; they land with it. The admin revoke path still delegates to this class, so revocation keeps its single authority. | `DigitalFulfillmentService.php` 1-86, 97-149 |
| S40 | The `orderItem.product` eager load and the resource's `product` block are dropped with the orders module (K6d S37 dropped the relation). The `user` block and the `order_id`/`order_product_id` columns stay. | `DigitalEntitlementController.php` 54, 29; `DigitalEntitlementResource.php` 27-30 |

## Pinned quirks (each covered by a test)

- `index` answers the legacy envelope: `data.data` holds the page and `data.meta` carries
  `current_page`, `last_page`, `per_page`, `total`; `per_page` defaults to 25 and the list is ordered
  by `id` descending.
- Filters are `uuid`, `status`, `order_id`, `user_id` and `search`, read from the query string only.
- Legacy quirk kept: the `search` filter is broken. The closure receives the boolean `when`
  condition instead of the term, so the LIKE pattern is always `%1%` and the typed term is ignored.
  Ported line for line; a fix belongs to Phase 2.
- `show` eager loads `user` and 404s for an unknown uuid; a non-UUID segment 404s at the route.
- `limit` is optional and `nullable|integer|min:0|max:4294967295`. Omitting it, `null` and `0` all
  mean unlimited (sentinel 0); the response reports `previous_limit`, `download_limit` and
  `unlimited`. A negative value is a 422.
- `revoke` is idempotent: a second call keeps the original `revoked_at`. It delegates to
  `DigitalFulfillmentService::revoke()`, which flips `status` to `revoked` and stamps `revoked_at`.
- `restore` only acts on a `revoked` row, returning it to `delivered` with `revoked_at` cleared;
  every other state is a silent no-op that still answers 200.
- Each of the three mutations writes an audit snapshot to the `digital-entitlements` log with the
  acting user as causer. Legacy quirk kept: the dotted event name
  (`digital.entitlement.limit_changed`, `.revoked`, `.restored`) does not match the
  `activity.digital_entitlement_*` translation keys, so the stored description is the raw key.

## Tests

`tests/Feature/Product/DigitalEntitlementTest.php` (7 tests): the 401 matrix and the permission
matrix on all five routes (including the `view-orders` requirement on `index`/`show`), pagination and
the meta envelope, every filter plus the search quirk, `show` with its user block and the two 404
paths, the limit override with the unlimited sentinel and the negative-value 422, revoke/restore
idempotency, and the three audit records with their causer and raw-key description.

Full suite: 638 tests / 2312 assertions. PHPStan: no errors. Pint: clean.
