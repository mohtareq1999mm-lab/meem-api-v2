<?php

// G2: governorates parity port. Route surface = legacy Rest/Routes.php lines 228-232
// (change-status + {id}/fast-shipping + {id}/cities + apiResource), under /api/v1
// in the legacy admin group (auth:sanctum + throttle:admin + lang).

use App\Enums\Permission as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\Geo\Models\City;
use Modules\Geo\Models\Country;
use Modules\Geo\Models\Governorate;
use Modules\Shipping\Models\ShippingPrice;
use Modules\Users\Models\User;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function govAdmin(array $permissions = []): User
{
    $user = User::factory()->create(['type' => 'admin']);
    foreach ($permissions as $p) {
        Permission::findOrCreate($p, 'api');
        $user->givePermissionTo($p);
    }
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function govCountry(): Country
{
    return Country::create([
        'name' => ['en' => 'Egypt', 'ar' => 'مصر'],
        'phone_code' => '20',
        'status' => true,
    ]);
}

function govMake(Country $country, string $en = 'Giza', string $ar = 'الجيزة', bool $status = true): Governorate
{
    return Governorate::create([
        'country_id' => $country->id,
        'name' => ['en' => $en, 'ar' => $ar],
        'status' => $status,
    ]);
}

// ---- auth + permission matrix ----

it('rejects every governorates route without a token', function () {
    $this->getJson('/api/v1/governorates')->assertUnauthorized();
    $this->postJson('/api/v1/governorates', [])->assertUnauthorized();
    $this->getJson('/api/v1/governorates/1')->assertUnauthorized();
    $this->putJson('/api/v1/governorates/1', [])->assertUnauthorized();
    $this->deleteJson('/api/v1/governorates/1')->assertUnauthorized();
    $this->getJson('/api/v1/governorates/1/cities')->assertUnauthorized();
    $this->putJson('/api/v1/governorates/1/fast-shipping', [])->assertUnauthorized();
    $this->putJson('/api/v1/governorates/change-status', [])->assertUnauthorized();
});

it('gates each governorates route on its own legacy permission', function (string $method, string $uri, string $permission) {
    govAdmin();
    expect($this->json($method, $uri)->status())->toBe(403);

    govAdmin([$permission]);
    expect($this->json($method, $uri, [])->status())->not->toBe(403);
})->with([
    ['GET', '/api/v1/governorates', P::VIEW_GOVERNORATE],
    ['POST', '/api/v1/governorates', P::CREATE_GOVERNORATE],
    ['GET', '/api/v1/governorates/1', P::VIEW_GOVERNORATE],
    ['PUT', '/api/v1/governorates/1', P::UPDATE_GOVERNORATE],
    ['DELETE', '/api/v1/governorates/1', P::DELETE_GOVERNORATE],
    ['GET', '/api/v1/governorates/1/cities', P::VIEW_GOVERNORATE],
    ['PUT', '/api/v1/governorates/1/fast-shipping', P::UPDATE_GOVERNORATE],
    ['PUT', '/api/v1/governorates/change-status', P::UPDATE_GOVERNORATE],
]);

// ---- index ----

it('lists governorates newest first as a flat data list', function () {
    govAdmin([P::VIEW_GOVERNORATE]);
    $country = govCountry();
    $first = govMake($country, 'Giza', 'الجيزة');
    $second = govMake($country, 'Aswan', 'أسوان');

    $response = $this->getJson('/api/v1/governorates')->assertOk();

    expect($response->json('success'))->toBeTrue()
        ->and($response->json('data'))->toHaveCount(2)
        ->and($response->json('data.0.id'))->toBe($second->id)
        ->and($response->json('data.1.id'))->toBe($first->id)
        ->and($response->json('data.0'))->toHaveKeys(['id', 'country_id', 'name', 'status', 'is_fast_shipping_enabled', 'created_at']);
});

it('reads the limit parameter, not per_page, on the governorates list', function () {
    govAdmin([P::VIEW_GOVERNORATE]);
    $country = govCountry();
    foreach (range(1, 3) as $i) {
        govMake($country, "Gov {$i}", "محافظة {$i}");
    }

    expect($this->getJson('/api/v1/governorates?limit=2')->json('data'))->toHaveCount(2)
        ->and($this->getJson('/api/v1/governorates?per_page=2')->json('data'))->toHaveCount(3);
});

it('filters governorates by status and by country', function () {
    govAdmin([P::VIEW_GOVERNORATE]);
    $egypt = govCountry();
    $qatar = Country::create(['name' => ['en' => 'Qatar', 'ar' => 'قطر'], 'status' => true]);
    govMake($egypt, 'Giza', 'الجيزة', true);
    govMake($egypt, 'Aswan', 'أسوان', false);
    govMake($qatar, 'Doha', 'الدوحة', true);

    expect($this->getJson('/api/v1/governorates?status=1')->json('data'))->toHaveCount(2)
        ->and($this->getJson('/api/v1/governorates?status=0')->json('data.0.name'))->toBe('Aswan')
        ->and($this->getJson('/api/v1/governorates?country_id='.$egypt->id)->json('data'))->toHaveCount(2)
        ->and($this->getJson('/api/v1/governorates?search=doha')->json('data'))->toHaveCount(1);
});

// ---- store ----

it('creates a governorate with both translations', function () {
    govAdmin([P::CREATE_GOVERNORATE]);
    $country = govCountry();

    $response = $this->postJson('/api/v1/governorates', [
        'country_id' => $country->id,
        'name' => ['en' => 'Giza', 'ar' => 'الجيزة'],
        'status' => 1,
        'is_fast_shipping_enabled' => true,
    ])->assertCreated();

    expect($response->json('data.name'))->toBe('Giza')
        ->and($response->json('data.country_id'))->toBe($country->id)
        ->and($response->json('data.is_fast_shipping_enabled'))->toBeTrue();

    $governorate = Governorate::firstOrFail();
    expect($governorate->getTranslation('name', 'ar'))->toBe('الجيزة');
});

it('creates the nested shipping price with the governorate', function () {
    govAdmin([P::CREATE_GOVERNORATE]);
    $country = govCountry();

    $this->postJson('/api/v1/governorates', [
        'country_id' => $country->id,
        'name' => ['en' => 'Giza', 'ar' => 'الجيزة'],
        'shipping_price' => ['price' => 25.5, 'estimated_days' => 2, 'status' => true],
    ])->assertCreated();

    $price = ShippingPrice::firstOrFail();
    expect($price->governorate_id)->toBe(Governorate::firstOrFail()->id)
        ->and((float) $price->price)->toBe(25.5)
        ->and($price->estimated_days)->toBe(2);
});

it('validates the governorate store payload', function (array $payload, string $field) {
    govAdmin([P::CREATE_GOVERNORATE]);

    $this->postJson('/api/v1/governorates', $payload)->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([
    'no country' => [['name' => ['en' => 'Giza', 'ar' => 'الجيزة']], 'country_id'],
    'unknown country' => [['country_id' => 999, 'name' => ['en' => 'Giza', 'ar' => 'الجيزة']], 'country_id'],
    'no name' => [['country_id' => 1], 'name'],
    'missing ar' => [['country_id' => 1, 'name' => ['en' => 'Giza']], 'name.ar'],
    'short name' => [['country_id' => 1, 'name' => ['en' => 'G', 'ar' => 'ج']], 'name.en'],
    'bad price' => [['country_id' => 1, 'name' => ['en' => 'Giza', 'ar' => 'الجيزة'], 'shipping_price' => ['price' => 'free']], 'shipping_price.price'],
]);

// ---- show / update / destroy ----

it('shows a governorate with its country, cities and shipping price', function () {
    govAdmin([P::VIEW_GOVERNORATE]);
    $country = govCountry();
    $governorate = govMake($country);
    City::create(['governorate_id' => $governorate->id, 'name' => ['en' => 'Dokki', 'ar' => 'الدقي']]);
    ShippingPrice::create(['governorate_id' => $governorate->id, 'price' => 30, 'estimated_days' => 3, 'status' => true]);

    $response = $this->getJson('/api/v1/governorates/'.$governorate->id)->assertOk();

    expect($response->json('data.name'))->toBe(['ar' => 'الجيزة', 'en' => 'Giza'])
        ->and($response->json('data.country.name'))->toBe('Egypt')
        ->and($response->json('data.cities.0.name'))->toBe('Dokki')
        ->and($response->json('data.shipping_price.price'))->toBe(30);
});

it('answers 404 with the generic NOT_FOUND message for unknown governorates', function () {
    govAdmin([P::VIEW_GOVERNORATE, P::UPDATE_GOVERNORATE, P::DELETE_GOVERNORATE]);

    $this->getJson('/api/v1/governorates/999')->assertNotFound()->assertJsonPath('success', false);
    $this->putJson('/api/v1/governorates/999', ['status' => 1])->assertNotFound();
    $this->deleteJson('/api/v1/governorates/999')->assertNotFound();
    $this->getJson('/api/v1/governorates/999/cities')->assertNotFound();
});

it('updates a governorate and upserts its nested shipping price', function () {
    govAdmin([P::UPDATE_GOVERNORATE]);
    $country = govCountry();
    $governorate = govMake($country);

    $this->putJson('/api/v1/governorates/'.$governorate->id, [
        'name' => ['en' => 'Giza City', 'ar' => 'مدينة الجيزة'],
        'shipping_price' => ['price' => 40, 'estimated_days' => 1],
    ])->assertOk()->assertJsonPath('data.name', 'Giza City');

    expect(ShippingPrice::count())->toBe(1)
        ->and((float) ShippingPrice::firstOrFail()->price)->toBe(40.0);

    $this->putJson('/api/v1/governorates/'.$governorate->id, [
        'shipping_price' => ['price' => 45],
    ])->assertOk();

    expect(ShippingPrice::count())->toBe(1)
        ->and((float) ShippingPrice::firstOrFail()->price)->toBe(45.0);
});

it('deletes a governorate that has no cities', function () {
    govAdmin([P::DELETE_GOVERNORATE]);
    $governorate = govMake(govCountry());

    $this->deleteJson('/api/v1/governorates/'.$governorate->id)->assertOk()
        ->assertJsonPath('success', true);

    expect(Governorate::count())->toBe(0);
});

it('refuses to delete a governorate that still has cities', function () {
    govAdmin([P::DELETE_GOVERNORATE]);
    $governorate = govMake(govCountry());
    City::create(['governorate_id' => $governorate->id, 'name' => ['en' => 'Dokki', 'ar' => 'الدقي']]);

    // Legacy quirk pinned: the repository throws a plain InvalidArgumentException, which
    // the handler renders as a 500, not a 4xx.
    $this->deleteJson('/api/v1/governorates/'.$governorate->id)->assertStatus(500);

    expect(Governorate::count())->toBe(1);
});

it('lists a governorate cities through the dedicated endpoint', function () {
    govAdmin([P::VIEW_GOVERNORATE]);
    $governorate = govMake(govCountry());
    City::create(['governorate_id' => $governorate->id, 'name' => ['en' => 'Dokki', 'ar' => 'الدقي']]);
    City::create(['governorate_id' => $governorate->id, 'name' => ['en' => 'Haram', 'ar' => 'الهرم']]);

    $response = $this->getJson('/api/v1/governorates/'.$governorate->id.'/cities')->assertOk();

    expect($response->json('data.cities'))->toHaveCount(2)
        ->and($response->json('data.name'))->toBe('Giza');
});

// ---- bulk status + fast shipping ----

it('updates governorate status in bulk without a data payload', function () {
    govAdmin([P::UPDATE_GOVERNORATE]);
    $country = govCountry();
    $a = govMake($country, 'Giza', 'الجيزة');
    $b = govMake($country, 'Aswan', 'أسوان');

    $response = $this->putJson('/api/v1/governorates/change-status', [
        'ids' => [$a->id, $b->id],
        'status' => 0,
    ])->assertOk();

    // Legacy quirk pinned: unlike the countries version this body carries no `data` key.
    expect($response->json('data'))->toBeNull()
        ->and($a->refresh()->status)->toBeFalse()
        ->and($b->refresh()->status)->toBeFalse();
});

it('validates the governorate bulk status payload against the governorates table', function () {
    govAdmin([P::UPDATE_GOVERNORATE]);
    govMake(govCountry());

    $this->putJson('/api/v1/governorates/change-status', ['ids' => [999], 'status' => 1])
        ->assertUnprocessable()->assertJsonValidationErrors('ids.0');
});

it('toggles fast shipping and requires the boolean flag', function () {
    govAdmin([P::UPDATE_GOVERNORATE]);
    $governorate = govMake(govCountry());

    $this->putJson('/api/v1/governorates/'.$governorate->id.'/fast-shipping', [])
        ->assertUnprocessable()->assertJsonValidationErrors('is_fast_shipping_enabled');

    $this->putJson('/api/v1/governorates/'.$governorate->id.'/fast-shipping', ['is_fast_shipping_enabled' => true])
        ->assertOk()->assertJsonPath('data.is_fast_shipping_enabled', true);

    expect($governorate->refresh()->is_fast_shipping_enabled)->toBeTrue();
});

// ---- cache ----

it('flushes the governorates cache tag on controller writes', function () {
    govAdmin([P::VIEW_GOVERNORATE, P::CREATE_GOVERNORATE]);
    $country = govCountry();
    govMake($country, 'Giza', 'الجيزة');

    $this->getJson('/api/v1/governorates')->assertOk()->assertJsonCount(1, 'data');

    govMake($country, 'Aswan', 'أسوان');
    $this->getJson('/api/v1/governorates')->assertJsonCount(1, 'data');

    $this->postJson('/api/v1/governorates', [
        'country_id' => $country->id,
        'name' => ['en' => 'Luxor', 'ar' => 'الأقصر'],
    ])->assertCreated();

    $this->getJson('/api/v1/governorates')->assertJsonCount(3, 'data');
});
