<?php

// S1: shipping prices parity port. Route surface = legacy Rest/Routes.php line 238,
// under /api/v1 in the legacy admin group (auth:sanctum + throttle:admin + lang).
// The ShippingPrice model, resource, BulkStatusRequest and table moved from Geo to
// Shipping on the owner's answer to question 5 (ADR 0040).

use App\Enums\Permission as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\Geo\Models\Country;
use Modules\Geo\Models\Governorate;
use Modules\Shipping\Models\ShippingPrice;
use Modules\Users\Models\User;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function spAdmin(array $permissions = []): User
{
    $user = User::factory()->create(['type' => 'admin']);
    foreach ($permissions as $p) {
        Permission::findOrCreate($p, 'api');
        $user->givePermissionTo($p);
    }
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function spGovernorate(string $en = 'Giza'): Governorate
{
    $country = Country::create([
        'name' => ['en' => 'Egypt', 'ar' => 'مصر'],
        'phone_code' => '20',
        'status' => true,
    ]);

    return Governorate::create([
        'country_id' => $country->id,
        'name' => ['en' => $en, 'ar' => $en],
        'status' => true,
    ]);
}

function spPrice(Governorate $governorate, float $price = 30.0, bool $status = true): ShippingPrice
{
    return ShippingPrice::create([
        'governorate_id' => $governorate->id,
        'price' => $price,
        'estimated_days' => 3,
        'free_shipping_over' => 500,
        'status' => $status,
    ]);
}

it('rejects every shipping-prices route without a token', function () {
    $this->getJson('/api/v1/shipping-prices')->assertUnauthorized();
    $this->postJson('/api/v1/shipping-prices', [])->assertUnauthorized();
    $this->getJson('/api/v1/shipping-prices/1')->assertUnauthorized();
    $this->putJson('/api/v1/shipping-prices/1', [])->assertUnauthorized();
    $this->deleteJson('/api/v1/shipping-prices/1')->assertUnauthorized();
});

it('gates every shipping-prices route on manage-shipping-prices', function () {
    // The legacy apiResource carries the permission middleware on the whole resource,
    // so reads are gated too, even though the controller constructor only lists the
    // write methods.
    spAdmin();
    $governorate = spGovernorate();
    $price = spPrice($governorate);

    $this->getJson('/api/v1/shipping-prices')->assertForbidden();
    $this->getJson('/api/v1/shipping-prices/'.$price->id)->assertForbidden();
    $this->postJson('/api/v1/shipping-prices', [])->assertForbidden();
    $this->putJson('/api/v1/shipping-prices/'.$price->id, [])->assertForbidden();
    $this->deleteJson('/api/v1/shipping-prices/'.$price->id)->assertForbidden();

    spAdmin([P::MANAGE_SHIPPING_PRICES]);
    $this->getJson('/api/v1/shipping-prices')->assertOk();
    $this->getJson('/api/v1/shipping-prices/'.$price->id)->assertOk();
});

it('lists shipping prices newest first as a flat data list with no pagination meta', function () {
    // Pinned legacy quirk: the controller passes the paginated resource collection
    // straight into apiResponse, so the payload is a flat `data` list with no
    // links/meta, and the resource never renders the eager-loaded governorate.
    spAdmin([P::MANAGE_SHIPPING_PRICES]);
    $giza = spGovernorate('Giza');
    $alex = spGovernorate('Alexandria');
    spPrice($giza, 30.0);
    spPrice($alex, 45.0);

    $response = $this->getJson('/api/v1/shipping-prices')->assertOk();
    $rows = $response->json('data');

    expect($rows)->toHaveCount(2)
        ->and((float) $rows[0]['price'])->toBe(45.0)
        ->and($rows[0])->not->toHaveKey('governorate')
        ->and($response->json('meta'))->toBeNull()
        ->and($response->json('links'))->toBeNull();
});

it('filters shipping prices by status and governorate and honours per_page', function () {
    spAdmin([P::MANAGE_SHIPPING_PRICES]);
    $giza = spGovernorate('Giza');
    $alex = spGovernorate('Alexandria');
    spPrice($giza, 30.0, true);
    spPrice($alex, 45.0, false);

    expect($this->getJson('/api/v1/shipping-prices?status=0')->json('data'))->toHaveCount(1)
        ->and($this->getJson('/api/v1/shipping-prices?governorate_id='.$giza->id)->json('data'))->toHaveCount(1)
        ->and($this->getJson('/api/v1/shipping-prices?per_page=1')->json('data'))->toHaveCount(1);
});

it('creates a shipping price and answers 201 like the legacy controller', function () {
    spAdmin([P::MANAGE_SHIPPING_PRICES]);
    $governorate = spGovernorate();

    $response = $this->postJson('/api/v1/shipping-prices', [
        'governorate_id' => $governorate->id,
        'price' => 35.5,
        'estimated_days' => 2,
        'free_shipping_over' => 400,
        'status' => true,
    ])->assertCreated();

    expect((float) $response->json('data.price'))->toBe(35.5)
        ->and(ShippingPrice::count())->toBe(1);
});

it('validates the shipping price store payload', function (array $payload, string $field) {
    spAdmin([P::MANAGE_SHIPPING_PRICES]);
    $governorate = spGovernorate();

    $this->postJson('/api/v1/shipping-prices', array_merge([
        'governorate_id' => $governorate->id,
        'price' => 30,
    ], $payload))->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([
    'missing governorate' => [['governorate_id' => null], 'governorate_id'],
    'unknown governorate' => [['governorate_id' => 999], 'governorate_id'],
    'missing price' => [['price' => null], 'price'],
    'negative price' => [['price' => -1], 'price'],
    'zero estimated days' => [['estimated_days' => 0], 'estimated_days'],
]);

it('rejects a second shipping price for the same governorate', function () {
    spAdmin([P::MANAGE_SHIPPING_PRICES]);
    $governorate = spGovernorate();
    spPrice($governorate);

    $this->postJson('/api/v1/shipping-prices', [
        'governorate_id' => $governorate->id,
        'price' => 40,
    ])->assertUnprocessable()->assertJsonValidationErrors('governorate_id');

    expect(ShippingPrice::count())->toBe(1);
});

it('shows a shipping price and 404s for an unknown id', function () {
    spAdmin([P::MANAGE_SHIPPING_PRICES]);
    $price = spPrice(spGovernorate());

    $this->getJson('/api/v1/shipping-prices/'.$price->id)->assertOk()
        ->assertJsonPath('success', true);

    $this->getJson('/api/v1/shipping-prices/999')->assertNotFound()->assertJsonPath('success', false);
});

it('updates a shipping price and 404s for an unknown id', function () {
    spAdmin([P::MANAGE_SHIPPING_PRICES]);
    $price = spPrice(spGovernorate(), 30.0);

    $this->putJson('/api/v1/shipping-prices/'.$price->id, ['price' => 55.5, 'estimated_days' => 5])
        ->assertOk();

    $price->refresh();
    expect((float) $price->price)->toBe(55.5)
        ->and($price->estimated_days)->toBe(5);

    $this->putJson('/api/v1/shipping-prices/999', ['price' => 10])->assertNotFound();
});

it('deletes a shipping price and 404s for an unknown id', function () {
    spAdmin([P::MANAGE_SHIPPING_PRICES]);
    $price = spPrice(spGovernorate());

    $this->deleteJson('/api/v1/shipping-prices/'.$price->id)->assertOk()->assertJsonPath('success', true);

    expect(ShippingPrice::count())->toBe(0);
    $this->deleteJson('/api/v1/shipping-prices/999')->assertNotFound();
});
