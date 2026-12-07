<?php

// T12 parity gate: the v2 route list must equal the 45 legacy Accounts routes
// (legacy packages/marvel/src/Rest/Routes.php). Any missing, renamed or extra route fails this test.
//
// The fixture is also the source the route table in docs/specs/accounts-auth/routes.md must match; the second test
// reads that document and compares method + URL, so the doc cannot drift from the code.

use Illuminate\Support\Facades\Route;

const LEGACY_ACCOUNTS_ROUTES = [
    ['GET', 'api/v1/address', 'Users'],
    ['POST', 'api/v1/address', 'Users'],
    ['DELETE', 'api/v1/address/{address}', 'Users'],
    ['GET', 'api/v1/address/{address}', 'Users'],
    ['PATCH|PUT', 'api/v1/address/{address}', 'Users'],
    ['POST', 'api/v1/admin-login', 'Auth'],
    ['POST', 'api/v1/admin-users/add', 'Users'],
    ['DELETE', 'api/v1/admin-users/delete-forever/{id}', 'Users'],
    ['DELETE', 'api/v1/admin-users/delete/{id}', 'Users'],
    ['PUT', 'api/v1/admin-users/restore/{id}', 'Users'],
    ['GET', 'api/v1/admin-users/trashed', 'Users'],
    ['PUT', 'api/v1/admin-users/update-activation', 'Users'],
    ['POST', 'api/v1/change-password', 'Auth'],
    ['POST', 'api/v1/forget-password', 'Auth'],
    ['POST', 'api/v1/logout', 'Auth'],
    ['GET', 'api/v1/logs/activity', 'Audit'],
    ['GET', 'api/v1/me', 'Users'],
    ['POST', 'api/v1/otp-login', 'Auth'],
    ['GET', 'api/v1/permissions', 'Access'],
    ['POST', 'api/v1/register', 'Auth'],
    ['POST', 'api/v1/reset-password', 'Auth'],
    ['GET', 'api/v1/roles', 'Access'],
    ['POST', 'api/v1/roles', 'Access'],
    ['DELETE', 'api/v1/roles/{id}', 'Access'],
    ['GET', 'api/v1/roles/{id}', 'Access'],
    ['PUT', 'api/v1/roles/{id}', 'Access'],
    ['POST', 'api/v1/roles/{roleId}/permissions', 'Access'],
    ['POST', 'api/v1/send-otp-code', 'Auth'],
    ['POST', 'api/v1/social/exchange', 'Auth'],
    ['GET', 'api/v1/social/redirect', 'Auth'],
    ['GET', 'api/v1/social/{provider}', 'Auth'],
    ['GET', 'api/v1/social/{provider}/callback', 'Auth'],
    ['POST', 'api/v1/token', 'Auth'],
    ['POST', 'api/v1/update-contact', 'Auth'],
    ['GET', 'api/v1/users', 'Users'],
    ['PATCH', 'api/v1/users/block-user', 'Users'],
    ['PATCH', 'api/v1/users/unblock-user', 'Users'],
    ['PATCH', 'api/v1/users/{userId}/assign-role', 'Access'],
    ['DELETE', 'api/v1/users/{userId}/permissions', 'Access'],
    ['POST', 'api/v1/users/{userId}/permissions', 'Access'],
    ['PUT', 'api/v1/users/{userId}/permissions', 'Access'],
    ['PATCH', 'api/v1/users/{userId}/remove-role', 'Access'],
    ['GET', 'api/v1/users/{user}', 'Users'],
    ['PATCH|PUT', 'api/v1/users/{user}', 'Users'],
    ['POST', 'api/v1/verify-forget-password-token', 'Auth'],
];

function normalizeMethod(string $method): string
{
    $parts = explode('/', str_replace('|', '/', $method));
    sort($parts);

    return implode('/', $parts);
}

function actualAccountsRoutes(): array
{
    // Module 2 (Geo, then Currency) adds its own /api/v1 routes; this gate owns the
    // 45 Accounts routes only. The Geo module's parity gate lives in its own spec
    // (docs/specs/geo-currency/tickets/G4.md), so its routes are excluded here.
    $otherSpecModules = ['Geo', 'Currency', 'Shipping', 'Catalog', 'Product', 'Cms', 'Marketing', 'Settings', 'Notifications', 'Warehouse', 'Order', 'Invoice', 'Finance'];

    $routes = [];

    foreach (Route::getRoutes()->getRoutes() as $route) {
        $uri = $route->uri();
        if (! str_starts_with($uri, 'api/v1/')) {
            continue;
        }

        $methods = array_values(array_filter($route->methods(), fn ($m) => $m !== 'HEAD'));
        sort($methods);

        $action = $route->getActionName();
        $module = str_contains($action, '\\') ? explode('\\', $action)[1] : '?';

        if (in_array($module, $otherSpecModules, true)) {
            continue;
        }

        $routes[] = [implode('|', $methods), $uri, $module];
    }

    usort($routes, fn ($a, $b) => [$a[1], $a[0]] <=> [$b[1], $b[0]]);

    return $routes;
}

it('exposes exactly the 45 legacy Accounts routes', function () {
    $actual = actualAccountsRoutes();

    expect($actual)->toHaveCount(45)
        ->and($actual)->toBe(LEGACY_ACCOUNTS_ROUTES);
});

it('reports the legacy routes per module: Users 17, Auth 15, Access 12, Audit 1', function () {
    $counts = collect(actualAccountsRoutes())->countBy(fn ($route) => $route[2])->sortKeys()->all();

    expect($counts)->toBe([
        'Access' => 12,
        'Audit' => 1,
        'Auth' => 15,
        'Users' => 17,
    ]);
});

it('keeps the route table in docs/specs/accounts-auth/routes.md equal to the fixture', function () {
    $doc = file_get_contents(base_path('docs/specs/accounts-auth/routes.md'));

    $documented = [];
    foreach (explode("\n", $doc) as $line) {
        if (! preg_match('/^\|\s*\d+\s*\|\s*((?:GET|POST|PUT|PATCH|DELETE)(?:\/(?:GET|POST|PUT|PATCH|DELETE))?)\s*\|\s*(\/api\/v1\/[^|]+?)\s*\|/', $line, $m)) {
            continue;
        }
        $documented[] = [normalizeMethod($m[1]), ltrim(trim($m[2]), '/')];
    }

    $expected = collect(LEGACY_ACCOUNTS_ROUTES)
        ->map(fn ($r) => [normalizeMethod($r[0]), $r[1]])
        ->all();

    sort($expected);
    sort($documented);

    expect($documented)->toBe($expected);
});
