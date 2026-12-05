<?php

// M2: sliders parity port. Route surface = legacy Rest/Routes.php lines 173-176
// (PATCH change-status, PUT reorder, apiResource) in the legacy admin group,
// plus the storefront reads of routes/api.php lines 79-80.

use App\Enums\ItemType;
use App\Enums\Permission as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;
use Modules\Cms\Models\Slider;
use Modules\Product\Models\Product;
use Modules\Users\Models\User;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function sliderAdmin(array $permissions = []): User
{
    $user = User::factory()->create(['type' => 'admin']);
    foreach ($permissions as $p) {
        Permission::findOrCreate($p, 'api');
        $user->givePermissionTo($p);
    }
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function sliderMake(array $overrides = []): Slider
{
    static $i = 0;
    $i++;

    return Slider::create(array_merge([
        'title' => ['en' => "Slider {$i}", 'ar' => "سلايدر {$i}"],
        'status' => true,
    ], $overrides));
}

function sliderProduct(bool $status = true): Product
{
    static $n = 0;
    $n++;

    return Product::create([
        'name' => ['en' => "Slider product {$n}", 'ar' => "منتج {$n}"],
        'slug' => "slider-product-{$n}",
        'description' => ['en' => 'd', 'ar' => 'و'],
        'price' => 10,
        'quantity' => 1,
        'status' => $status,
        'product_type' => 'simple',
        'item_type' => ItemType::PHYSICAL,
    ]);
}

function sliderPayload(array $overrides = []): array
{
    return array_merge([
        'title' => ['en' => 'Big sale', 'ar' => 'تخفيضات كبيرة'],
        'image_desktop' => UploadedFile::fake()->image('desktop.png'),
        'image_mobile' => UploadedFile::fake()->image('mobile.png'),
    ], $overrides);
}

// ---- auth + permission matrix ----

it('rejects every admin sliders route without a token', function () {
    $this->getJson('/api/v1/sliders')->assertUnauthorized();
    $this->postJson('/api/v1/sliders', [])->assertUnauthorized();
    $this->getJson('/api/v1/sliders/1')->assertUnauthorized();
    $this->putJson('/api/v1/sliders/1', [])->assertUnauthorized();
    $this->deleteJson('/api/v1/sliders/1')->assertUnauthorized();
    $this->patchJson('/api/v1/sliders/change-status', [])->assertUnauthorized();
    $this->putJson('/api/v1/sliders/reorder', [])->assertUnauthorized();
});

it('gates each sliders route on its own legacy permission', function (string $method, string $uri, string $permission) {
    sliderAdmin();
    expect($this->json($method, $uri)->status())->toBe(403);

    sliderAdmin([$permission]);
    expect($this->json($method, $uri, [])->status())->not->toBe(403);
})->with([
    ['GET', '/api/v1/sliders', P::VIEW_SLIDER],
    ['POST', '/api/v1/sliders', P::CREATE_SLIDER],
    ['GET', '/api/v1/sliders/1', P::VIEW_SLIDER],
    ['PUT', '/api/v1/sliders/1', P::UPDATE_SLIDER],
    ['DELETE', '/api/v1/sliders/1', P::DELETE_SLIDER],
    ['PATCH', '/api/v1/sliders/change-status', P::UPDATE_SLIDER],
    ['PUT', '/api/v1/sliders/reorder', P::UPDATE_SLIDER],
]);

// ---- index ----

it('lists sliders in sortable order with the 13-key envelope and a localized title', function () {
    sliderAdmin([P::VIEW_SLIDER]);
    $first = sliderMake();
    $second = sliderMake();

    $response = $this->getJson('/api/v1/sliders')->assertOk();

    expect($response->json('data.data.0.id'))->toBe($first->id)
        ->and($response->json('data.data.1.id'))->toBe($second->id)
        ->and($response->json('data.data.0.title'))->toBeString()
        ->and($response->json('data'))->toHaveKeys(['data', 'page', 'current_page', 'from', 'to', 'last_page', 'path', 'per_page', 'total', 'next_page_url', 'prev_page_url', 'last_page_url', 'first_page_url']);
});

it('filters by active, honors per_page over limit and whitelists the order column', function () {
    sliderAdmin([P::VIEW_SLIDER]);
    $a = sliderMake(['status' => true]);
    $b = sliderMake(['status' => false]);
    $c = sliderMake(['status' => true]);

    $this->getJson('/api/v1/sliders?active=true')->assertOk()->assertJsonCount(2, 'data.data');
    $this->getJson('/api/v1/sliders?per_page=1&limit=3')->assertOk()->assertJsonCount(1, 'data.data');

    $desc = $this->getJson('/api/v1/sliders?order=id&sortedBy=desc')->assertOk();
    expect($desc->json('data.data.*.id'))->toBe([$c->id, $b->id, $a->id]);

    // A column outside the whitelist falls back to the sortable order.
    $fallback = $this->getJson('/api/v1/sliders?order=password&sortedBy=desc')->assertOk();
    expect($fallback->json('data.data.*.id'))->toBe([$a->id, $b->id, $c->id]);
});

// ---- store ----

it('creates a slider with images and products, slugged from the english title', function () {
    sliderAdmin([P::CREATE_SLIDER]);
    $product = sliderProduct();

    $response = $this->postJson('/api/v1/sliders', sliderPayload(['products' => [$product->id]]))->assertOk();

    $slider = Slider::query()->sole();
    expect($slider->slug)->toBe('big-sale')
        ->and($slider->getFirstMediaUrl('sliders-desktop'))->not->toBe('')
        ->and($slider->getFirstMediaUrl('sliders-mobile'))->not->toBe('')
        ->and($slider->products->pluck('id')->all())->toBe([$product->id])
        ->and($response->json('data.products.0.id'))->toBe($product->id)
        ->and($response->json('data.title'))->toEqual(['en' => 'Big sale', 'ar' => 'تخفيضات كبيرة']);
});

it('rejects invalid create payloads', function (array $payload, string $missing) {
    sliderAdmin([P::CREATE_SLIDER]);
    $this->postJson('/api/v1/sliders', $payload)->assertUnprocessable()->assertJsonValidationErrors($missing);
})->with([
    'title missing' => [['image_desktop' => 'x', 'image_mobile' => 'x'], 'title.en'],
    'desktop image missing' => [['title' => ['en' => 'Solo', 'ar' => 'سولو']], 'image_desktop'],
    'bad status' => [['title' => ['en' => 'Solo', 'ar' => 'سولو'], 'status' => 5], 'status'],
    'unknown product' => [['products' => [999]], 'products.0'],
]);

it('rejects a duplicate translated title on create', function () {
    sliderAdmin([P::CREATE_SLIDER]);
    $this->postJson('/api/v1/sliders', sliderPayload())->assertOk();

    $this->postJson('/api/v1/sliders', sliderPayload())
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['title.en']);
});

// ---- show / update / destroy ----

it('shows a slider with the translation map, 404 when missing', function () {
    sliderAdmin([P::VIEW_SLIDER]);
    $slider = sliderMake();

    $response = $this->getJson("/api/v1/sliders/{$slider->id}")->assertOk();
    expect($response->json('data.title'))->toEqual($slider->getTranslations('title'));

    $this->getJson('/api/v1/sliders/999')->assertNotFound();
});

it('updates a slider, ignoring its own title for uniqueness and re-slugging', function () {
    sliderAdmin([P::UPDATE_SLIDER]);
    $slider = sliderMake(['title' => ['en' => 'Old name', 'ar' => 'اسم قديم']]);
    $product = sliderProduct();

    $this->putJson("/api/v1/sliders/{$slider->id}", [
        'title' => ['en' => 'Old name', 'ar' => 'اسم جديد'],
        'products' => [$product->id],
    ])->assertOk();

    $slider->refresh();
    expect($slider->getTranslation('title', 'ar'))->toBe('اسم جديد')
        ->and($slider->slug)->toBe('old-name')
        ->and($slider->products->pluck('id')->all())->toBe([$product->id]);

    $this->putJson('/api/v1/sliders/999', ['status' => 1])->assertNotFound();
});

it('soft-deletes a slider and then cannot show it', function () {
    sliderAdmin([P::DELETE_SLIDER, P::VIEW_SLIDER]);
    $slider = sliderMake();

    $this->deleteJson("/api/v1/sliders/{$slider->id}")->assertOk();

    expect(Slider::withTrashed()->find($slider->id)->trashed())->toBeTrue();
    $this->getJson("/api/v1/sliders/{$slider->id}")->assertNotFound();
    $this->deleteJson("/api/v1/sliders/{$slider->id}")->assertNotFound();
});

// ---- change-status + reorder ----

it('toggles the slider status through PATCH change-status', function () {
    sliderAdmin([P::UPDATE_SLIDER]);
    $slider = sliderMake(['status' => true]);

    $response = $this->patchJson('/api/v1/sliders/change-status', ['id' => $slider->id])->assertOk();

    expect($response->json('data.status'))->toBeFalse()
        ->and((bool) $slider->fresh()->status)->toBeFalse();

    $this->patchJson('/api/v1/sliders/change-status', ['id' => 999])->assertUnprocessable();
});

it('reorders sliders through PUT reorder', function () {
    sliderAdmin([P::UPDATE_SLIDER]);
    $one = sliderMake();
    $two = sliderMake();
    $three = sliderMake();

    $this->putJson('/api/v1/sliders/reorder', ['sliders' => [$three->id, $one->id, $two->id]])->assertOk();

    expect(Slider::ordered()->pluck('id')->all())->toBe([$three->id, $one->id, $two->id]);

    $this->putJson('/api/v1/sliders/reorder', [])->assertUnprocessable();
    $this->putJson('/api/v1/sliders/reorder', ['sliders' => [999]])->assertUnprocessable();
});

// ---- storefront ----

it('serves only active sliders on the storefront index, filtered and ordered', function () {
    $one = sliderMake();
    sliderMake(['status' => false]);
    $three = sliderMake();

    $response = $this->getJson('/api/v1/general/sliders')->assertOk();
    expect($response->json('data'))->toHaveCount(2)
        ->and($response->json('data.0'))->toHaveKeys(['id', 'title', 'slug', 'status', 'image'])
        ->and($response->json('data.0.title'))->toBeString();

    $filtered = $this->getJson("/api/v1/general/sliders?slidersId={$three->id},{$one->id}&order=asc")->assertOk();
    expect($filtered->json('data.*.id'))->toBe([$one->id, $three->id]);

    // Unlike banners, the storefront slider limit is not clamped.
    $this->getJson('/api/v1/general/sliders?limit=1')->assertOk()->assertJsonCount(1, 'data');
});

it('shows a storefront slider by slug with only active products, 404 for unknown or inactive', function () {
    $slider = sliderMake();
    $inactive = sliderMake(['status' => false]);
    $product = sliderProduct();
    $hidden = sliderProduct(false);
    $slider->products()->sync([$product->id, $hidden->id]);

    $response = $this->getJson("/api/v1/general/sliders/{$slider->slug}")->assertOk();
    expect($response->json('data.id'))->toBe($slider->id)
        ->and($response->json('data.products'))->toHaveCount(1)
        ->and($response->json('data.products.0.id'))->toBe($product->id);

    $this->getJson('/api/v1/general/sliders?slug='.$slider->slug)->assertOk()->assertJsonPath('data.id', $slider->id);
    $this->getJson('/api/v1/general/sliders/nope')->assertNotFound();
    $this->getJson("/api/v1/general/sliders/{$inactive->slug}")->assertNotFound();
});
