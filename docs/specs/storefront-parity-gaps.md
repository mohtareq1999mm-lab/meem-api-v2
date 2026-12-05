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
