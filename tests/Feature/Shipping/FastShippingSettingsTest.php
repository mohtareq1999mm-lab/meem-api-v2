<?php

// S2: fast shipping settings parity port. Route surface = legacy Rest/Routes.php
// lines 145-146 (GET/PUT /fast-shipping/settings), no route-level middleware; the
// controller gates each method on view-fast-shipping / update-fast-shipping.

use App\Enums\Permission as P;
use App\Models\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\Users\Models\User;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function fsAdmin(array $permissions = []): User
{
    $user = User::factory()->create(['type' => 'admin']);
    foreach ($permissions as $p) {
        Permission::findOrCreate($p, 'api');
        $user->givePermissionTo($p);
    }
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function fsSettings(array $options = []): Settings
{
    return Settings::create(['options' => $options]);
}

it('rejects both fast shipping settings routes without a token', function () {
    $this->getJson('/api/v1/fast-shipping/settings')->assertUnauthorized();
    $this->putJson('/api/v1/fast-shipping/settings', [])->assertUnauthorized();
});

it('gates the read on view-fast-shipping and the write on update-fast-shipping', function () {
    fsAdmin();
    fsSettings();

    $this->getJson('/api/v1/fast-shipping/settings')->assertForbidden();
    $this->putJson('/api/v1/fast-shipping/settings', ['enabled' => true])->assertForbidden();

    fsAdmin([P::VIEW_FAST_SHIPPING]);
    $this->getJson('/api/v1/fast-shipping/settings')->assertOk();
    $this->putJson('/api/v1/fast-shipping/settings', ['enabled' => true])->assertForbidden();

    fsAdmin([P::UPDATE_FAST_SHIPPING]);
    $this->putJson('/api/v1/fast-shipping/settings', ['enabled' => true])->assertOk();
});

it('returns the legacy defaults when nothing has been saved yet', function () {
    fsAdmin([P::VIEW_FAST_SHIPPING]);
    fsSettings();

    $this->getJson('/api/v1/fast-shipping/settings')->assertOk()
        ->assertJsonPath('data.enabled', false)
        ->assertJsonPath('data.duration_minutes', 120)
        ->assertJsonPath('data.fee', 0)
        ->assertJsonPath('data.start_hour', '08:00')
        ->assertJsonPath('data.end_hour', '22:00');
});

it('returns the defaults even when no settings row exists at all', function () {
    fsAdmin([P::VIEW_FAST_SHIPPING]);

    $this->getJson('/api/v1/fast-shipping/settings')->assertOk()
        ->assertJsonPath('data.enabled', false)
        ->assertJsonPath('data.duration_minutes', 120);
});

it('saves settings under the fast_shipping key and reads them back', function () {
    fsAdmin([P::UPDATE_FAST_SHIPPING, P::VIEW_FAST_SHIPPING]);
    $settings = fsSettings(['base_currency_code' => 'EGP']);

    $this->putJson('/api/v1/fast-shipping/settings', [
        'enabled' => true,
        'duration_minutes' => 90,
        'fee' => 25.5,
        'start_hour' => '09:00',
        'end_hour' => '23:00',
    ])->assertOk()->assertJsonPath('success', true);

    $stored = $settings->refresh()->options;
    expect($stored['fast_shipping']['enabled'])->toBeTrue()
        ->and($stored['fast_shipping']['duration_minutes'])->toBe(90)
        ->and($stored['base_currency_code'])->toBe('EGP');

    $this->getJson('/api/v1/fast-shipping/settings')->assertOk()
        ->assertJsonPath('data.enabled', true)
        ->assertJsonPath('data.duration_minutes', 90)
        ->assertJsonPath('data.start_hour', '09:00');
});

it('resets the keys a partial update omits back to their defaults', function () {
    // Pinned legacy quirk: updateSettings merges the payload over `defaults()`, not
    // over the stored values, so a partial PUT drops everything it does not send.
    fsAdmin([P::UPDATE_FAST_SHIPPING, P::VIEW_FAST_SHIPPING]);
    fsSettings();

    $this->putJson('/api/v1/fast-shipping/settings', ['enabled' => true, 'duration_minutes' => 45])->assertOk();
    $this->putJson('/api/v1/fast-shipping/settings', ['fee' => 10])->assertOk();

    $this->getJson('/api/v1/fast-shipping/settings')->assertOk()
        ->assertJsonPath('data.enabled', false)
        ->assertJsonPath('data.duration_minutes', 120)
        ->assertJsonPath('data.fee', 10);
});

it('validates the update payload', function (array $payload, string $field) {
    fsAdmin([P::UPDATE_FAST_SHIPPING]);
    fsSettings();

    $this->putJson('/api/v1/fast-shipping/settings', $payload)->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([
    'duration too small' => [['duration_minutes' => 0], 'duration_minutes'],
    'duration too large' => [['duration_minutes' => 1441], 'duration_minutes'],
    'negative fee' => [['fee' => -1], 'fee'],
    'bad start hour' => [['start_hour' => '8am'], 'start_hour'],
    'bad end hour' => [['end_hour' => '25:00'], 'end_hour'],
    'enabled not boolean' => [['enabled' => 'maybe'], 'enabled'],
]);
