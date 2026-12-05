# Geo + Currency routes — PARITY port (41/41)

Every legacy route in this layer is ported as-is: same URL, same verb, same
controller action. No routes dropped, none added. Improvements are Phase 2 and
change nothing now.

Legacy URL prefix: all Marvel REST routes are served under `/api/v1`
(`packages/marvel/src/Rest/Routes.php`). Line numbers below refer to that file
in the legacy repo. Both modules sit inside the legacy admin group
(`auth:sanctum`, `throttle:admin`, `lang`).

Rows 34-41 are the public storefront reads and selection (legacy `routes/api.php` 115-122 and
131-132, `v1/general` group with `api` + `throttle:public-api`, no auth); every other row is an
admin route from `Rest/Routes.php`.

`tests/Feature/Parity/GeoCurrencyRouteParityTest.php` reads this table and fails
if it drifts from the registered route list, so the doc and the code cannot
disagree.

| # | Method | URL | Controller@method | Legacy line |
|---|---|---|---|---|
| 1 | GET | /api/v1/countries | CountryController@index | 222 |
| 2 | POST | /api/v1/countries | CountryController@store | 222 |
| 3 | GET | /api/v1/countries/{country} | CountryController@show | 222 |
| 4 | PATCH/PUT | /api/v1/countries/{country} | CountryController@update | 222 |
| 5 | DELETE | /api/v1/countries/{country} | CountryController@destroy | 222 |
| 6 | GET | /api/v1/countries/{id}/governorates | CountryController@governorates | 223 |
| 7 | POST | /api/v1/countries/change-status | CountryController@bulkStatus | 224 |
| 8 | PUT | /api/v1/governorates/change-status | GovernorateController@bulkStatus | 227 |
| 9 | PUT | /api/v1/governorates/{id}/fast-shipping | GovernorateController@toggleFastShipping | 228 |
| 10 | GET | /api/v1/governorates/{id}/cities | GovernorateController@cities | 229 |
| 11 | GET | /api/v1/governorates | GovernorateController@index | 230 |
| 12 | POST | /api/v1/governorates | GovernorateController@store | 230 |
| 13 | GET | /api/v1/governorates/{governorate} | GovernorateController@show | 230 |
| 14 | PATCH/PUT | /api/v1/governorates/{governorate} | GovernorateController@update | 230 |
| 15 | DELETE | /api/v1/governorates/{governorate} | GovernorateController@destroy | 230 |
| 16 | GET | /api/v1/cities | CityController@index | 232 |
| 17 | POST | /api/v1/cities | CityController@store | 232 |
| 18 | GET | /api/v1/cities/{city} | CityController@show | 232 |
| 19 | PATCH/PUT | /api/v1/cities/{city} | CityController@update | 232 |
| 20 | DELETE | /api/v1/cities/{city} | CityController@destroy | 232 |
| 21 | POST | /api/v1/currencies/{id}/set-base | CurrencyController@setBase | 251 |
| 22 | POST | /api/v1/currencies/{id}/set-catalog | CurrencyController@setCatalog | 252 |
| 23 | PATCH | /api/v1/currencies/{id}/rate-mode | CurrencyController@setRateMode | 253 |
| 24 | GET | /api/v1/currencies | CurrencyController@index | 254 |
| 25 | POST | /api/v1/currencies | CurrencyController@store | 254 |
| 26 | GET | /api/v1/currencies/{currency} | CurrencyController@show | 254 |
| 27 | PATCH/PUT | /api/v1/currencies/{currency} | CurrencyController@update | 254 |
| 28 | DELETE | /api/v1/currencies/{currency} | CurrencyController@destroy | 254 |
| 29 | GET | /api/v1/currency-rates | CurrencyRateController@index | 257 |
| 30 | POST | /api/v1/currency-rates | CurrencyRateController@store | 257 |
| 31 | GET | /api/v1/currency-rates/{currency_rate} | CurrencyRateController@show | 257 |
| 32 | PATCH/PUT | /api/v1/currency-rates/{currency_rate} | CurrencyRateController@update | 257 |
| 33 | DELETE | /api/v1/currency-rates/{currency_rate} | CurrencyRateController@destroy | 257 |
| 34 | GET | /api/v1/general/governorates | GeneralGovernorateController@index | api.php 115 |
| 35 | GET | /api/v1/general/governorates/{id} | GeneralGovernorateController@show | api.php 116 |
| 36 | GET | /api/v1/general/countries | GeneralCountryController@index | api.php 117 |
| 37 | GET | /api/v1/general/countries/{id} | GeneralCountryController@show | api.php 118 |
| 38 | GET | /api/v1/general/cities | GeneralCityController@index | api.php 121 |
| 39 | GET | /api/v1/general/cities/{id} | GeneralCityController@show | api.php 122 |
| 40 | GET | /api/v1/general/currencies | GeneralCurrencyController@index | api.php 131 |
| 41 | POST | /api/v1/general/currencies/select | GeneralCurrencyController@select | api.php 132 |

## Coverage

| Module | Routes |
|---|---|
| Geo (countries 7, governorates 8, cities 5, storefront reads 6) | 26 |
| Currency (currencies 8, currency rates 5, storefront list + select 2) | 15 |
| **total** | **41** |

Per-route permission middleware is the legacy one, unchanged: `view-country`,
`create-country`, `update-country`, `delete-country`, `view-governorate`,
`create-governorate`, `update-governorate`, `delete-governorate`, `view-city`,
`create-city`, `update-city`, `delete-city`, `view-currencies`,
`create-currency`, `update-currency`, `delete-currency`, `set-base-currency`,
`set-catalog-currency`, `view-exchange-rates`, `create-exchange-rate`,
`update-exchange-rate`, `delete-exchange-rate`.
