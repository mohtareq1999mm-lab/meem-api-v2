<?php

// Storefront currency selection: legacy routes/api.php line 132
// (POST /api/v1/general/currencies/select) inside the `v1/general` group
// (api + throttle:public-api, no auth). Ported from
// App\Http\Controllers\Api\Currency\CurrencyController::select.

use App\Models\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\Currency\Models\Currency;
use Modules\Currency\Models\UserPreference;
use Modules\Users\Models\User;

uses(RefreshDatabase::class);

function selSettings(): Settings
{
    return Settings::create(['options' => ['base_currency_code' => 'USD']]);
}

function selCurrency(string $code = 'AED', bool $active = true): Currency
{
    return Currency::create([
        'code' => $code,
        'name' => ['en' => $code, 'ar' => $code],
        'symbol' => ['en' => $code, 'ar' => $code],
        'country_name' => ['en' => 'Country', 'ar' => 'Country'],
        'decimal_places' => 2,
        'is_active' => $active,
        'sort_order' => 0,
    ]);
}

it('lets a guest select an active currency without a token', function () {
    selSettings();
    selCurrency('AED');

    $res = $this->postJson('/api/v1/general/currencies/select', ['currency_code' => 'AED'])
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.code', 'AED');

    expect($res->json('data.is_active'))->toBeTrue();
});

it('normalizes a lowercase code before validating it', function () {
    selSettings();
    selCurrency('AED');

    $this->postJson('/api/v1/general/currencies/select', ['currency_code' => 'aed'])
        ->assertOk()
        ->assertJsonPath('data.code', 'AED');
});

it('rejects a missing, unknown or inactive currency', function () {
    selSettings();
    selCurrency('AED');
    selCurrency('EGP', false);

    $this->postJson('/api/v1/general/currencies/select', [])->assertStatus(422);
    $this->postJson('/api/v1/general/currencies/select', ['currency_code' => 'ZZZ'])->assertStatus(422);
    $this->postJson('/api/v1/general/currencies/select', ['currency_code' => 'EGP'])->assertStatus(422);
    $this->postJson('/api/v1/general/currencies/select', ['currency_code' => 'AEDX'])->assertStatus(422);
});

it('stores the choice as a user preference when the caller is signed in', function () {
    selSettings();
    selCurrency('AED');
    $user = User::factory()->create(['type' => 'customer']);
    Sanctum::actingAs($user, ['*'], 'sanctum');

    $this->postJson('/api/v1/general/currencies/select', ['currency_code' => 'AED'])->assertOk();

    expect(UserPreference::where('user_id', $user->id)->value('currency_code'))->toBe('AED');
});
