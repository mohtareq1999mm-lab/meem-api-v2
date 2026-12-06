<?php

// Storefront fast-shipping availability probe: legacy routes/api.php line 127
// (GET /api/v1/general/fast-shipping/status) inside the `v1/general` group
// (api + throttle:public-api, no auth). Ported from
// App\Http\Controllers\Api\General\FastShippingController::status.

use App\Models\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

uses(RefreshDatabase::class);

beforeEach(function () {
    // getStatus() reads a cached settings snapshot; a stale one would leak between cases.
    Cache::flush();

    // The availability window is compared against the wall clock, so a 00:00-23:59 window used to flip to
    // unavailable during the last minute of the day (and any other window is only true for part of the
    // day). Pin the clock at noon so the probe is deterministic.
    $this->travelTo(Carbon::parse('2026-06-15 12:00:00'));
});

function fsStatusSettings(array $options): Settings
{
    return Settings::create(['options' => ['fast_shipping' => $options]]);
}

it('answers the availability probe for a guest without a token', function () {
    fsStatusSettings([
        'enabled' => true,
        'duration_minutes' => 90,
        'fee' => 25.5,
        'start_hour' => '00:00',
        'end_hour' => '23:59',
    ]);

    $res = $this->getJson('/api/v1/general/fast-shipping/status')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.enabled', true)
        ->assertJsonPath('data.available', true)
        ->assertJsonPath('data.duration_minutes', 90)
        ->assertJsonPath('data.opens_at', '00:00')
        ->assertJsonPath('data.closes_at', '23:59');

    expect((float) $res->json('data.fee'))->toBe(25.5)
        ->and($res->json('data.available_again_at'))->toBeNull();
});

it('reports unavailable with the next opening time when fast shipping is disabled', function () {
    fsStatusSettings([
        'enabled' => false,
        'duration_minutes' => 60,
        'fee' => 0,
        'start_hour' => '08:00',
        'end_hour' => '22:00',
    ]);

    $res = $this->getJson('/api/v1/general/fast-shipping/status')
        ->assertOk()
        ->assertJsonPath('data.enabled', false)
        ->assertJsonPath('data.available', false);

    expect($res->json('data.available_again_at'))->toBeNull();
});

it('falls back to the repository defaults when no settings row exists', function () {
    $res = $this->getJson('/api/v1/general/fast-shipping/status')->assertOk();

    expect($res->json('data'))->toHaveKeys([
        'enabled', 'available', 'duration_minutes', 'fee', 'opens_at', 'closes_at', 'available_again_at',
    ])->and($res->json('data.enabled'))->toBeFalse();
});
