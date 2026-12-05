<?php

// Storefront currency list: legacy routes/api.php line 131
// (GET /api/v1/general/currencies) inside the `v1/general` group
// (api + throttle:public-api, no auth). Ported from
// App\Http\Controllers\Api\Currency\CurrencyController::index.

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Modules\Currency\Models\Currency;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
});

function idxCurrency(string $code, int $sort, bool $active = true): Currency
{
    return Currency::create([
        'code' => $code,
        'name' => ['en' => $code, 'ar' => $code],
        'symbol' => ['en' => $code, 'ar' => $code],
        'country_name' => ['en' => 'Country', 'ar' => 'Country'],
        'decimal_places' => 2,
        'is_active' => $active,
        'sort_order' => $sort,
    ]);
}

it('lists the active currencies for a guest, ordered by sort order then code', function () {
    idxCurrency('USD', 2);
    idxCurrency('AED', 1);
    idxCurrency('EGP', 1);
    idxCurrency('HID', 0, false);

    $res = $this->getJson('/api/v1/general/currencies')->assertOk()->assertJsonPath('success', true);

    expect(collect($res->json('data'))->pluck('code')->all())->toBe(['AED', 'EGP', 'USD']);
});
