<?php

// G1: countries parity port. Route surface = legacy Rest/Routes.php lines 223-226
// (apiResource countries + countries/{id}/governorates + countries/change-status),
// served under /api/v1 in the legacy admin group (auth:sanctum + throttle:admin + lang).

use App\Enums\Permission as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\Geo\Models\Country;
use Modules\Geo\Models\Governorate;
use Modules\Users\Models\User;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function geoAdmin(array $permissions = []): User
{
    $user = User::factory()->create(['type' => 'admin']);
    foreach ($permissions as $p) {
        Permission::findOrCreate($p, 'api');
        $user->givePermissionTo($p);
    }
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function geoCountry(string $en = 'Egypt', string $ar = 'مصر', bool $status = true): Country
{
    return Country::create([
        'name' => ['en' => $en, 'ar' => $ar],
        'phone_code' => '20',
        'status' => $status,
    ]);
}

// ---- auth + permission matrix ----

it('rejects every countries route without a token', function () {
    $this->getJson('/api/v1/countries')->assertUnauthorized();
    $this->postJson('/api/v1/countries', [])->assertUnauthorized();
    $this->getJson('/api/v1/countries/1')->assertUnauthorized();
    $this->putJson('/api/v1/countries/1', [])->assertUnauthorized();
    $this->deleteJson('/api/v1/countries/1')->assertUnauthorized();
    $this->getJson('/api/v1/countries/1/governorates')->assertUnauthorized();
    $this->postJson('/api/v1/countries/change-status', [])->assertUnauthorized();
});

it('gates each countries route on its own legacy permission', function (string $method, string $uri, string $permission) {
    geoAdmin();
    $this->json($method, $uri)->assertForbidden();

    geoAdmin([$permission]);
    expect($this->json($method, $uri, [])->status())->not->toBe(403);
})->with([
    ['GET', '/api/v1/countries', P::VIEW_COUNTRY],
    ['POST', '/api/v1/countries', P::CREATE_COUNTRY],
    ['GET', '/api/v1/countries/1', P::VIEW_COUNTRY],
    ['PUT', '/api/v1/countries/1', P::UPDATE_COUNTRY],
    ['DELETE', '/api/v1/countries/1', P::DELETE_COUNTRY],
    ['GET', '/api/v1/countries/1/governorates', P::VIEW_COUNTRY],
    ['POST', '/api/v1/countries/change-status', P::UPDATE_COUNTRY],
]);

// ---- index ----

it('lists countries newest first with the legacy pagination envelope', function () {
    geoAdmin([P::VIEW_COUNTRY]);
    $first = geoCountry('Egypt', 'مصر');
    $second = geoCountry('Qatar', 'قطر');

    $response = $this->getJson('/api/v1/countries')->assertOk();

    // Legacy quirk pinned: apiResponse json-encodes the paginated resource collection
    // directly, so the payload is a flat `data` list with no links/meta envelope.
    expect($response->json('success'))->toBeTrue()
        ->and($response->json('message'))->not->toBe('FETCH_DATA_SUCCESSFULLY')
        ->and($response->json('data'))->toHaveCount(2)
        ->and($response->json('data.0.id'))->toBe($second->id)
        ->and($response->json('data.1.id'))->toBe($first->id)
        ->and(array_keys($response->json('data')))->toBe([0, 1])
        ->and($response->json('data.0'))->toHaveKeys(['id', 'name', 'phone_code', 'status', 'created_at']);
});

it('returns the localized name string on index, not the translation map', function () {
    geoAdmin([P::VIEW_COUNTRY]);
    geoCountry('Egypt', 'مصر');

    $this->getJson('/api/v1/countries')->assertOk()
        ->assertJsonPath('data.0.name', 'Egypt');

    $this->getJson('/api/v1/countries', ['lang' => 'ar'])->assertOk()
        ->assertJsonPath('data.0.name', 'مصر');
});

it('filters by status and treats status=0 as inactive', function () {
    geoAdmin([P::VIEW_COUNTRY]);
    geoCountry('Egypt', 'مصر', true);
    geoCountry('Qatar', 'قطر', false);

    expect($this->getJson('/api/v1/countries?status=1')->json('data'))->toHaveCount(1)
        ->and($this->getJson('/api/v1/countries?status=1')->json('data.0.name'))->toBe('Egypt')
        ->and($this->getJson('/api/v1/countries?status=0')->json('data'))->toHaveCount(1)
        ->and($this->getJson('/api/v1/countries?status=0')->json('data.0.name'))->toBe('Qatar');
});

it('searches both translation columns', function () {
    geoAdmin([P::VIEW_COUNTRY]);
    geoCountry('Egypt', 'مصر');
    geoCountry('Qatar', 'قطر');

    expect($this->getJson('/api/v1/countries?search=egy')->json('data'))->toHaveCount(1)
        ->and($this->getJson('/api/v1/countries?search=egy')->json('data.0.name'))->toBe('Egypt')
        ->and($this->getJson('/api/v1/countries?search=قطر')->json('data'))->toHaveCount(1)
        ->and($this->getJson('/api/v1/countries?search=zzz')->json('data'))->toHaveCount(0);
});

it('honours per_page', function () {
    geoAdmin([P::VIEW_COUNTRY]);
    foreach (range(1, 3) as $i) {
        geoCountry("Country {$i}", "دولة {$i}");
    }

    expect($this->getJson('/api/v1/countries?per_page=2')->json('data'))->toHaveCount(2);
});

// ---- store ----

it('creates a country with both translations', function () {
    geoAdmin([P::CREATE_COUNTRY]);

    $response = $this->postJson('/api/v1/countries', [
        'name' => ['en' => 'Egypt', 'ar' => 'مصر'],
        'phone_code' => '20',
        'status' => 1,
    ])->assertCreated();

    expect($response->json('success'))->toBeTrue()
        ->and($response->json('message'))->not->toBe('COUNTRY_CREATED_SUCCESSFULLY')
        ->and($response->json('data.name'))->toBe('Egypt');

    $country = Country::firstOrFail();
    expect($country->getTranslation('name', 'en'))->toBe('Egypt')
        ->and($country->getTranslation('name', 'ar'))->toBe('مصر')
        ->and($country->status)->toBeTrue()
        ->and($country->phone_code)->toBe('20');
});

it('validates the store payload the legacy way', function (array $payload, string $field) {
    geoAdmin([P::CREATE_COUNTRY]);

    $this->postJson('/api/v1/countries', $payload)->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'missing en' => [['name' => ['ar' => 'مصر']], 'name.en'],
    'missing ar' => [['name' => ['en' => 'Egypt']], 'name.ar'],
    'too short' => [['name' => ['en' => 'E', 'ar' => 'م']], 'name.en'],
    'too long' => [['name' => ['en' => str_repeat('a', 51), 'ar' => 'مصر']], 'name.en'],
    'status not 0/1' => [['name' => ['en' => 'Egypt', 'ar' => 'مصر'], 'status' => 2], 'status'],
    'phone code too long' => [['name' => ['en' => 'Egypt', 'ar' => 'مصر'], 'phone_code' => '123456'], 'phone_code'],
]);

it('rejects a duplicate name in either language', function () {
    geoAdmin([P::CREATE_COUNTRY]);
    geoCountry('Egypt', 'مصر');

    $this->postJson('/api/v1/countries', ['name' => ['en' => 'Egypt', 'ar' => 'قطر']])
        ->assertUnprocessable()->assertJsonValidationErrors('name.en');

    $this->postJson('/api/v1/countries', ['name' => ['en' => 'Qatar', 'ar' => 'مصر']])
        ->assertUnprocessable()->assertJsonValidationErrors('name.ar');
});

// ---- show / update / destroy ----

it('shows a country with both translations and its governorates', function () {
    geoAdmin([P::VIEW_COUNTRY]);
    $country = geoCountry();
    Governorate::create(['country_id' => $country->id, 'name' => ['en' => 'Giza', 'ar' => 'الجيزة'], 'status' => true]);

    $response = $this->getJson("/api/v1/countries/{$country->id}")->assertOk();

    expect($response->json('data.name'))->toBe(['ar' => 'مصر', 'en' => 'Egypt'])
        ->and($response->json('data.governorates.0.name'))->toBe('Giza')
        ->and($response->json('data.governorates.0.is_fast_shipping_enabled'))->toBeFalse();
});

it('answers 404 for an unknown country on show, update, destroy and governorates', function () {
    geoAdmin([P::VIEW_COUNTRY, P::UPDATE_COUNTRY, P::DELETE_COUNTRY]);

    $this->getJson('/api/v1/countries/999')->assertNotFound()->assertJsonPath('success', false);
    $this->putJson('/api/v1/countries/999', ['phone_code' => '1'])->assertNotFound();
    $this->deleteJson('/api/v1/countries/999')->assertNotFound();
    $this->getJson('/api/v1/countries/999/governorates')->assertNotFound();
});

it('updates a country and ignores its own name on the unique check', function () {
    geoAdmin([P::UPDATE_COUNTRY]);
    $country = geoCountry('Egypt', 'مصر');

    $response = $this->putJson("/api/v1/countries/{$country->id}", [
        'name' => ['en' => 'Egypt', 'ar' => 'مصر'],
        'phone_code' => '02',
        'status' => 0,
    ])->assertOk();

    expect($response->json('data.phone_code'))->toBe('02')
        ->and($response->json('data.status'))->toBeFalse()
        ->and($country->refresh()->getTranslation('name', 'en'))->toBe('Egypt');
});

it('deletes a country and cascades its governorates', function () {
    geoAdmin([P::DELETE_COUNTRY]);
    $country = geoCountry();
    Governorate::create(['country_id' => $country->id, 'name' => ['en' => 'Giza', 'ar' => 'الجيزة']]);

    $this->deleteJson("/api/v1/countries/{$country->id}")->assertOk()
        ->assertJsonPath('message', fn ($m) => $m !== 'COUNTRY_DELETED_SUCCESSFULLY');

    expect(Country::count())->toBe(0)
        ->and(Governorate::count())->toBe(0);
});

it('lists a country governorates through the dedicated endpoint', function () {
    geoAdmin([P::VIEW_COUNTRY]);
    $country = geoCountry();
    Governorate::create(['country_id' => $country->id, 'name' => ['en' => 'Giza', 'ar' => 'الجيزة']]);
    Governorate::create(['country_id' => $country->id, 'name' => ['en' => 'Aswan', 'ar' => 'أسوان']]);

    $response = $this->getJson("/api/v1/countries/{$country->id}/governorates")->assertOk();

    // Legacy quirk pinned: only the `countries.show` route name switches the name field
    // to the {ar,en} map, so this endpoint answers with the active-locale string.
    expect($response->json('data.governorates'))->toHaveCount(2)
        ->and($response->json('data.name'))->toBe('Egypt');
});

// ---- bulk status ----

it('updates status in bulk and reports how many rows changed', function () {
    geoAdmin([P::UPDATE_COUNTRY]);
    $a = geoCountry('Egypt', 'مصر');
    $b = geoCountry('Qatar', 'قطر');

    $response = $this->postJson('/api/v1/countries/change-status', [
        'ids' => [$a->id, $b->id],
        'status' => 0,
    ])->assertOk();

    expect($response->json('data.updated'))->toBe(2)
        ->and($a->refresh()->status)->toBeFalse()
        ->and($b->refresh()->status)->toBeFalse();
});

it('validates the bulk status payload', function (array $payload, string $field) {
    geoAdmin([P::UPDATE_COUNTRY]);
    $country = geoCountry();

    $this->postJson('/api/v1/countries/change-status', $payload)
        ->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([
    'no ids' => [['status' => 1], 'ids'],
    'empty ids' => [['ids' => [], 'status' => 1], 'ids'],
    'unknown id' => [['ids' => [999], 'status' => 1], 'ids.0'],
    'no status' => [['ids' => [1]], 'status'],
    'bad status' => [['ids' => [1], 'status' => 5], 'status'],
]);

// ---- cache behaviour (HasCache port) ----

it('serves the cached index payload until the countries tag is flushed', function () {
    geoAdmin([P::VIEW_COUNTRY, P::CREATE_COUNTRY]);
    geoCountry('Egypt', 'مصر');

    $this->getJson('/api/v1/countries')->assertOk()->assertJsonCount(1, 'data');

    // A write that bypasses the controller leaves the cached payload in place.
    geoCountry('Qatar', 'قطر');
    $this->getJson('/api/v1/countries')->assertJsonCount(1, 'data');

    // A write through the controller flushes the tag, so the next read is fresh.
    $this->postJson('/api/v1/countries', ['name' => ['en' => 'Oman', 'ar' => 'عمان']])->assertCreated();
    $this->getJson('/api/v1/countries')->assertJsonCount(3, 'data');
});
