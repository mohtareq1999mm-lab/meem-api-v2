<?php

// C1: currencies parity port. Route surface = legacy Rest/Routes.php lines 250-254
// (set-base + set-catalog + rate-mode + apiResource), under /api/v1 in the legacy
// admin group (auth:sanctum + throttle:admin + lang).

use App\Enums\Permission as P;
use App\Models\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\Currency\Models\Currency;
use Modules\Currency\Models\CurrencyRate;
use Modules\Users\Models\User;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function curAdmin(array $permissions = []): User
{
    $user = User::factory()->create(['type' => 'admin']);
    foreach ($permissions as $p) {
        Permission::findOrCreate($p, 'api');
        $user->givePermissionTo($p);
    }
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function curSettings(array $options = ['base_currency_code' => 'USD']): Settings
{
    return Settings::create(['options' => $options]);
}

function curMake(string $code = 'USD', bool $active = true, int $sort = 0, string $name = 'US Dollar'): Currency
{
    return Currency::create([
        'code' => $code,
        'name' => ['en' => $name, 'ar' => $name],
        'symbol' => ['en' => '$', 'ar' => '$'],
        'country_name' => ['en' => 'United States', 'ar' => 'الولايات المتحدة'],
        'decimal_places' => 2,
        'is_active' => $active,
        'sort_order' => $sort,
    ]);
}

function curRate(Currency $currency, string $rate = '1.0000000000'): CurrencyRate
{
    return CurrencyRate::create([
        'currency_id' => $currency->id,
        'exchange_rate' => $rate,
        'effective_date' => now()->toDateString(),
    ]);
}

it('rejects every currencies route without a token', function () {
    $this->getJson('/api/v1/currencies')->assertUnauthorized();
    $this->postJson('/api/v1/currencies', [])->assertUnauthorized();
    $this->getJson('/api/v1/currencies/1')->assertUnauthorized();
    $this->putJson('/api/v1/currencies/1', [])->assertUnauthorized();
    $this->deleteJson('/api/v1/currencies/1')->assertUnauthorized();
    $this->postJson('/api/v1/currencies/1/set-base', [])->assertUnauthorized();
    $this->postJson('/api/v1/currencies/1/set-catalog', [])->assertUnauthorized();
    $this->patchJson('/api/v1/currencies/1/rate-mode', [])->assertUnauthorized();
});

it('gates each currencies route on its own legacy permission', function (string $method, string $uri, string $permission) {
    curAdmin();
    expect($this->json($method, $uri)->status())->toBe(403);

    curAdmin([$permission]);
    expect($this->json($method, $uri, [])->status())->not->toBe(403);
})->with([
    ['GET', '/api/v1/currencies', P::VIEW_CURRENCIES],
    ['POST', '/api/v1/currencies', P::CREATE_CURRENCY],
    ['GET', '/api/v1/currencies/1', P::VIEW_CURRENCIES],
    ['PUT', '/api/v1/currencies/1', P::UPDATE_CURRENCY],
    ['DELETE', '/api/v1/currencies/1', P::DELETE_CURRENCY],
    ['POST', '/api/v1/currencies/1/set-base', P::SET_BASE_CURRENCY],
    ['POST', '/api/v1/currencies/1/set-catalog', P::SET_CATALOG_CURRENCY],
    ['PATCH', '/api/v1/currencies/1/rate-mode', P::UPDATE_CURRENCY],
]);

it('lists currencies in a hand-built pagination envelope ordered by sort_order then code', function () {
    curAdmin([P::VIEW_CURRENCIES]);
    curMake('USD', true, 2, 'US Dollar');
    curMake('EUR', true, 1, 'Euro');
    curMake('EGP', true, 1, 'Egyptian Pound');

    $response = $this->getJson('/api/v1/currencies')->assertOk();

    expect($response->json('data.total'))->toBe(3)
        ->and($response->json('data.per_page'))->toBe(15)
        ->and($response->json('data.page'))->toBe(1)
        ->and($response->json('data.current_page'))->toBe(1)
        ->and($response->json('data.data'))->toHaveCount(3)
        ->and($response->json('data.data.0.code'))->toBe('EGP')
        ->and($response->json('data.data.1.code'))->toBe('EUR')
        ->and($response->json('data.data.2.code'))->toBe('USD')
        // MySQL normalises JSON object key order (ar before en), sqlite keeps insertion order.
        ->and($response->json('data.data.0.name'))->toEqual(['en' => 'Egyptian Pound', 'ar' => 'Egyptian Pound']);
});

it('clamps the currencies limit between 1 and 100', function () {
    curAdmin([P::VIEW_CURRENCIES]);
    curMake('USD');

    expect($this->getJson('/api/v1/currencies?limit=500')->json('data.per_page'))->toBe(100)
        ->and($this->getJson('/api/v1/currencies?limit=0')->json('data.per_page'))->toBe(1)
        ->and($this->getJson('/api/v1/currencies?limit=2')->json('data.per_page'))->toBe(2);
});

it('filters currencies by code, active flag, sort order and search', function () {
    curAdmin([P::VIEW_CURRENCIES]);
    curMake('USD', true, 1, 'US Dollar');
    curMake('EUR', false, 2, 'Euro');

    expect($this->getJson('/api/v1/currencies?code=EUR')->json('data.data'))->toHaveCount(1)
        ->and($this->getJson('/api/v1/currencies?is_active=0')->json('data.data.0.code'))->toBe('EUR')
        ->and($this->getJson('/api/v1/currencies?sort_order=1')->json('data.data.0.code'))->toBe('USD')
        // Search runs LIKE over code + extracted JSON fields. Note: MySQL compares the
        // extracted JSON values with a binary collation, so name/symbol/country matching
        // is case-sensitive there (documented in the ticket doc), sqlite is not.
        ->and($this->getJson('/api/v1/currencies?search=Euro')->json('data.data'))->toHaveCount(1)
        ->and($this->getJson('/api/v1/currencies?search=eur')->json('data.data'))->toHaveCount(1);
});

it('creates a currency, upper-cases the code and answers 200 like the legacy controller', function () {
    curAdmin([P::CREATE_CURRENCY]);

    $response = $this->postJson('/api/v1/currencies', [
        'code' => 'usd',
        'name' => ['en' => 'US Dollar', 'ar' => 'دولار'],
        'symbol' => ['en' => '$', 'ar' => '$'],
        'country_name' => ['en' => 'United States', 'ar' => 'الولايات المتحدة'],
        'decimal_places' => 2,
        'is_active' => true,
    ])->assertOk();

    expect($response->json('data.code'))->toBe('USD')
        ->and($response->json('data.is_active'))->toBeTrue()
        ->and(Currency::firstOrFail()->code)->toBe('USD');
});

it('validates the currency store payload', function (array $payload, string $field) {
    curAdmin([P::CREATE_CURRENCY]);

    $this->postJson('/api/v1/currencies', $payload)->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([
    'no code' => [['name' => ['en' => 'X', 'ar' => 'X'], 'symbol' => ['en' => '$', 'ar' => '$'], 'country_name' => ['en' => 'Y', 'ar' => 'Y']], 'code'],
    'short code' => [['code' => 'US', 'name' => ['en' => 'X', 'ar' => 'X'], 'symbol' => ['en' => '$', 'ar' => '$'], 'country_name' => ['en' => 'Y', 'ar' => 'Y']], 'code'],
    'no name' => [['code' => 'USD', 'symbol' => ['en' => '$', 'ar' => '$'], 'country_name' => ['en' => 'Y', 'ar' => 'Y']], 'name'],
    'no symbol' => [['code' => 'USD', 'name' => ['en' => 'X', 'ar' => 'X'], 'country_name' => ['en' => 'Y', 'ar' => 'Y']], 'symbol'],
    'no country' => [['code' => 'USD', 'name' => ['en' => 'X', 'ar' => 'X'], 'symbol' => ['en' => '$', 'ar' => '$']], 'country_name'],
    'bad decimals' => [['code' => 'USD', 'name' => ['en' => 'X', 'ar' => 'X'], 'symbol' => ['en' => '$', 'ar' => '$'], 'country_name' => ['en' => 'Y', 'ar' => 'Y'], 'decimal_places' => 9], 'decimal_places'],
]);

it('rejects a duplicate currency code', function () {
    curAdmin([P::CREATE_CURRENCY]);
    curMake('USD');

    $this->postJson('/api/v1/currencies', [
        'code' => 'USD',
        'name' => ['en' => 'Dollar 2', 'ar' => 'دولار 2'],
        'symbol' => ['en' => '$2', 'ar' => '$2'],
        'country_name' => ['en' => 'US 2', 'ar' => 'US 2'],
    ])->assertUnprocessable()->assertJsonValidationErrors('code');
});

it('shows a currency, including a soft-deleted one, and 404s with CURRENCY_NOT_FOUND', function () {
    curAdmin([P::VIEW_CURRENCIES]);
    $currency = curMake('EUR');
    $currency->delete();

    $this->getJson('/api/v1/currencies/'.$currency->id)->assertOk()
        ->assertJsonPath('data.code', 'EUR');

    $this->getJson('/api/v1/currencies/999')->assertNotFound()->assertJsonPath('success', false);
});

it('updates a currency and 404s for an unknown id', function () {
    curAdmin([P::UPDATE_CURRENCY]);
    $currency = curMake('EUR');

    $this->putJson('/api/v1/currencies/'.$currency->id, [
        'name' => ['en' => 'Euro Zone', 'ar' => 'اليورو'],
    ])->assertOk()->assertJsonPath('data.name.en', 'Euro Zone');

    expect($currency->refresh()->getTranslation('name', 'en'))->toBe('Euro Zone');
    $this->putJson('/api/v1/currencies/999', ['name' => ['en' => 'X']])->assertNotFound();
});

it('refuses to delete the base currency and a currency that has rates', function () {
    curAdmin([P::DELETE_CURRENCY]);
    curSettings(['base_currency_code' => 'USD']);
    $base = curMake('USD');
    $rated = curMake('EUR');
    curRate($rated);

    $this->deleteJson('/api/v1/currencies/'.$base->id)->assertStatus(409)->assertJsonPath('success', false);
    $this->deleteJson('/api/v1/currencies/'.$rated->id)->assertStatus(409)->assertJsonPath('success', false);

    expect(Currency::count())->toBe(2);
});

it('deletes a free currency and soft-deletes it', function () {
    curAdmin([P::DELETE_CURRENCY]);
    curSettings(['base_currency_code' => 'USD']);
    $currency = curMake('EGP');

    $this->deleteJson('/api/v1/currencies/'.$currency->id)->assertOk()->assertJsonPath('success', true);

    expect(Currency::count())->toBe(0)
        ->and(Currency::withTrashed()->count())->toBe(1);
});

it('sets the base currency in settings', function () {
    curAdmin([P::SET_BASE_CURRENCY]);
    $settings = curSettings(['base_currency_code' => 'USD']);
    curMake('USD');
    $eur = curMake('EUR');
    curRate($eur);

    $this->postJson('/api/v1/currencies/'.$eur->id.'/set-base')->assertOk()
        ->assertJsonPath('data.code', 'EUR');

    expect($settings->refresh()->options['base_currency_code'])->toBe('EUR');
});

it('rejects setting an inactive currency as base', function () {
    curAdmin([P::SET_BASE_CURRENCY]);
    curSettings(['base_currency_code' => 'USD']);
    curMake('USD');
    $inactive = curMake('EUR', false);
    curRate($inactive);

    $this->postJson('/api/v1/currencies/'.$inactive->id.'/set-base')->assertStatus(422);
});

it('sets the catalog currency and rejects an inactive one', function () {
    curAdmin([P::SET_CATALOG_CURRENCY]);
    $settings = curSettings(['base_currency_code' => 'USD']);
    curMake('USD');
    $eur = curMake('EUR');
    curRate($eur);
    $inactive = curMake('EGP', false);
    curRate($inactive);

    $this->postJson('/api/v1/currencies/'.$eur->id.'/set-catalog')->assertOk()
        ->assertJsonPath('data.code', 'EUR');

    expect($settings->refresh()->options['catalog_currency_code'])->toBe('EUR');

    $this->postJson('/api/v1/currencies/'.$inactive->id.'/set-catalog')->assertStatus(422);
});

it('validates the rate-mode payload and switches a currency to manual', function () {
    curAdmin([P::UPDATE_CURRENCY]);
    curSettings(['base_currency_code' => 'USD']);
    $eur = curMake('EUR');

    $this->patchJson('/api/v1/currencies/'.$eur->id.'/rate-mode', [])->assertUnprocessable()
        ->assertJsonValidationErrors('mode');

    $this->patchJson('/api/v1/currencies/'.$eur->id.'/rate-mode', ['mode' => 'manual'])->assertUnprocessable()
        ->assertJsonValidationErrors('manual_rate');

    $this->patchJson('/api/v1/currencies/'.$eur->id.'/rate-mode', ['mode' => 'manual', 'manual_rate' => '0.95'])
        ->assertOk()->assertJsonPath('data.rate_mode', 'manual');

    expect((float) $eur->refresh()->manual_rate)->toBe(0.95);
});
