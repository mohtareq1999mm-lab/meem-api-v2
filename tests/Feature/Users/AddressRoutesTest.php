<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\Geo\Models\Country;
use Modules\Geo\Models\Governorate;
use Modules\Users\Models\Address;
use Modules\Users\Models\User;

uses(RefreshDatabase::class);

function addrPayload(array $over = []): array
{
    return $over + [
        'title' => 'Home',
        'address' => ['zip' => '11511', 'city' => 'Cairo', 'state' => 'Cairo', 'country' => 'EG', 'street_address' => '1 Tahrir'],
    ];
}

function me(): User
{
    $u = User::factory()->customer()->create();
    Sanctum::actingAs($u, ['*'], 'sanctum');

    return $u;
}

it('rejects every address route without a token', function () {
    $this->getJson('/api/v1/address')->assertUnauthorized();
    $this->postJson('/api/v1/address', addrPayload())->assertUnauthorized();
    $this->getJson('/api/v1/address/1')->assertUnauthorized();
    $this->putJson('/api/v1/address/1', [])->assertUnauthorized();
    $this->deleteJson('/api/v1/address/1')->assertUnauthorized();
});

// Legacy quirk: the list message key is the bare string "success", which the translator does not know, so the body says "Something went wrong." with success true.
it('lists only the caller addresses', function () {
    $u = me();
    $other = User::factory()->create();
    Address::create(addrPayload(['customer_id' => $u->id]));
    Address::create(addrPayload(['customer_id' => $other->id]));

    $res = $this->getJson('/api/v1/address')->assertOk();

    $res->assertJsonPath('message', 'Something went wrong.')->assertJsonCount(1, 'data');
    expect(array_keys($res->json('data.0')))->toBe(['id', 'title', 'address', 'location', 'customer_id', 'governorate_id', 'created_at']);
});

it('creates for the caller and ignores a posted customer_id, with the legacy 201 message', function () {
    $u = me();
    $other = User::factory()->create();

    $res = $this->postJson('/api/v1/address', addrPayload(['customer_id' => $other->id, 'location' => ['latitude' => 30.1, 'longitude' => 31.2]]))->assertCreated();

    $res->assertJsonPath('success', true)->assertJsonPath('data.customer_id', $u->id)->assertJsonPath('data.location.latitude', 30.1);
    expect(Address::count())->toBe(1);
});

it('validates creation', function (array $payload, string $field) {
    me();

    $this->postJson('/api/v1/address', $payload)->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([
    'no title' => [['address' => addrPayload()['address']], 'title'],
    'no address' => [['title' => 'x'], 'address'],
    'no zip' => [['title' => 'x', 'address' => ['city' => 'a', 'state' => 'a', 'country' => 'a', 'street_address' => 'a']], 'address.zip'],
    'bad latitude' => [addrPayload(['location' => ['latitude' => 'abc']]), 'location.latitude'],
    'long title' => [addrPayload(['title' => str_repeat('a', 256)]), 'title'],
]);

it('validates governorate_id against the real governorates table', function () {
    me();
    $country = Country::create(['name' => ['en' => 'Egypt', 'ar' => 'مصر'], 'status' => true]);
    $governorate = Governorate::create([
        'country_id' => $country->id,
        'name' => ['en' => 'Giza', 'ar' => 'الجيزة'],
    ]);

    $this->postJson('/api/v1/address', addrPayload(['governorate_id' => 999]))->assertUnprocessable()->assertJsonValidationErrors('governorate_id');
    $this->postJson('/api/v1/address', addrPayload(['governorate_id' => $governorate->id]))->assertCreated()->assertJsonPath('data.governorate_id', $governorate->id);
    $this->postJson('/api/v1/address', addrPayload(['governorate_id' => null]))->assertCreated();
});

it('shows own address, 404 for missing or foreign', function () {
    $u = me();
    $other = User::factory()->create();
    $mine = Address::create(addrPayload(['customer_id' => $u->id]));
    $foreign = Address::create(addrPayload(['customer_id' => $other->id]));

    $this->getJson("/api/v1/address/{$mine->id}")->assertOk()->assertJsonPath('data.id', $mine->id);
    $this->getJson("/api/v1/address/{$foreign->id}")->assertNotFound()->assertJsonPath('success', false);
    $this->getJson('/api/v1/address/99999')->assertNotFound();
});

it('updates own address, never customer_id; 404 for foreign; validates', function () {
    $u = me();
    $other = User::factory()->create();
    $mine = Address::create(addrPayload(['customer_id' => $u->id]));
    $foreign = Address::create(addrPayload(['customer_id' => $other->id]));

    $this->putJson("/api/v1/address/{$mine->id}", ['title' => 'Work', 'customer_id' => $other->id])->assertOk()->assertJsonPath('data.title', 'Work');
    expect($mine->fresh()->customer_id)->toBe($u->id);
    $this->patchJson("/api/v1/address/{$foreign->id}", ['title' => 'x'])->assertNotFound();
    $this->putJson("/api/v1/address/{$mine->id}", ['title' => str_repeat('a', 256)])->assertUnprocessable();
});

it('deletes own address, 404 for foreign or missing', function () {
    $u = me();
    $other = User::factory()->create();
    $mine = Address::create(addrPayload(['customer_id' => $u->id]));
    $foreign = Address::create(addrPayload(['customer_id' => $other->id]));

    $this->deleteJson("/api/v1/address/{$mine->id}")->assertOk()->assertJsonPath('success', true);
    expect(Address::find($mine->id))->toBeNull();
    $this->deleteJson("/api/v1/address/{$foreign->id}")->assertNotFound();
    expect(Address::find($foreign->id))->not->toBeNull();
    $this->deleteJson('/api/v1/address/99999')->assertNotFound();
});
