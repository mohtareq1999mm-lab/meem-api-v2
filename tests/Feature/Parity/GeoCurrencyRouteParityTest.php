<?php

// G4 parity gate: the v2 route list must equal the 41 legacy Geo + Currency routes
// (legacy packages/marvel/src/Rest/Routes.php: countries 222-224, governorates 226-229,
// cities 231-232, currencies 250-254, currency rates 256-257), plus the storefront
// storefront reads and selection (routes/api.php 115-122, 131-132, ported in the
// storefront-parity-gaps ticket).
// Any missing, renamed or extra route fails this test.
//
// The fixture is also the source the route table in docs/specs/geo-currency/routes.md
// must match; the second test reads that document and compares method + URL, so the
// doc cannot drift from the code.

use Illuminate\Support\Facades\Route;

const LEGACY_GEO_CURRENCY_ROUTES = [
    ['GET', 'api/v1/cities', 'Geo'],
    ['POST', 'api/v1/cities', 'Geo'],
    ['DELETE', 'api/v1/cities/{city}', 'Geo'],
    ['GET', 'api/v1/cities/{city}', 'Geo'],
    ['PATCH|PUT', 'api/v1/cities/{city}', 'Geo'],
    ['GET', 'api/v1/countries', 'Geo'],
    ['POST', 'api/v1/countries', 'Geo'],
    ['POST', 'api/v1/countries/change-status', 'Geo'],
    ['DELETE', 'api/v1/countries/{country}', 'Geo'],
    ['GET', 'api/v1/countries/{country}', 'Geo'],
    ['PATCH|PUT', 'api/v1/countries/{country}', 'Geo'],
    ['GET', 'api/v1/countries/{id}/governorates', 'Geo'],
    ['GET', 'api/v1/currencies', 'Currency'],
    ['POST', 'api/v1/currencies', 'Currency'],
    ['DELETE', 'api/v1/currencies/{currency}', 'Currency'],
    ['GET', 'api/v1/currencies/{currency}', 'Currency'],
    ['PATCH|PUT', 'api/v1/currencies/{currency}', 'Currency'],
    ['PATCH', 'api/v1/currencies/{id}/rate-mode', 'Currency'],
    ['POST', 'api/v1/currencies/{id}/set-base', 'Currency'],
    ['POST', 'api/v1/currencies/{id}/set-catalog', 'Currency'],
    ['GET', 'api/v1/currency-rates', 'Currency'],
    ['POST', 'api/v1/currency-rates', 'Currency'],
    ['DELETE', 'api/v1/currency-rates/{currency_rate}', 'Currency'],
    ['GET', 'api/v1/currency-rates/{currency_rate}', 'Currency'],
    ['PATCH|PUT', 'api/v1/currency-rates/{currency_rate}', 'Currency'],
    ['GET', 'api/v1/general/cities', 'Geo'],
    ['GET', 'api/v1/general/cities/{id}', 'Geo'],
    ['GET', 'api/v1/general/countries', 'Geo'],
    ['GET', 'api/v1/general/countries/{id}', 'Geo'],
    ['GET', 'api/v1/general/currencies', 'Currency'],
    ['POST', 'api/v1/general/currencies/select', 'Currency'],
    ['GET', 'api/v1/general/governorates', 'Geo'],
    ['GET', 'api/v1/general/governorates/{id}', 'Geo'],
    ['GET', 'api/v1/governorates', 'Geo'],
    ['POST', 'api/v1/governorates', 'Geo'],
    ['PUT', 'api/v1/governorates/change-status', 'Geo'],
    ['DELETE', 'api/v1/governorates/{governorate}', 'Geo'],
    ['GET', 'api/v1/governorates/{governorate}', 'Geo'],
    ['PATCH|PUT', 'api/v1/governorates/{governorate}', 'Geo'],
    ['GET', 'api/v1/governorates/{id}/cities', 'Geo'],
    ['PUT', 'api/v1/governorates/{id}/fast-shipping', 'Geo'],
];

function geoCurrencyNormalizeMethod(string $method): string
{
    $parts = explode('/', str_replace('|', '/', $method));
    sort($parts);

    return implode('/', $parts);
}

function actualGeoCurrencyRoutes(): array
{
    $routes = [];

    foreach (Route::getRoutes()->getRoutes() as $route) {
        $uri = $route->uri();
        if (! str_starts_with($uri, 'api/v1/')) {
            continue;
        }

        $action = $route->getActionName();
        $module = str_contains($action, '\\') ? explode('\\', $action)[1] : '?';

        if (! in_array($module, ['Geo', 'Currency'], true)) {
            continue;
        }

        $methods = array_values(array_filter($route->methods(), fn ($m) => $m !== 'HEAD'));
        sort($methods);

        $routes[] = [implode('|', $methods), $uri, $module];
    }

    usort($routes, fn ($a, $b) => [$a[1], $a[0]] <=> [$b[1], $b[0]]);

    return $routes;
}

it('exposes exactly the 41 legacy Geo + Currency routes', function () {
    $actual = actualGeoCurrencyRoutes();

    expect($actual)->toHaveCount(41)
        ->and($actual)->toBe(LEGACY_GEO_CURRENCY_ROUTES);
});

it('reports the legacy routes per module: Geo 26, Currency 15', function () {
    $counts = collect(actualGeoCurrencyRoutes())->countBy(fn ($route) => $route[2])->sortKeys()->all();

    expect($counts)->toBe([
        'Currency' => 15,
        'Geo' => 26,
    ]);
});

it('keeps the route table in docs/specs/geo-currency/routes.md equal to the fixture', function () {
    $doc = file_get_contents(base_path('docs/specs/geo-currency/routes.md'));

    $documented = [];
    foreach (explode("\n", $doc) as $line) {
        if (! preg_match('/^\|\s*\d+\s*\|\s*((?:GET|POST|PUT|PATCH|DELETE)(?:\/(?:GET|POST|PUT|PATCH|DELETE))?)\s*\|\s*(\/api\/v1\/[^|]+?)\s*\|/', $line, $m)) {
            continue;
        }
        $documented[] = [geoCurrencyNormalizeMethod($m[1]), ltrim(trim($m[2]), '/')];
    }

    $expected = collect(LEGACY_GEO_CURRENCY_ROUTES)
        ->map(fn ($r) => [geoCurrencyNormalizeMethod($r[0]), $r[1]])
        ->all();

    sort($expected);
    sort($documented);

    expect($documented)->toBe($expected);
});
