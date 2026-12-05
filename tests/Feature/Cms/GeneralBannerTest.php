<?php

// M1: storefront banner reads. Route surface = legacy routes/api.php lines 76-77,
// inside the `v1/general` group (`api` + `throttle:public-api`, no auth).

use App\Enums\ItemType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Cms\Models\Banner;
use Modules\Product\Models\Product;

uses(RefreshDatabase::class);

function generalBannerMake(array $overrides = []): Banner
{
    static $i = 0;
    $i++;

    return Banner::create(array_merge([
        'title' => ['en' => "Store banner {$i}", 'ar' => "لافتة متجر {$i}"],
        'description' => ['en' => 'Storefront banner', 'ar' => 'لافتة'],
        'status' => true,
    ], $overrides));
}

function generalBannerProduct(bool $status = true): Product
{
    static $n = 0;
    $n++;

    return Product::create([
        'name' => ['en' => "Linked product {$n}", 'ar' => "منتج {$n}"],
        'slug' => "linked-product-{$n}",
        'description' => ['en' => 'd', 'ar' => 'و'],
        'price' => 10,
        'quantity' => 1,
        'status' => $status,
        'product_type' => 'simple',
        'item_type' => ItemType::PHYSICAL,
    ]);
}

it('serves only active banners on the storefront index', function () {
    generalBannerMake(['status' => true]);
    generalBannerMake(['status' => false]);

    $response = $this->getJson('/api/v1/general/banners')->assertOk();

    expect($response->json('data'))->toHaveCount(1)
        ->and($response->json('data.0'))->toHaveKeys(['id', 'title', 'slug', 'description', 'image', 'status']);
});

it('clamps the limit, filters by bannersId and orders ascending on request', function () {
    $one = generalBannerMake();
    $two = generalBannerMake();
    $three = generalBannerMake();

    $this->getJson('/api/v1/general/banners?limit=1')->assertOk()->assertJsonCount(1, 'data');

    $response = $this->getJson("/api/v1/general/banners?bannersId={$three->id},{$one->id}&order=asc")->assertOk();
    expect($response->json('data.*.id'))->toBe([$one->id, $three->id]);
});

it('delegates to the slug lookup when the index carries a slug query', function () {
    $banner = generalBannerMake();

    $response = $this->getJson('/api/v1/general/banners?slug='.$banner->slug)->assertOk();

    expect($response->json('data.id'))->toBe($banner->id);
});

it('shows a banner by slug, 404 for unknown or inactive', function () {
    $banner = generalBannerMake();
    $inactive = generalBannerMake(['status' => false]);

    $this->getJson("/api/v1/general/banners/{$banner->slug}")
        ->assertOk()
        ->assertJsonPath('data.id', $banner->id);

    $this->getJson('/api/v1/general/banners/nope')->assertNotFound();
    $this->getJson("/api/v1/general/banners/{$inactive->slug}")->assertNotFound();
});

it('pins the with_products quirk: products load by default and only the string false skips them', function () {
    $banner = generalBannerMake();
    $product = generalBannerProduct();
    $inactiveProduct = generalBannerProduct(false);
    $banner->products()->sync([$product->id, $inactiveProduct->id]);

    $withProducts = $this->getJson("/api/v1/general/banners/{$banner->slug}")->assertOk();
    expect($withProducts->json('data.products'))->toHaveCount(1)
        ->and($withProducts->json('data.products.0.id'))->toBe($product->id);

    $without = $this->getJson("/api/v1/general/banners/{$banner->slug}?with_products=false")->assertOk();
    expect($without->json('data'))->not->toHaveKey('products');
});
