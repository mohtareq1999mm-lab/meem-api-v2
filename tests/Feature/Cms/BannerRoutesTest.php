<?php

// M1: banners parity port. Route surface = legacy Rest/Routes.php lines 219-221
// (change-status + reorder + apiResource) under /api/v1 in the legacy admin group
// (auth:sanctum + throttle:admin + lang).

use App\Enums\ItemType;
use App\Enums\Permission as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;
use Modules\Cms\Models\Banner;
use Modules\Product\Models\Product;
use Modules\Users\Models\User;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function bannerAdmin(array $permissions = []): User
{
    $user = User::factory()->create(['type' => 'admin']);
    foreach ($permissions as $p) {
        Permission::findOrCreate($p, 'api');
        $user->givePermissionTo($p);
    }
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function bannerMake(array $overrides = []): Banner
{
    static $i = 0;
    $i++;

    return Banner::create(array_merge([
        'title' => ['en' => "Banner {$i}", 'ar' => "لافتة {$i}"],
        'description' => ['en' => 'Desktop banner', 'ar' => 'لافتة'],
        'status' => true,
    ], $overrides));
}

function bannerProduct(): Product
{
    static $n = 0;
    $n++;

    return Product::create([
        'name' => ['en' => "Banner product {$n}", 'ar' => "منتج {$n}"],
        'slug' => "banner-product-{$n}",
        'description' => ['en' => 'd', 'ar' => 'و'],
        'price' => 10,
        'quantity' => 1,
        'status' => true,
        'product_type' => 'simple',
        'item_type' => ItemType::PHYSICAL,
    ]);
}

function bannerPayload(array $overrides = []): array
{
    return array_merge([
        'title' => ['en' => 'Summer sale', 'ar' => 'تخفيضات الصيف'],
        'description' => ['en' => 'Seasonal banner', 'ar' => 'لافتة موسمية'],
        'image_desktop' => UploadedFile::fake()->image('desktop.png'),
        'image_mobile' => UploadedFile::fake()->image('mobile.png'),
    ], $overrides);
}

// ---- auth + permission matrix ----

it('rejects every admin banners route without a token', function () {
    $this->getJson('/api/v1/banners')->assertUnauthorized();
    $this->postJson('/api/v1/banners', [])->assertUnauthorized();
    $this->getJson('/api/v1/banners/1')->assertUnauthorized();
    $this->putJson('/api/v1/banners/1', [])->assertUnauthorized();
    $this->deleteJson('/api/v1/banners/1')->assertUnauthorized();
    $this->putJson('/api/v1/banner/change-status', [])->assertUnauthorized();
    $this->postJson('/api/v1/banner/reorder', [])->assertUnauthorized();
});

it('gates each banners route on its own legacy permission', function (string $method, string $uri, string $permission) {
    bannerAdmin();
    expect($this->json($method, $uri)->status())->toBe(403);

    bannerAdmin([$permission]);
    expect($this->json($method, $uri, [])->status())->not->toBe(403);
})->with([
    ['GET', '/api/v1/banners', P::VIEW_BANNERS],
    ['POST', '/api/v1/banners', P::CREATE_BANNERS],
    ['GET', '/api/v1/banners/1', P::VIEW_BANNERS],
    ['PUT', '/api/v1/banners/1', P::UPDATE_BANNERS],
    ['DELETE', '/api/v1/banners/1', P::DELETE_BANNERS],
    ['PUT', '/api/v1/banner/change-status', P::UPDATE_BANNERS],
    ['POST', '/api/v1/banner/reorder', P::UPDATE_BANNERS],
]);

// ---- index ----

it('lists banners ordered by the order column with the hand-built 13-key envelope', function () {
    bannerAdmin([P::VIEW_BANNERS]);
    $first = bannerMake();
    $second = bannerMake();

    $response = $this->getJson('/api/v1/banners')->assertOk();

    expect($response->json('success'))->toBeTrue()
        ->and($response->json('data.data'))->toHaveCount(2)
        ->and($response->json('data.data.0.id'))->toBe($first->id)
        ->and($response->json('data.data.1.id'))->toBe($second->id)
        ->and($response->json('data'))->toHaveKeys(['data', 'page', 'current_page', 'from', 'to', 'last_page', 'path', 'per_page', 'total', 'next_page_url', 'prev_page_url', 'last_page_url', 'first_page_url']);
});

it('filters the admin index by the active flag and honors the limit param', function () {
    bannerAdmin([P::VIEW_BANNERS]);
    bannerMake(['status' => true]);
    bannerMake(['status' => false]);

    $this->getJson('/api/v1/banners?active=1')
        ->assertOk()
        ->assertJsonCount(1, 'data.data');

    bannerMake();
    bannerMake();
    $this->getJson('/api/v1/banners?limit=2')
        ->assertOk()
        ->assertJsonCount(2, 'data.data');
});

// ---- store ----

it('creates a banner with images and products, slugged from the english title', function () {
    bannerAdmin([P::CREATE_BANNERS]);
    $product = bannerProduct();

    $response = $this->postJson('/api/v1/banners', bannerPayload(['products' => [$product->id]]))
        ->assertCreated();

    $banner = Banner::query()->sole();
    expect($banner->slug)->toBe('summer-sale')
        ->and($banner->getFirstMediaUrl('banners-desktop'))->not->toBe('')
        ->and($banner->getFirstMediaUrl('banners-mobile'))->not->toBe('')
        ->and($banner->products->pluck('id')->all())->toBe([$product->id])
        ->and($response->json('data.products.0.id'))->toBe($product->id);
});

it('rejects invalid create payloads with the legacy 422 matrix', function (array $payload, string $missing) {
    bannerAdmin([P::CREATE_BANNERS]);
    $this->postJson('/api/v1/banners', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($missing);
})->with([
    'title missing' => [['description' => ['en' => 'xxxxx'], 'image_desktop' => 'x', 'image_mobile' => 'x'], 'title'],
    'english title too short' => [['title' => ['en' => 'ab', 'ar' => 'ابج'], 'description' => ['en' => 'xxxxx'], 'image_desktop' => 'x', 'image_mobile' => 'x'], 'title.en'],
    'images missing' => [['title' => ['en' => 'Solo', 'ar' => 'سولو'], 'description' => ['en' => 'xxxxx']], 'image_desktop'],
    'unknown product' => [['products' => [999]], 'products.0'],
]);

it('rejects a duplicate translated title on create', function () {
    bannerAdmin([P::CREATE_BANNERS]);
    $this->postJson('/api/v1/banners', bannerPayload())->assertCreated();

    $this->postJson('/api/v1/banners', bannerPayload())
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['title.en']);
});

// ---- show / update / destroy ----

it('shows a banner with the full translation map on the show route', function () {
    bannerAdmin([P::VIEW_BANNERS]);
    $banner = bannerMake();

    $response = $this->getJson("/api/v1/banners/{$banner->id}")->assertOk();

    expect($response->json('data.title'))->toBe(['ar' => 'لافتة 1', 'en' => 'Banner 1']);

    $this->getJson('/api/v1/banners/999')->assertNotFound();
});

it('updates a banner, keeping its own translated title unique-ignore-self', function () {
    bannerAdmin([P::UPDATE_BANNERS]);
    $banner = bannerMake();

    $this->putJson("/api/v1/banners/{$banner->id}", [
        'title' => ['en' => 'Banner 1', 'ar' => 'لافتة 1'],
        'description' => ['en' => 'Long enough description', 'ar' => 'وصف طويل بما يكفي'],
    ])->assertOk();

    expect($banner->fresh()->getTranslation('description', 'en'))->toBe('Long enough description');

    $this->putJson('/api/v1/banners/999', [])->assertNotFound();
});

it('pins the create-min-5 update-min-10 description quirk', function () {
    bannerAdmin([P::UPDATE_BANNERS]);
    $banner = bannerMake();

    $this->putJson("/api/v1/banners/{$banner->id}", [
        'description' => ['en' => 'short', 'ar' => 'قصير'],
    ])->assertUnprocessable();
});

it('soft-deletes a banner and then cannot show it', function () {
    bannerAdmin([P::DELETE_BANNERS, P::VIEW_BANNERS]);
    $banner = bannerMake();

    $this->deleteJson("/api/v1/banners/{$banner->id}")->assertOk();
    expect(Banner::withTrashed()->find($banner->id)->trashed())->toBeTrue();

    $this->getJson("/api/v1/banners/{$banner->id}")->assertNotFound();
    $this->deleteJson('/api/v1/banners/999')->assertNotFound();
});

// ---- change-status + reorder ----

it('toggles the banner status through change-status', function () {
    bannerAdmin([P::UPDATE_BANNERS]);
    $banner = bannerMake(['status' => true]);

    $response = $this->putJson('/api/v1/banner/change-status', ['id' => $banner->id])->assertOk();

    expect($response->json('data.status'))->toBeFalse()
        ->and($banner->fresh()->status)->toBeFalse();

    $this->putJson('/api/v1/banner/change-status', ['id' => 999])->assertUnprocessable();
});

it('reorders banners through the sortable order column', function () {
    bannerAdmin([P::UPDATE_BANNERS]);
    $one = bannerMake();
    $two = bannerMake();
    $three = bannerMake();

    $this->postJson('/api/v1/banner/reorder', ['banners' => [$three->id, $one->id, $two->id]])->assertOk();

    expect(Banner::ordered()->pluck('id')->all())->toBe([$three->id, $one->id, $two->id]);

    $this->postJson('/api/v1/banner/reorder', [])->assertUnprocessable();
    $this->postJson('/api/v1/banner/reorder', ['banners' => [999]])->assertUnprocessable();
});
