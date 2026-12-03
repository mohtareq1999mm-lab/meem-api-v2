<?php

// G3: cities parity port. Route surface = legacy Rest/Routes.php lines 234-235
// (apiResource cities), under /api/v1 in the legacy admin group.

use App\Enums\Permission as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\Geo\Models\City;
use Modules\Geo\Models\Country;
use Modules\Geo\Models\Governorate;
use Modules\Users\Models\User;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function cityAdmin(array $permissions = []): User
{
    $user = User::factory()->create(['type' => 'admin']);
    foreach ($permissions as $p) {
        Permission::findOrCreate($p, 'api');
        $user->givePermissionTo($p);
    }
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function cityGovernorate(string $en = 'Giza', string $ar = 'الجيزة'): Governorate
{
    $country = Country::create([
        'name' => ['en' => 'Egypt', 'ar' => 'مصر'],
        'status' => true,
    ]);

    return Governorate::create([
        'country_id' => $country->id,
        'name' => ['en' => $en, 'ar' => $ar],
        'status' => true,
    ]);
}

function cityMake(Governorate $governorate, string $en = 'Dokki', string $ar = 'الدقي'): City
{
    return City::create([
        'governorate_id' => $governorate->id,
        'name' => ['en' => $en, 'ar' => $ar],
    ]);
}

it('rejects every cities route without a token', function () {
    $this->getJson('/api/v1/cities')->assertUnauthorized();
    $this->postJson('/api/v1/cities', [])->assertUnauthorized();
    $this->getJson('/api/v1/cities/1')->assertUnauthorized();
    $this->putJson('/api/v1/cities/1', [])->assertUnauthorized();
    $this->deleteJson('/api/v1/cities/1')->assertUnauthorized();
});

it('gates each cities route on its own legacy permission', function (string $method, string $uri, string $permission) {
    cityAdmin();
    expect($this->json($method, $uri)->status())->toBe(403);

    cityAdmin([$permission]);
    expect($this->json($method, $uri, [])->status())->not->toBe(403);
})->with([
    ['GET', '/api/v1/cities', P::VIEW_CITY],
    ['POST', '/api/v1/cities', P::CREATE_CITY],
    ['GET', '/api/v1/cities/1', P::VIEW_CITY],
    ['PUT', '/api/v1/cities/1', P::UPDATE_CITY],
    ['DELETE', '/api/v1/cities/1', P::DELETE_CITY],
]);

it('lists cities newest first as a flat data list', function () {
    cityAdmin([P::VIEW_CITY]);
    $governorate = cityGovernorate();
    $first = cityMake($governorate, 'Dokki', 'الدقي');
    $second = cityMake($governorate, 'Haram', 'الهرم');

    $response = $this->getJson('/api/v1/cities')->assertOk();

    expect($response->json('success'))->toBeTrue()
        ->and($response->json('data'))->toHaveCount(2)
        ->and($response->json('data.0.id'))->toBe($second->id)
        ->and($response->json('data.1.id'))->toBe($first->id)
        ->and($response->json('data.0'))->toHaveKeys(['id', 'governorate_id', 'name', 'created_at']);
});

it('reads per_page on the cities list, unlike the governorates list', function () {
    cityAdmin([P::VIEW_CITY]);
    $governorate = cityGovernorate();
    foreach (range(1, 3) as $i) {
        cityMake($governorate, "City {$i}", "مدينة {$i}");
    }

    expect($this->getJson('/api/v1/cities?per_page=2')->json('data'))->toHaveCount(2);
});

it('filters cities by governorate and searches both translations', function () {
    cityAdmin([P::VIEW_CITY]);
    $giza = cityGovernorate('Giza', 'الجيزة');
    $aswan = cityGovernorate('Aswan', 'أسوان');
    cityMake($giza, 'Dokki', 'الدقي');
    cityMake($aswan, 'Edfu', 'إدفو');

    expect($this->getJson('/api/v1/cities?governorate_id='.$giza->id)->json('data'))->toHaveCount(1)
        ->and($this->getJson('/api/v1/cities?governorate_id='.$giza->id)->json('data.0.name'))->toBe('Dokki')
        ->and($this->getJson('/api/v1/cities?search=edfu')->json('data'))->toHaveCount(1)
        ->and($this->getJson('/api/v1/cities?search=الدقي')->json('data'))->toHaveCount(1);
});

it('creates a city with both translations', function () {
    cityAdmin([P::CREATE_CITY]);
    $governorate = cityGovernorate();

    $response = $this->postJson('/api/v1/cities', [
        'governorate_id' => $governorate->id,
        'name' => ['en' => 'Dokki', 'ar' => 'الدقي'],
    ])->assertCreated();

    expect($response->json('data.name'))->toBe('Dokki')
        ->and($response->json('data.governorate_id'))->toBe($governorate->id);

    $city = City::firstOrFail();
    expect($city->getTranslation('name', 'ar'))->toBe('الدقي');
});

it('accepts a status field on create but drops it, because cities has no status column', function () {
    cityAdmin([P::CREATE_CITY]);
    $governorate = cityGovernorate();

    $this->postJson('/api/v1/cities', [
        'governorate_id' => $governorate->id,
        'name' => ['en' => 'Dokki', 'ar' => 'الدقي'],
        'status' => 1,
    ])->assertCreated();

    expect(City::firstOrFail()->getAttributes())->not->toHaveKey('status');
});

it('validates the city store payload', function (array $payload, string $field) {
    cityAdmin([P::CREATE_CITY]);

    $this->postJson('/api/v1/cities', $payload)->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([
    'no governorate' => [['name' => ['en' => 'Dokki', 'ar' => 'الدقي']], 'governorate_id'],
    'unknown governorate' => [['governorate_id' => 999, 'name' => ['en' => 'Dokki', 'ar' => 'الدقي']], 'governorate_id'],
    'missing en' => [['governorate_id' => 1, 'name' => ['ar' => 'الدقي']], 'name.en'],
    'missing ar' => [['governorate_id' => 1, 'name' => ['en' => 'Dokki']], 'name.ar'],
    'short name' => [['governorate_id' => 1, 'name' => ['en' => 'D', 'ar' => 'د']], 'name.en'],
    'bad status' => [['governorate_id' => 1, 'name' => ['en' => 'Dokki', 'ar' => 'الدقي'], 'status' => 5], 'status'],
]);

it('rejects a duplicate city name in either language', function () {
    cityAdmin([P::CREATE_CITY]);
    $governorate = cityGovernorate();
    cityMake($governorate, 'Dokki', 'الدقي');

    $this->postJson('/api/v1/cities', ['governorate_id' => $governorate->id, 'name' => ['en' => 'Dokki', 'ar' => 'الهرم']])
        ->assertUnprocessable()->assertJsonValidationErrors('name.en');

    $this->postJson('/api/v1/cities', ['governorate_id' => $governorate->id, 'name' => ['en' => 'Haram', 'ar' => 'الدقي']])
        ->assertUnprocessable()->assertJsonValidationErrors('name.ar');
});

it('shows a city with both translations and 404s with the generic notice', function () {
    cityAdmin([P::VIEW_CITY]);
    $governorate = cityGovernorate();
    $city = cityMake($governorate, 'Dokki', 'الدقي');

    $this->getJson('/api/v1/cities/'.$city->id)->assertOk()
        ->assertJsonPath('data.name', ['ar' => 'الدقي', 'en' => 'Dokki'])
        ->assertJsonPath('data.governorate_id', $governorate->id);

    $this->getJson('/api/v1/cities/999')->assertNotFound()->assertJsonPath('success', false);
});

it('updates a city and ignores its own name on the unique check', function () {
    cityAdmin([P::UPDATE_CITY]);
    $governorate = cityGovernorate();
    $city = cityMake($governorate, 'Dokki', 'الدقي');

    $this->putJson('/api/v1/cities/'.$city->id, ['name' => ['en' => 'Dokki', 'ar' => 'الدقي']])
        ->assertOk()->assertJsonPath('data.name', 'Dokki');

    $this->putJson('/api/v1/cities/'.$city->id, ['name' => ['en' => 'Dokki City', 'ar' => 'مدينة الدقي']])
        ->assertOk();

    expect($city->refresh()->getTranslation('name', 'en'))->toBe('Dokki City');
    $this->putJson('/api/v1/cities/999', ['name' => ['en' => 'X Y']])->assertNotFound();
});

it('deletes a city', function () {
    cityAdmin([P::DELETE_CITY]);
    $city = cityMake(cityGovernorate());

    $this->deleteJson('/api/v1/cities/'.$city->id)->assertOk()->assertJsonPath('success', true);
    expect(City::count())->toBe(0);

    $this->deleteJson('/api/v1/cities/'.$city->id)->assertNotFound();
});

it('flushes the cities cache tag on controller writes', function () {
    cityAdmin([P::VIEW_CITY, P::CREATE_CITY]);
    $governorate = cityGovernorate();
    cityMake($governorate, 'Dokki', 'الدقي');

    $this->getJson('/api/v1/cities')->assertOk()->assertJsonCount(1, 'data');

    cityMake($governorate, 'Haram', 'الهرم');
    $this->getJson('/api/v1/cities')->assertJsonCount(1, 'data');

    $this->postJson('/api/v1/cities', [
        'governorate_id' => $governorate->id,
        'name' => ['en' => 'Imbaba', 'ar' => 'إمبابة'],
    ])->assertCreated();

    $this->getJson('/api/v1/cities')->assertJsonCount(3, 'data');
});
