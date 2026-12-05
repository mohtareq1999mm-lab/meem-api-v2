<?php

// S3: pickup locations parity port. Admin = legacy Rest/Routes.php line 200;
// storefront = routes/api.php lines 124-125.

use App\Enums\Permission as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\Shipping\Models\PickupLocation;
use Modules\Users\Models\User;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function plAdmin(array $permissions = []): User
{
    $user = User::factory()->create(['type' => 'admin']);
    foreach ($permissions as $p) {
        Permission::findOrCreate($p, 'api');
        $user->givePermissionTo($p);
    }
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function plMake(array $overrides = []): PickupLocation
{
    static $i = 0;
    $i++;

    return PickupLocation::create(array_merge([
        'store_name' => "Store {$i}",
        'address' => "Street {$i}",
        'phone' => '0100000000'.$i,
        'status' => true,
        'display_order' => $i,
    ], $overrides));
}

function plPayload(array $overrides = []): array
{
    return array_merge([
        'store_name' => 'Downtown',
        'address' => '1 Main St',
        'phone' => '01012345678',
        'working_hours' => [
            ['day' => ['ar' => 'السبت', 'en' => 'Saturday'], 'open' => '09:00', 'close' => '17:00'],
        ],
    ], $overrides);
}

it('rejects every admin pickup-locations route without a token', function () {
    $this->getJson('/api/v1/pickup-locations')->assertUnauthorized();
    $this->postJson('/api/v1/pickup-locations', [])->assertUnauthorized();
    $this->getJson('/api/v1/pickup-locations/1')->assertUnauthorized();
    $this->putJson('/api/v1/pickup-locations/1', [])->assertUnauthorized();
    $this->deleteJson('/api/v1/pickup-locations/1')->assertUnauthorized();
});

it('gates each pickup-locations route on its own legacy permission', function (string $method, string $uri, string $permission) {
    plAdmin();
    expect($this->json($method, $uri)->status())->toBe(403);

    plAdmin([$permission]);
    expect($this->json($method, $uri, [])->status())->not->toBe(403);
})->with([
    ['GET', '/api/v1/pickup-locations', P::VIEW_PICKUP_LOCATIONS],
    ['POST', '/api/v1/pickup-locations', P::CREATE_PICKUP_LOCATION],
    ['GET', '/api/v1/pickup-locations/1', P::VIEW_PICKUP_LOCATIONS],
    ['PUT', '/api/v1/pickup-locations/1', P::UPDATE_PICKUP_LOCATION],
    ['DELETE', '/api/v1/pickup-locations/1', P::DELETE_PICKUP_LOCATION],
]);

it('lists with the 13-key envelope, default limit 15, per_page wins over limit', function () {
    plAdmin([P::VIEW_PICKUP_LOCATIONS]);
    foreach (range(1, 17) as $_) {
        plMake();
    }

    $response = $this->getJson('/api/v1/pickup-locations')->assertOk();
    expect($response->json('data.data'))->toHaveCount(15)
        ->and($response->json('data.total'))->toBe(17)
        ->and($response->json('data'))->toHaveKeys(['data', 'page', 'current_page', 'from', 'to', 'last_page', 'path', 'per_page', 'total', 'next_page_url', 'prev_page_url', 'last_page_url', 'first_page_url']);

    $this->getJson('/api/v1/pickup-locations?per_page=2&limit=5')->assertOk()->assertJsonCount(2, 'data.data');
});

it('filters by search, active and inactive, ordered by display_order', function () {
    plAdmin([P::VIEW_PICKUP_LOCATIONS]);
    $b = plMake(['store_name' => 'Beta', 'display_order' => 2]);
    $a = plMake(['store_name' => 'Alpha', 'display_order' => 1, 'status' => false]);

    expect($this->getJson('/api/v1/pickup-locations')->json('data.data.*.id'))->toBe([$a->id, $b->id])
        ->and($this->getJson('/api/v1/pickup-locations?search=Beta')->json('data.total'))->toBe(1)
        ->and($this->getJson('/api/v1/pickup-locations?active=true')->json('data.data.*.id'))->toBe([$b->id])
        ->and($this->getJson('/api/v1/pickup-locations?inactive=1')->json('data.data.*.id'))->toBe([$a->id]);
});

it('stores with 200, validates, and keeps a single default', function () {
    plAdmin([P::CREATE_PICKUP_LOCATION]);

    $this->postJson('/api/v1/pickup-locations', [])->assertUnprocessable()
        ->assertJsonValidationErrors(['store_name', 'address', 'phone']);

    $first = $this->postJson('/api/v1/pickup-locations', plPayload(['is_default' => true]))->assertOk();
    $second = $this->postJson('/api/v1/pickup-locations', plPayload(['store_name' => 'Uptown', 'is_default' => true]))->assertOk();

    expect($first->json('data.store_name'))->toBe('Downtown')
        ->and($first->json('data.working_hours.0.open'))->toBe('09:00')
        ->and(PickupLocation::where('is_default', true)->pluck('id')->all())->toBe([$second->json('data.id')]);
});

it('shows, updates and deletes, answering 404 for an unknown id', function () {
    plAdmin([P::VIEW_PICKUP_LOCATIONS, P::UPDATE_PICKUP_LOCATION, P::DELETE_PICKUP_LOCATION]);
    $location = plMake();

    $this->getJson("/api/v1/pickup-locations/{$location->id}")->assertOk()->assertJsonPath('data.id', $location->id);
    $this->putJson("/api/v1/pickup-locations/{$location->id}", ['store_name' => 'Renamed'])->assertOk();
    expect($location->fresh()->store_name)->toBe('Renamed');

    $this->getJson('/api/v1/pickup-locations/999999')->assertNotFound();
    $this->putJson('/api/v1/pickup-locations/999999', ['store_name' => 'x'])->assertNotFound();
    $this->deleteJson('/api/v1/pickup-locations/999999')->assertNotFound();

    $this->deleteJson("/api/v1/pickup-locations/{$location->id}")->assertOk();
    expect(PickupLocation::count())->toBe(0)
        ->and(PickupLocation::withTrashed()->count())->toBe(1);
});

it('promotes the oldest remaining location when the default is deleted', function () {
    plAdmin([P::DELETE_PICKUP_LOCATION]);
    $keep = plMake();
    $default = plMake(['is_default' => true]);

    $this->deleteJson("/api/v1/pickup-locations/{$default->id}")->assertOk();

    expect($keep->fresh()->is_default)->toBeTrue();
});

it('records activity-log entries for created and status changes', function () {
    $location = plMake();
    $location->update(['status' => false]);

    expect(Activity::where('log_name', 'pickup_locations')->count())->toBeGreaterThanOrEqual(2);
});

it('serves only active locations on the storefront, without auth', function () {
    plMake(['status' => true]);
    plMake(['status' => false]);

    $response = $this->getJson('/api/v1/general/pickup-locations')->assertOk();

    expect($response->json('data'))->toHaveCount(1)
        ->and($response->json('data.0'))->toHaveKeys(['id', 'store_name', 'address', 'phone', 'working_hours', 'is_default'])
        ->and($response->json('data.0'))->not->toHaveKey('created_at');
});

it('filters the storefront list by default and search, and clamps the limit', function () {
    plMake(['store_name' => 'Alpha']);
    $default = plMake(['store_name' => 'Beta', 'is_default' => true]);

    expect($this->getJson('/api/v1/general/pickup-locations?default=1')->json('data.*.id'))->toBe([$default->id])
        ->and($this->getJson('/api/v1/general/pickup-locations?search=Alpha')->json('data'))->toHaveCount(1);

    $this->getJson('/api/v1/general/pickup-locations?limit=1')->assertOk()->assertJsonCount(1, 'data');
});

it('shows an active location by id and 404s for inactive, unknown or non-numeric', function () {
    $active = plMake();
    $inactive = plMake(['status' => false]);

    $this->getJson("/api/v1/general/pickup-locations/{$active->id}")->assertOk()->assertJsonPath('data.id', $active->id);
    $this->getJson("/api/v1/general/pickup-locations/{$inactive->id}")->assertNotFound();
    $this->getJson('/api/v1/general/pickup-locations/999999')->assertNotFound();
    $this->getJson('/api/v1/general/pickup-locations/abc')->assertNotFound();
});
