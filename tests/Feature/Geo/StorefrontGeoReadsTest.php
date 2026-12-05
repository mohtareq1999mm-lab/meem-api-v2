<?php

// Storefront geo reads: legacy routes/api.php lines 115-122
// (GET /api/v1/general/governorates, countries, cities plus their {id} shows),
// inside the `v1/general` group (api + throttle:public-api, no auth).
// Ported from App\Http\Controllers\Api\General\{Governorate,Country,City}Controller.

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Modules\Geo\Models\City;
use Modules\Geo\Models\Country;
use Modules\Geo\Models\Governorate;

uses(RefreshDatabase::class);

beforeEach(function () {
    // The reads are cached per URL under the frontend resource tags.
    Cache::flush();
});

function sfCountry(string $en = 'Egypt', bool $status = true): Country
{
    return Country::create([
        'name' => ['en' => $en, 'ar' => $en],
        'phone_code' => '20',
        'status' => $status,
    ]);
}

function sfGovernorate(Country $country, string $en = 'Giza', bool $status = true): Governorate
{
    return Governorate::create([
        'country_id' => $country->id,
        'name' => ['en' => $en, 'ar' => $en],
        'status' => $status,
    ]);
}

function sfCity(Governorate $governorate, string $en = 'Dokki'): City
{
    return City::create([
        'governorate_id' => $governorate->id,
        'name' => ['en' => $en, 'ar' => $en],
    ]);
}

it('lists active countries for a guest without a token', function () {
    $active = sfCountry('Egypt', true);
    sfCountry('Hidden', false);

    $res = $this->getJson('/api/v1/general/countries')->assertOk()->assertJsonPath('success', true);

    expect($res->json('data'))->toHaveCount(1)
        ->and($res->json('data.0.id'))->toBe($active->id);
});

it('shows a country and 404s an inactive or unknown one', function () {
    $active = sfCountry('Egypt', true);
    $inactive = sfCountry('Hidden', false);

    $this->getJson("/api/v1/general/countries/{$active->id}")->assertOk()->assertJsonPath('data.id', $active->id);
    $this->getJson("/api/v1/general/countries/{$inactive->id}")->assertNotFound();
    $this->getJson('/api/v1/general/countries/999999')->assertNotFound();
});

it('lists active governorates and shows one with its relations', function () {
    $country = sfCountry();
    $active = sfGovernorate($country, 'Giza', true);
    sfGovernorate($country, 'Hidden', false);

    $res = $this->getJson('/api/v1/general/governorates')->assertOk();
    expect($res->json('data'))->toHaveCount(1)
        ->and($res->json('data.0.id'))->toBe($active->id);

    $this->getJson("/api/v1/general/governorates/{$active->id}")->assertOk()->assertJsonPath('data.id', $active->id);
    $this->getJson('/api/v1/general/governorates/999999')->assertNotFound();
});

it('lists every city because the cities table has no status column', function () {
    $country = sfCountry();
    $governorate = sfGovernorate($country);
    $first = sfCity($governorate, 'Dokki');
    $second = sfCity($governorate, 'Mohandessin');

    $res = $this->getJson('/api/v1/general/cities')->assertOk();
    expect(collect($res->json('data'))->pluck('id')->sort()->values()->all())
        ->toBe(collect([$first->id, $second->id])->sort()->values()->all());

    $this->getJson("/api/v1/general/cities/{$first->id}")->assertOk()->assertJsonPath('data.id', $first->id);
    $this->getJson('/api/v1/general/cities/999999')->assertNotFound();
});
