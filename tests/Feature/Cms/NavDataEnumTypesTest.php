<?php

// M10: nav-data (legacy routes/api.php line 67) and enum-types (legacy Rest/Routes.php lines 626-638).

use App\Services\General\NavDataService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Modules\Catalog\Models\Category;

uses(RefreshDatabase::class);

function navCat(string $en, array $o = []): Category
{
    return Category::create(array_merge([
        'name' => ['en' => $en, 'ar' => $en.' ar'],
        'slug' => str($en)->slug()->toString(),
        'status' => true,
    ], $o));
}

beforeEach(fn () => Cache::flush());

it('serves enum-types with the six legacy lists in order', function () {
    $this->getJson('/api/v1/enum-types')->assertOk()->assertExactJson([
        'discount-type' => ['percentage', 'fixed_rate', 'free_shipping'],
        'coupon-type' => ['fixed_rate', 'percentage', 'free_shipping'],
        'product-type' => ['simple', 'variable'],
        'promotion-type' => ['price', 'quantity'],
        'promotion-mount-type' => ['fixed_rate', 'percentage', 'gift'],
        'flash-sale-type' => ['percentage', 'fixed_rate', 'final_price'],
    ]);
});

it('returns active root categories with nested children up to level 3', function () {
    $root = navCat('Root', ['active_nav' => true]);
    $child = navCat('Child', ['parent_id' => $root->id]);
    navCat('Grand', ['parent_id' => $child->id]);
    navCat('Hidden', ['status' => false]);
    navCat('Hidden child', ['parent_id' => $root->id, 'status' => false]);

    $res = $this->getJson('/api/v1/general/nav-data')->assertOk();
    $data = $res->json('data');

    expect($data)->toHaveCount(1)
        ->and($data[0]['slug'])->toBe('root')
        ->and($data[0]['level'])->toBe(1)
        ->and($data[0]['active_nav'])->toBeTrue()
        ->and($data[0])->toHaveKeys(['id', 'name', 'slug', 'level', 'active_nav', 'image', 'children'])
        ->and($data[0]['image'])->toHaveKeys(['desktop', 'mobile'])
        ->and($data[0]['children'])->toHaveCount(1)
        ->and($data[0]['children'][0]['slug'])->toBe('child')
        ->and($data[0]['children'][0]['children'])->toHaveCount(1)
        ->and($data[0]['children'][0]['children'][0]['children'])->toBe([]);
});

it('limits depth with the level query param', function () {
    $root = navCat('Root');
    $child = navCat('Child', ['parent_id' => $root->id]);
    navCat('Grand', ['parent_id' => $child->id]);

    expect($this->getJson('/api/v1/general/nav-data?level=1')->json('data.0.children'))->toBe([]);
    $two = $this->getJson('/api/v1/general/nav-data?level=2')->json('data.0.children');
    expect($two)->toHaveCount(1)->and($two[0]['children'])->toBe([]);
    expect($this->getJson('/api/v1/general/nav-data?level=0')->json('data.0.children.0.children'))->toHaveCount(1);
    expect($this->getJson('/api/v1/general/nav-data?level=9')->json('data.0.children.0.children'))->toHaveCount(1);
});

it('caches nav data and clears it when a category changes', function () {
    navCat('Alpha');
    expect($this->getJson('/api/v1/general/nav-data')->json('data'))->toHaveCount(1);
    expect(Cache::has('home:home-nav-bar'))->toBeTrue();

    navCat('Beta');
    expect($this->getJson('/api/v1/general/nav-data')->json('data'))->toHaveCount(2);

    NavDataService::clearCache();
    expect(Cache::has('home:home-nav-bar'))->toBeFalse();
});
