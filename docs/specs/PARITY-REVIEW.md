# Final parity review - meem-api-v2 vs legacy "catch"

Consolidated review of the whole port, run after K5 merged. Covers every ticket that has landed
(Accounts/Auth, Geo+Currency, Shipping, K1, K2, K2b, K3, K6a, K6b, K6c, K6c2, K6d, K6e, K4, K5),
the route surface of the two legacy route files, and the full deviations list.

## Method (and its limits)

1. **Legacy side.** `packages/marvel/src/Rest/Routes.php` and `routes/api.php` parsed with a
   group-prefix-aware reader (`Route::group(['prefix' => ...])` and `Route::prefix(...)`, nested),
   comment lines stripped so the commented-out `attribute-values` (Rest 205) and `shippings`
   (Rest 453) resources are not counted as live routes. 488 live route entries.
2. **v2 side.** `php artisan route:list --json` - the real registered surface, 172 route entries.
3. **Comparison.** Path normalised (`{id}`/`{brand}` -> `{}`), matched on verb + path. Admin and
   public routes compared separately, because several paths exist in both places (`GET countries`
   is an admin apiResource in legacy and also a public storefront read).
4. **Spot checks.** Every family touched by a merged ticket was also diffed family by family, and the
   three unmatched entries were opened in the legacy source by hand.

Limit: this is a static comparison of the route table plus the ticket docs. It proves coverage, not
per-endpoint payload equality; payload parity is what the per-ticket test suites pin.

## 1. Admin surface (the merged tickets)

Every family a merged ticket covers matches legacy exactly, with the exceptions listed in section 3.

| Family | Legacy entries | v2 entries | Missing |
| --- | --- | --- | --- |
| admin-users | 6 | 6 | 0 |
| users | 8 | 11 | 0 |
| address | 1 (apiResource) | 6 | 0 |
| countries | 5 | 8 | 0 |
| cities | 3 | 6 | 0 |
| governorates | 6 | 9 | 0 |
| currencies | 6 | 9 | 1 (`POST currencies/select`, storefront - see 3.1) |
| currency-rates | 1 (apiResource) | 6 | 0 |
| shipping-prices | 1 (apiResource) | 6 | 0 |
| brands | 14 | 17 | 0 |
| categories | 16 | 19 | 0 |
| attributes | 1 (apiResource) | 6 | 0 |
| products | 23 | 21 | 5 (all documented out of scope, section 4) |

Brands 14 -> 17 and categories 16 -> 19 is the apiResource expansion: legacy declares one
`apiResource` line, v2 registers the five REST routes individually. Same surface.

## 2. Public storefront surface

Legacy `routes/api.php` registers 94 public route entries. v2 serves 15 of them: the seven catalog
reads below plus the eight geo/currency/shipping storefront routes ported in
`docs/specs/storefront-parity-gaps.md` (`general/governorates`, `general/countries`, `general/cities`
and their `{id}` shows, `general/currencies`, `general/currencies/select`, `general/fast-shipping/status`).
`general/brands`, `general/brands/{slug}`, `general/brands-products`, `general/categories`,
`general/categories/{slug}`, `general/products`, `general/products/{slug}`.

The other 79 have no public counterpart. They fall into two groups:

- **Storefront reads of merged families:** all ported now - `general/governorates`,
  `general/countries`, `general/cities` and their `{id}` shows, `general/currencies`,
  `general/currencies/select` (Geo+Currency) and `general/fast-shipping/status` (Shipping), see
  `docs/specs/storefront-parity-gaps.md`.
- **Modules with no ticket in this port:** banners, hero, sliders, tags, faqs, content-pages,
  promotions, flash sales, coupons, site-reviews, static-pages, settings, pickup-locations,
  nav-data, order-flows, payment-gateways, checkout webhooks, guest cart/checkout/orders (19
  routes), invoices, shipments/PODs, shipping labels and webhooks, track-order, user devices and
  notification preferences, representative assignments, google-ads.
- **Needs a manual look:** `GET v1/admin/tracking/*` and `POST v1/admin/shipping-outbox/{id}/requeue`
  were classified public by the parser because their group's auth middleware sits on the route line
  rather than the group. Treat them as unverified, not as gaps.

## 3. Gaps found in merged tickets

### 3.1 Three live legacy routes with no v2 equivalent

**Update (storefront-parity-gaps ticket):** the first two rows are now ported, with tests and a
deviation record in `docs/specs/storefront-parity-gaps.md`. The third stays with the orders module.

| Route | Legacy | Owning ticket | Note |
| --- | --- | --- | --- |
| `POST /api/v1/general/currencies/select` | `routes/api.php` 132 | Geo+Currency | `Api\Currency\CurrencyController::select` + `SelectCurrencyRequest` + `UserCurrencyPreferenceService::setUserPreference` + `CurrencyService::forgetEffectiveCode`. All four dependencies already exist in v2 (`Modules/Currency`), so this is a small port. |
| `GET /api/v1/general/fast-shipping/status` | `routes/api.php` 127 | Shipping | `FastShippingService::getStatus()` -> `FastShippingRepository::getStatus()`, which v2 already has (`Modules/Shipping/app/Repositories/FastShippingRepository.php`). Needs a public controller method + route only. |
| `POST /api/v1/general/fast-shipping/checkout` | `routes/api.php` 285 | not ticketed (orders) | Depends on cart, orders and `PaymentCheckoutHandler`. Belongs with the orders module, not with the shipping settings ticket. |

The first two are one-file changes each. They are not silently added here: they need a ticket so the
behaviour gets a test and a deviation record like every other route.

## 4. Documented out of scope (verified present in legacy, deliberately absent in v2)

| Route(s) | Legacy | Recorded in |
| --- | --- | --- |
| `attribute-values` apiResource | Rest 205 (commented out) | K3 doc, spec.md 48 |
| `shippings` apiResource | Rest 453 (commented out) | shipping spec 26, ADR 0040 |
| `users/make-admin`, `add-points` | Rest 390, 392 (commented out) | accounts-auth routes.md 106 |
| `products/{product}/google-ads` GET+POST, `google-ads/{id}/toggle` | api 395-403 | spec.md 47-48, ADR 0041 |
| `products/{id}/placements`, WMS placement sync | Rest 733-735 | K6a S13 |
| `products/{id}/reviews`, `products/reviews/{id}` | api 325-326 | K6a S22 |
| flash sales, sliders, banners, promotions, reviews, wishlists, shops | many | ADR 0041, K6a S14/S16/S23 |

## 5. Deviations, consolidated

Deviation numbers are scoped per ticket document, not global: several tickets have their own S1, S4,
S13, S16, S33, S34 and S41. The per-ticket docs hold the authoritative row with its legacy line
range. This is the index, grouped by the decision behind it.

**Structural decisions (apply to every ticket)**

| ID | Decision | ADR |
| --- | --- | --- |
| K1 S1 / K2 S4 / K3 S4 / K6a S21 | Prettus `BaseRepository` is not ported; repositories are plain classes exposing `query()` / `findOrFail()` | ADR 0024 |
| K2b S9 | The file-operation layer (Import model, OperationHeartbeat, FileOperationEvent, BroadcastsFileOperationProgress) is a shared root layer, not a per-module copy | ADR 0043 |
| K4/K5 S33 | `HomeService::clearCache()` dropped from every cache flush; the tag flush and `api_cache_version` increment stay | ADR 0039 |
| K6c2 S34 / K4 / K5 | Sample paths come from `config/import.php`, because v2 has no `config/marvel.php` | ADR 0041 |
| K6c S36 / K4 / K5 S41 | Import error reports are read through `Storage::disk('local')->path()`, because v2 roots `local` at `storage/app/private` | ADR 0046 |
| K6c S35 / K6d S26 | Import/export permission gates live on the routes instead of the controller constructor (same effective gate) | ticket docs |
| K6a S8 / K2b S4 | `spatie/eloquent-sortable`, `cviebrock/eloquent-sluggable` and `maatwebsite/excel` v4 are installed rather than hand-copied; the `Export` marker and typed `collection()` / `query()` are the v4 requirements | ADR 0042, ADR 0046 |

**Module strips (routed behaviour that v2 does not carry yet)**

| ID | Strip |
| --- | --- |
| K1 S2/S3, K2 S5, K6b | products-through-brand / products-on-category relations - **lifted by K6b** |
| K3 S7 | `AttributeValue::productVariants()` and the `attribute_product` table |
| K6a S13 | WMS locations, productLocations, placement validation and sync |
| K6a S14/S16/S23, K6c2 S25, K6c S30/S31 | banners, sliders, flash sales, promotions: relations, filters, workbook sheets, sync calls |
| K6a S15/S28/S38, K6d S37/S39/S40, K6e | orders module: `ItemTypePolicy` order half, `item_type` immutability guard, `DigitalFulfillmentService::fulfill()`/`allocateLicenseKeys()`/refund interlock, `orderItem.product` eager load, `digital_entitlements` foreign keys |
| K6a S17/S19/S22 | `type_id`/`shop_id`, `related_products`, `reviews` relations, review aggregates and the two review controller methods |
| K6a S20 | `MarvelNotFoundException` replaced by `MarvelException(NOT_FOUND)` (404 preserved) |
| K6a S24/S27 | Path-scoped PHPStan ignores for legacy-shaped storefront code; unused legacy helpers dropped instead of ignored |

**Mechanical, no behaviour change**

| ID | Change |
| --- | --- |
| K2b S11 | Terminal-status branch rewritten as one `if/else` (same three outcomes) |
| K2b S12 | `imports` has no `operation_type` column, exactly as legacy |
| K2b S10 | `Import::creator()` points at `Modules\Users\Models\User` after the namespace move |
| K6c S32 | Dropped a fourth argument the legacy `validateNumeric()` signature ignores |
| K6a S18 | `STOREFRONT_DISPLAY_LIMIT` moved to `ProductService`, aliased by `ProductResource` |
| K6a S32 | Dead argument dropped in the variant row writer |
| K4 / K5 | `ImportBrandsJob` / `ImportCategoriesJob` add the `DeletesImportFile` trait, because v2 split `deleteImportFile()` out of `ImportRunLifecycle` |

## 6. Evidence

- 709 tests / 2517 assertions on the full suite at the K5 merge (`13231d0`).
- Per-ticket suites pin the behaviour each deviation touches; every ticket doc names its own test
  file and counts.
- CI on every merged PR: lint + static analysis (PHPStan level from `phpstan.neon`), secret scan,
  Pest on MySQL 8.4.

## 7. What is left

1. ~~Two small ports from 3.1 (`currencies/select`, `fast-shipping/status`)~~ - done, see
   `docs/specs/storefront-parity-gaps.md`.
2. The public storefront surface in 2: either ticketed module by module, or decided out of scope by
   the owner.
3. Everything in 2's second group has no ticket yet; it is not a defect in what has landed.
