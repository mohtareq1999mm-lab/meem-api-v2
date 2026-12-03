<?php

// C2: currency rates parity port. Route surface = legacy Rest/Routes.php lines 256-257.

use App\Enums\Permission as P;
use App\Models\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\Currency\Models\Currency;
use Modules\Currency\Models\CurrencyRate;
use Modules\Users\Models\User;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function rateAdmin(array $permissions = []): User
{
    $user = User::factory()->create(['type' => 'admin']);
    foreach ($permissions as $p) {
        Permission::findOrCreate($p, 'api');
        $user->givePermissionTo($p);
    }
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function rateSettings(array $options = ['base_currency_code' => 'USD']): Settings
{
    return Settings::create(['options' => $options]);
}

function rateCurrency(string $code = 'EUR'): Currency
{
    return Currency::create([
        'code' => $code,
        'name' => ['en' => $code, 'ar' => $code],
        'symbol' => ['en' => '$', 'ar' => '$'],
        'country_name' => ['en' => 'X', 'ar' => 'X'],
        'decimal_places' => 2,
        'is_active' => true,
        'sort_order' => 0,
    ]);
}

function rateRow(Currency $currency, string $date, string $rate = '1.0000000000'): CurrencyRate
{
    return CurrencyRate::create([
        'currency_id' => $currency->id,
        'exchange_rate' => $rate,
        'effective_date' => $date,
    ]);
}

it('rejects every currency-rates route without a token', function () {
    $this->getJson('/api/v1/currency-rates')->assertUnauthorized();
    $this->postJson('/api/v1/currency-rates', [])->assertUnauthorized();
    $this->getJson('/api/v1/currency-rates/1')->assertUnauthorized();
    $this->putJson('/api/v1/currency-rates/1', [])->assertUnauthorized();
    $this->deleteJson('/api/v1/currency-rates/1')->assertUnauthorized();
});

it('gates each currency-rates route on its own legacy permission', function (string $method, string $uri, string $permission) {
    rateAdmin();
    expect($this->json($method, $uri)->status())->toBe(403);

    rateAdmin([$permission]);
    expect($this->json($method, $uri, [])->status())->not->toBe(403);
})->with([
    ['GET', '/api/v1/currency-rates', P::VIEW_EXCHANGE_RATES],
    ['POST', '/api/v1/currency-rates', P::CREATE_EXCHANGE_RATE],
    ['GET', '/api/v1/currency-rates/1', P::VIEW_EXCHANGE_RATES],
    ['PUT', '/api/v1/currency-rates/1', P::UPDATE_EXCHANGE_RATE],
    ['DELETE', '/api/v1/currency-rates/1', P::DELETE_EXCHANGE_RATE],
]);

it('lists rates newest first inside the hand-built pagination envelope', function () {
    rateAdmin([P::VIEW_EXCHANGE_RATES]);
    $currency = rateCurrency();
    rateRow($currency, '2026-11-01', '1.1000000000');
    rateRow($currency, '2026-12-01', '1.2000000000');

    $response = $this->getJson('/api/v1/currency-rates')->assertOk();

    expect($response->json('data.total'))->toBe(2)
        ->and($response->json('data.per_page'))->toBe(15)
        ->and($response->json('data.current_page'))->toBe(1)
        ->and($response->json('data.data.0.effective_date'))->toBe('2026-12-01')
        ->and($response->json('data.data.1.effective_date'))->toBe('2026-11-01')
        ->and($response->json('data.data.0.currency.code'))->toBe('EUR')
        ->and((float) $response->json('data.data.0.exchange_rate'))->toBe(1.2);
});

it('clamps the currency-rates limit between 1 and 100', function () {
    rateAdmin([P::VIEW_EXCHANGE_RATES]);
    $currency = rateCurrency();
    rateRow($currency, '2026-12-01');

    expect($this->getJson('/api/v1/currency-rates?limit=500')->json('data.per_page'))->toBe(100)
        ->and($this->getJson('/api/v1/currency-rates?limit=0')->json('data.per_page'))->toBe(1);
});

it('filters rates by currency, exact date, date range and currency code', function () {
    rateAdmin([P::VIEW_EXCHANGE_RATES]);
    $eur = rateCurrency('EUR');
    $gbp = rateCurrency('GBP');
    rateRow($eur, '2026-11-01');
    rateRow($eur, '2026-12-01');
    rateRow($gbp, '2026-11-15');

    expect($this->getJson('/api/v1/currency-rates?currency_id='.$eur->id)->json('data.data'))->toHaveCount(2)
        ->and($this->getJson('/api/v1/currency-rates?effective_date=2026-11-15')->json('data.data'))->toHaveCount(1)
        ->and($this->getJson('/api/v1/currency-rates?date_from=2026-11-10&date_to=2026-12-31')->json('data.data'))->toHaveCount(2)
        ->and($this->getJson('/api/v1/currency-rates?code=GBP')->json('data.data'))->toHaveCount(1);
});

it('shows a rate with its currency and 404s with CURRENCY_RATE_NOT_FOUND', function () {
    rateAdmin([P::VIEW_EXCHANGE_RATES]);
    $rate = rateRow(rateCurrency('EUR'), '2026-12-01', '1.25');

    $this->getJson('/api/v1/currency-rates/'.$rate->id)->assertOk()
        ->assertJsonPath('data.currency.code', 'EUR');
    expect((float) $this->getJson('/api/v1/currency-rates/'.$rate->id)->json('data.exchange_rate'))->toBe(1.25);

    $this->getJson('/api/v1/currency-rates/999')->assertNotFound()->assertJsonPath('success', false);
});

it('creates a rate, answers 200 and promotes a same-day rate to the manual currency rate', function () {
    rateAdmin([P::CREATE_EXCHANGE_RATE]);
    rateSettings();
    $currency = rateCurrency('EUR');

    $this->postJson('/api/v1/currency-rates', [
        'currency_id' => $currency->id,
        'exchange_rate' => '1.35',
        'effective_date' => now()->toDateString(),
    ])->assertOk()->assertJsonPath('data.currency.code', 'EUR');

    expect(CurrencyRate::count())->toBe(1);
    $currency->refresh();
    expect($currency->rate_mode->value)->toBe('manual')
        ->and((float) $currency->manual_rate)->toBe(1.35);
});

it('upserts instead of duplicating when the same currency and date are posted twice', function () {
    rateAdmin([P::CREATE_EXCHANGE_RATE]);
    rateSettings();
    $currency = rateCurrency('EUR');
    $payload = [
        'currency_id' => $currency->id,
        'exchange_rate' => '1.10',
        'effective_date' => '2026-01-05',
    ];

    $this->postJson('/api/v1/currency-rates', $payload)->assertOk();
    $this->postJson('/api/v1/currency-rates', array_merge($payload, ['exchange_rate' => '1.40']))->assertOk();

    expect(CurrencyRate::count())->toBe(1)
        ->and((float) CurrencyRate::firstOrFail()->exchange_rate)->toBe(1.40);
});

it('validates the rate store payload', function (array $payload, string $field) {
    rateAdmin([P::CREATE_EXCHANGE_RATE]);
    $currency = rateCurrency('EUR');

    $this->postJson('/api/v1/currency-rates', array_merge([
        'currency_id' => $currency->id,
        'exchange_rate' => '1.10',
        'effective_date' => '2026-01-05',
    ], $payload))->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([
    'unknown currency' => [['currency_id' => 999], 'currency_id'],
    'zero rate' => [['exchange_rate' => '0'], 'exchange_rate'],
    'negative rate' => [['exchange_rate' => '-1'], 'exchange_rate'],
    'not a date' => [['effective_date' => 'yesterday-ish'], 'effective_date'],
]);

it('updates a rate and 404s for an unknown id', function () {
    rateAdmin([P::UPDATE_EXCHANGE_RATE]);
    rateSettings();
    $currency = rateCurrency('EUR');
    $rate = rateRow($currency, '2026-01-05', '1.10');

    $response = $this->putJson('/api/v1/currency-rates/'.$rate->id, ['exchange_rate' => '1.55'])->assertOk();
    expect((float) $response->json('data.exchange_rate'))->toBe(1.55);

    expect((float) $rate->refresh()->exchange_rate)->toBe(1.55);
    $this->putJson('/api/v1/currency-rates/999', ['exchange_rate' => '1.55'])->assertNotFound();
});

it('refuses to delete the only effective rate and deletes an older one', function () {
    rateAdmin([P::DELETE_EXCHANGE_RATE]);
    rateSettings();
    $currency = rateCurrency('EUR');
    $older = rateRow($currency, '2026-01-05', '1.10');
    $newest = rateRow($currency, now()->toDateString(), '1.20');

    $this->deleteJson('/api/v1/currency-rates/'.$newest->id)->assertStatus(409)->assertJsonPath('success', false);
    $this->deleteJson('/api/v1/currency-rates/'.$older->id)->assertOk()->assertJsonPath('success', true);

    expect(CurrencyRate::count())->toBe(1);
    $this->deleteJson('/api/v1/currency-rates/999')->assertNotFound();
});
