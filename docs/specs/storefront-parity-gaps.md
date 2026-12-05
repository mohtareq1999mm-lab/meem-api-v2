# Storefront parity gaps closed (G3/S3)

The final parity review (`docs/specs/PARITY-REVIEW.md`, section 3) found three live legacy routes
with no v2 equivalent. The owner approved porting the two that belong to already-merged tickets.
This ticket covers those two. The third stays with the orders module.

## Scope

| Route | Legacy | Owning family |
| --- | --- | --- |
| `POST /api/v1/general/currencies/select` | `routes/api.php` line 132 | Geo+Currency |
| `GET /api/v1/general/fast-shipping/status` | `routes/api.php` line 127 | Shipping |

Both sit in the legacy `v1/general` group (`api` + `throttle:public-api`, no auth), so both are
public and both are registered the same way in v2.

Not in this ticket:

- `POST /api/v1/general/fast-shipping/checkout` (legacy `routes/api.php` 285). It needs the cart,
  the orders module and `PaymentCheckoutHandler`; it lands with orders.
- `GET /api/v1/general/currencies` (legacy `routes/api.php` 131) and the other storefront reads
  (countries, cities, governorates, pickup locations, ...). Still unported; they are listed in the
  parity review as the storefront surface decision.

## Ported

| v2 | Legacy |
| --- | --- |
| `Modules/Currency/app/Http/Controllers/GeneralCurrencyController.php` | `App\Http\Controllers\Api\Currency\CurrencyController::select` (lines 30-56) |
| `Modules/Currency/app/Http/Requests/SelectCurrencyRequest.php` | `App\Http\Requests\SelectCurrencyRequest` (lines 1-47) |
| `Modules/Shipping/app/Http/Controllers/GeneralFastShippingController.php` | `App\Http\Controllers\Api\General\FastShippingController::status` (lines 25-30) |
| `Modules/Currency/routes/api.php` (storefront block) | `routes/api.php` line 132 |
| `Modules/Shipping/routes/api.php` (storefront block) | `routes/api.php` line 127 |

Behaviour kept:

- `select`: code normalized to upper case in `prepareForValidation`, validated as a 3-character
  active currency code, stored as a user preference only when a Sanctum or session user is present,
  `CurrencyService::forgetEffectiveCode()` after the write, and the `CurrencyResource` payload.
  Guests get the currency back and nothing is stored, exactly as legacy.
- `status`: the repository payload unchanged (`enabled`, `available`, `duration_minutes`, `fee`,
  `opens_at`, `closes_at`, `available_again_at`) wrapped in the standard envelope with
  `FETCH_DATA_SUCCESSFULLY`.

## Second pass: the rest of the merged families' storefront reads

The same audit, re-run after the first two routes landed, showed the storefront reads of the merged
families were still missing (they had been hidden by an admin route with the same path). Ported in
the same ticket:

| Route | Legacy | Ported as |
| --- | --- | --- |
| `GET /api/v1/general/governorates` | `routes/api.php` 115 | `Modules\Geo\Http\Controllers\GeneralGovernorateController@index` |
| `GET /api/v1/general/governorates/{id}` | `routes/api.php` 116 | `...GeneralGovernorateController@show` |
| `GET /api/v1/general/countries` | `routes/api.php` 117 | `Modules\Geo\Http\Controllers\GeneralCountryController@index` |
| `GET /api/v1/general/countries/{id}` | `routes/api.php` 118 | `...GeneralCountryController@show` |
| `GET /api/v1/general/cities` | `routes/api.php` 121 | `Modules\Geo\Http\Controllers\GeneralCityController@index` |
| `GET /api/v1/general/cities/{id}` | `routes/api.php` 122 | `...GeneralCityController@show` |
| `GET /api/v1/general/currencies` | `routes/api.php` 131 | `Modules\Currency\Http\Controllers\GeneralCurrencyController@index` |

All seven keep the legacy shape: `HasCache::remember` per full URL under the frontend resource tag,
`allActive()` for countries and governorates, plain `all()` for cities (no status column), `{id}`
shows with the legacy eager loads (`governorates`, `country` + `shippingPrice`, `governorate`) and a
404 for a missing or inactive record, and `active()` currencies ordered by `sort_order` then `code`.

Re-audit result: no other live route of a merged family is missing. What remains outside v2 belongs
to modules with no ticket (device tokens, notification preferences, notifications history, cart,
orders, coupons, invoices, digital, ...) or is the documented out-of-scope list (google-ads, product
reviews, placements, fast-shipping/checkout).

## Deviations

| # | Deviation | Legacy line |
| --- | --- | --- |
| S1 | `status` reads `FastShippingRepository` directly. Legacy goes through `FastShippingService::getStatus()`, which is a one-line delegate, and v2 has no fast-shipping service facade (the admin settings controller reads the repository directly, shipping S1 / ADR 0038). Payload identical. | `Api/General/FastShippingController.php` 27 |
| S2 | The currency preference service is resolved with `app()` per request instead of injected through the constructor, keeping the legacy method shape. Behaviour identical. | `Api/Currency/CurrencyController.php` 38 |

## Tests

- `tests/Feature/Currency/CurrencySelectTest.php` - 4 tests / 16 assertions: guest selection without
  a token, lower-case normalization, the missing / unknown / inactive / wrong-length 422 matrix, and
  the stored preference for a signed-in caller.
- `tests/Feature/Shipping/FastShippingStatusTest.php` - 3 tests / 18 assertions: guest probe with the
  full payload, disabled settings (`enabled` and `available` false, no `available_again_at`), and the
  repository defaults when no settings row exists.
- `tests/Feature/Geo/StorefrontGeoReadsTest.php` - 4 tests / 12 assertions: active-only country and
  governorate lists, the cities list (no status column), the `{id}` shows and their 404s.
- `tests/Feature/Currency/CurrencyIndexTest.php` - 1 test / 2 assertions: active-only list ordered by
  `sort_order` then `code`.
- The Geo+Currency route parity gate and `docs/specs/geo-currency/routes.md` now pin 41 routes.
