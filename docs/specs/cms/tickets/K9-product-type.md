# K9: product-type vocabulary route

Closes #106. Module: `Modules/Product`.

## Route ported (1)

`GET v1/product-type` inside the admin group (`auth:sanctum` + `throttle:admin` + `lang`), legacy `Rest/Routes.php` lines 395-414. No permission gate. Returns a raw map of nine keys (no `apiResponse` envelope) with `message.PRODUCT_TYPE.*` translated for the request language.

## Port log

| v2 | Legacy |
| --- | --- |
| `Modules/Product/app/Http/Controllers/ProductTypeController.php` | closure at `Rest/Routes.php` 395-414 |
| lang keys `PRODUCT_TYPE.*` | already present in `lang/{en,ar}/message.php` |

## Deviations

1. Invokable controller instead of a closure so the route-parity gate can attribute it to a module. Same response.

## Verification

`tests/Feature/Product/ProductTypeRouteTest.php`.
