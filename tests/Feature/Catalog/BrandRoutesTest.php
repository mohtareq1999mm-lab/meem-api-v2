<?php

// K1: brands parity port. Route surface = legacy Rest/Routes.php lines 170-171
// (reorder + apiResource) under /api/v1 in the legacy admin group
// (auth:sanctum + throttle:admin + lang), plus the storefront reads from
// legacy routes/api.php lines 72-73 under /api/v1/general.

use App\Enums\Permission as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\Catalog\Models\Brand;
use Modules\Users\Models\User;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function brandAdmin(array $permissions = []): User
{
    $user = User::factory()->create(['type' => 'admin']);
    foreach ($permissions as $p) {
        Permission::findOrCreate($p, 'api');
        $user->givePermissionTo($p);
    }
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function brandMake(array $overrides = []): Brand
{
    static $i = 0;
    $i++;

    return Brand::create(array_merge([
        'name' => ['en' => "Brand {$i}", 'ar' => "علامة {$i}"],
        'slug' => "brand-{$i}",
        'status' => true,
    ], $overrides));
}

// ---- auth + permission matrix ----

it('rejects every admin brands route without a token', function () {
    $this->getJson('/api/v1/brands')->assertUnauthorized();
    $this->postJson('/api/v1/brands', [])->assertUnauthorized();
    $this->getJson('/api/v1/brands/1')->assertUnauthorized();
    $this->putJson('/api/v1/brands/1', [])->assertUnauthorized();
    $this->deleteJson('/api/v1/brands/1')->assertUnauthorized();
    $this->putJson('/api/v1/brands/reorder', [])->assertUnauthorized();
});

it('gates each brands route on its own legacy permission', function (string $method, string $uri, string $permission) {
    brandAdmin();
    expect($this->json($method, $uri)->status())->toBe(403);

    brandAdmin([$permission]);
    expect($this->json($method, $uri, [])->status())->not->toBe(403);
})->with([
    ['GET', '/api/v1/brands', P::VIEW_BRANDS],
    ['POST', '/api/v1/brands', P::CREATE_BRAND],
    // Legacy quirk: the controller gates show on view-brands (not view-brand),
    // while the route's OR-list also accepts view-brand.
    ['GET', '/api/v1/brands/1', P::VIEW_BRANDS],
    ['PUT', '/api/v1/brands/1', P::UPDATE_BRAND],
    ['DELETE', '/api/v1/brands/1', P::DELETE_BRAND],
    ['PUT', '/api/v1/brands/reorder', P::UPDATE_BRAND],
]);

// ---- index ----

it('returns the legacy hand-built pagination envelope on index', function () {
    brandAdmin([P::VIEW_BRANDS]);
    $first = brandMake();
    $second = brandMake();
    // The legacy `order` column drives the sort: put the second brand first.
    Brand::setNewOrder([$second->id, $first->id]);

    $json = $this->getJson('/api/v1/brands')->assertOk()->json();

    expect(array_keys($json['data']))->toBe([
        'data', 'page', 'current_page', 'from', 'to', 'last_page', 'path', 'per_page', 'total',
        'next_page_url', 'prev_page_url', 'last_page_url', 'first_page_url',
    ]);
    expect($json['data']['total'])->toBe(2);
    expect($json['data']['per_page'])->toBe(15);
    expect($json['data']['current_page'])->toBe(1);
    // ordered() sorts on the legacy `order` column, not on id.
    expect($json['data']['data'][0]['slug'])->toBe('brand-2');
    expect($json['data']['data'][1]['slug'])->toBe('brand-1');
    expect(array_keys($json['data']['data'][0]))->toBe(['id', 'name', 'slug', 'image', 'details', 'status']);
});

it('filters index by active, inactive and search', function () {
    brandAdmin([P::VIEW_BRANDS]);
    brandMake(['name' => ['en' => 'Nike', 'ar' => 'نايك'], 'slug' => 'nike', 'status' => true]);
    brandMake(['name' => ['en' => 'Adidas', 'ar' => 'أديداس'], 'slug' => 'adidas', 'status' => false]);

    $active = $this->getJson('/api/v1/brands?active=1')->assertOk()->json();
    expect($active['data']['total'])->toBe(1);
    expect($active['data']['data'][0]['slug'])->toBe('nike');

    $inactive = $this->getJson('/api/v1/brands?inactive=1')->assertOk()->json();
    expect($inactive['data']['total'])->toBe(1);
    expect($inactive['data']['data'][0]['slug'])->toBe('adidas');

    $searched = $this->getJson('/api/v1/brands?search=Nik')->assertOk()->json();
    expect($searched['data']['total'])->toBe(1);
    expect($searched['data']['data'][0]['slug'])->toBe('nike');
});

it('honours per_page and the whitelisted order parameter', function () {
    brandAdmin([P::VIEW_BRANDS]);
    brandMake(['slug' => 'one']);
    brandMake(['slug' => 'two']);

    $json = $this->getJson('/api/v1/brands?per_page=1&order=slug&sortedBy=desc')->assertOk()->json();

    expect($json['data']['per_page'])->toBe(1);
    expect($json['data']['total'])->toBe(2);
    expect($json['data']['data'][0]['slug'])->toBe('two');
});

// ---- store ----

it('creates a brand with both images and answers 201', function () {
    Storage::fake('brands');
    brandAdmin([P::CREATE_BRAND]);

    $this->post('/api/v1/brands', [
        'name' => ['en' => 'Nike', 'ar' => 'نايك'],
        'details' => ['en' => 'Sportswear', 'ar' => 'ملابس رياضية'],
        'image-desktop' => UploadedFile::fake()->image('desktop.png'),
        'image-mobile' => UploadedFile::fake()->image('mobile.png'),
    ], ['Accept' => 'application/json'])->assertStatus(201);

    $brand = Brand::query()->firstOrFail();
    expect($brand->getTranslation('name', 'en'))->toBe('Nike');
    expect($brand->getTranslation('details', 'ar'))->toBe('ملابس رياضية');
    expect($brand->slug)->toBe('nike');
    // The legacy model has no `status` cast, so it stays the raw int.
    expect((bool) $brand->status)->toBeTrue();
    // SortableTrait sets the order on create.
    expect($brand->order)->toBe(1);
    expect($brand->hasMedia('brands-desktop'))->toBeTrue();
    expect($brand->hasMedia('brands-mobile'))->toBeTrue();
});

it('validates the create payload', function (array $payload, string $field) {
    Storage::fake('brands');
    brandAdmin([P::CREATE_BRAND]);

    $this->post('/api/v1/brands', $payload, ['Accept' => 'application/json'])
        ->assertStatus(422)
        ->assertJsonValidationErrors($field);
})->with([
    'name missing' => [['image-desktop' => 'x', 'image-mobile' => 'x'], 'name'],
    'images missing' => [['name' => ['en' => 'Solo']], 'image-desktop'],
    'bad status' => [[
        'name' => ['en' => 'Solo'],
        'status' => 5,
        'image-desktop' => 'x',
        'image-mobile' => 'x',
    ], 'status'],
]);

it('rejects a duplicate translated name on create', function () {
    Storage::fake('brands');
    brandAdmin([P::CREATE_BRAND]);
    brandMake(['name' => ['en' => 'Nike', 'ar' => 'نايك'], 'slug' => 'nike']);

    $this->post('/api/v1/brands', [
        'name' => ['en' => 'Nike', 'ar' => 'نايك٢'],
        'image-desktop' => UploadedFile::fake()->image('desktop.png'),
        'image-mobile' => UploadedFile::fake()->image('mobile.png'),
    ], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonValidationErrors('name.en');
});

// ---- show ----

it('shows a brand by id and by slug with the ar/en name map', function () {
    brandAdmin([P::VIEW_BRANDS]);
    $brand = brandMake(['name' => ['en' => 'Adidas', 'ar' => 'أديداس'], 'slug' => 'adidas']);

    $this->getJson("/api/v1/brands/{$brand->id}")
        ->assertOk()
        ->assertJsonPath('data.name', ['ar' => 'أديداس', 'en' => 'Adidas'])
        ->assertJsonPath('data.slug', 'adidas');

    $this->getJson("/api/v1/brands/{$brand->slug}")
        ->assertOk()
        ->assertJsonPath('data.id', $brand->id);
});

it('answers 404 for an unknown brand', function () {
    brandAdmin([P::VIEW_BRANDS]);

    $this->getJson('/api/v1/brands/999')->assertNotFound();
    $this->getJson('/api/v1/brands/no-such-brand')->assertNotFound();
});

// ---- update ----

it('updates a brand and regenerates the slug from the english name', function () {
    brandAdmin([P::UPDATE_BRAND]);
    $brand = brandMake(['name' => ['en' => 'Old Name', 'ar' => 'قديم'], 'slug' => 'old-name']);

    $this->putJson("/api/v1/brands/{$brand->id}", ['name' => ['en' => 'New Name', 'ar' => 'جديد']])
        ->assertOk();

    $brand->refresh();
    expect($brand->getTranslation('name', 'en'))->toBe('New Name');
    expect($brand->slug)->toBe('new-name');
});

it('keeps the slug when the update does not touch the name', function () {
    brandAdmin([P::UPDATE_BRAND]);
    $brand = brandMake(['name' => ['en' => 'Stable', 'ar' => 'ثابت'], 'slug' => 'stable']);

    $this->putJson("/api/v1/brands/{$brand->id}", ['status' => 0])->assertOk();

    $brand->refresh();
    expect($brand->slug)->toBe('stable');
    expect((bool) $brand->status)->toBeFalse();
});

it('answers 404 when updating an unknown brand', function () {
    brandAdmin([P::UPDATE_BRAND]);

    $this->putJson('/api/v1/brands/999', ['status' => 0])->assertNotFound();
});

// ---- destroy ----

it('soft deletes a brand', function () {
    brandAdmin([P::DELETE_BRAND]);
    $brand = brandMake();

    $this->deleteJson("/api/v1/brands/{$brand->id}")->assertOk();

    expect(Brand::query()->find($brand->id))->toBeNull();
    expect(Brand::withTrashed()->find($brand->id))->not->toBeNull();
});

it('answers 404 when deleting an unknown brand', function () {
    brandAdmin([P::DELETE_BRAND]);

    $this->deleteJson('/api/v1/brands/999')->assertNotFound();
});

// ---- reorder ----

it('reorders brands with the legacy setNewOrder', function () {
    brandAdmin([P::UPDATE_BRAND]);
    $first = brandMake();
    $second = brandMake();
    $third = brandMake();

    $this->putJson('/api/v1/brands/reorder', [
        'brands' => [$third->id, $first->id, $second->id],
    ])->assertOk();

    expect($third->fresh()->order)->toBe(1);
    expect($first->fresh()->order)->toBe(2);
    expect($second->fresh()->order)->toBe(3);
});

it('validates the reorder payload', function () {
    brandAdmin([P::UPDATE_BRAND]);

    $this->putJson('/api/v1/brands/reorder', ['brands' => [999]])->assertStatus(422);
    $this->putJson('/api/v1/brands/reorder', [])->assertStatus(422);
});

// ---- storefront reads ----

it('serves the storefront brand list without a token and hides inactive brands', function () {
    brandMake(['slug' => 'visible', 'status' => true]);
    brandMake(['slug' => 'hidden', 'status' => false]);

    $json = $this->getJson('/api/v1/general/brands')->assertOk()->json();

    // Legacy quirk: a resource collection passed into apiResponse serializes as a
    // flat `data` list (no wrapper, no links/meta), exactly as legacy answers it.
    expect($json['data'])->toHaveCount(1);
    expect($json['data'][0]['slug'])->toBe('visible');
    expect(array_keys($json['data'][0]))->toBe(['id', 'name', 'slug', 'image', 'status']);
});

it('serves a single storefront brand by slug', function () {
    brandMake(['name' => ['en' => 'Puma', 'ar' => 'بوما'], 'slug' => 'puma']);

    $this->getJson('/api/v1/general/brands/puma')
        ->assertOk()
        ->assertJsonPath('data.slug', 'puma')
        // The app default locale is ar, so the storefront name is the ar translation.
        ->assertJsonPath('data.name', 'بوما');
});

it('answers 404 for an unknown storefront brand', function () {
    $this->getJson('/api/v1/general/brands/nope')->assertNotFound();
});

it('serves the products-only storefront route again (K6b lifted deviation S3)', function () {
    // Deviation S3 was lifted by K6b: /api/v1/general/brands-products
    // (legacy routes/api.php line 74) is registered again.
    brandMake(['slug' => 'bs', 'status' => true]);

    $this->getJson('/api/v1/general/brands-products')->assertOk()->assertJsonStructure(['data']);
});
