<?php

// K6b: storefront product reads, legacy routes/api.php lines 102-103 and 74 (brands-products),
// ProductController (General) lines 53-257, ProductService, ProductFilter.

use App\Enums\Permission as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\Catalog\Models\Brand;
use Modules\Catalog\Models\Category;
use Modules\Product\Models\Product;
use Modules\Product\Models\Tag;
use Modules\Users\Models\User;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function pubProduct(array $overrides = []): Product
{
    static $n = 0;
    $n++;

    return Product::create(array_merge([
        'name' => ['en' => "Pub {$n}", 'ar' => "عام {$n}"],
        'slug' => "pub-{$n}",
        'description' => ['en' => 'd', 'ar' => 'و'],
        'price' => 100,
        'quantity' => 5,
        'stock_quantity' => 5,
        'in_stock' => true,
        'status' => true,
        'product_type' => 'simple',
    ], $overrides));
}

function pubCategory(string $slug, ?int $parent = null): Category
{
    return Category::create(['name' => ['en' => $slug, 'ar' => $slug], 'slug' => $slug, 'status' => true, 'parent_id' => $parent]);
}

it('lists active products without a token', function () {
    pubProduct();
    pubProduct(['status' => false]);

    $res = $this->getJson('/api/v1/general/products')->assertOk();

    expect($res->json('data.data'))->toHaveCount(1);
    expect($res->json('data'))->toHaveKeys(['data', 'links', 'filters', 'categories']);
});

it('rejects an unknown strategy type and the flash-sale types (S16)', function () {
    $this->getJson('/api/v1/general/products?type=nope')->assertUnprocessable();
    $this->getJson('/api/v1/general/products?type=flash_sales_product')->assertUnprocessable();
});

it('serves the registered strategy types', function () {
    pubProduct(['sold_quantity' => 9]);
    foreach (['index', 'best_product_sales', 'brands_product', 'new_arrivals', 'all_product_discounts', 'product_discount_today_or_low_qty', 'product_for_parent_category'] as $type) {
        $this->getJson("/api/v1/general/products?type={$type}")->assertOk();
    }
});

it('filters by category slug including descendants, brand and tag', function () {
    $parent = pubCategory('parent');
    $child = pubCategory('child', $parent->id);
    $a = pubProduct();
    pubProduct();
    $a->categories()->attach($child->id);
    $brand = Brand::create(['name' => ['en' => 'B', 'ar' => 'ب'], 'slug' => 'b', 'status' => true]);
    $a->brands()->attach($brand->id);
    $tag = Tag::create(['name' => ['en' => 'T', 'ar' => 'ت'], 'slug' => 't']);
    $a->tags()->attach($tag->id);

    expect($this->getJson('/api/v1/general/products?category=parent')->json('data.data'))->toHaveCount(1);
    expect($this->getJson('/api/v1/general/products?brand=b')->json('data.data'))->toHaveCount(1);
    expect($this->getJson('/api/v1/general/products?tag=t')->json('data.data'))->toHaveCount(1);
    expect($this->getJson('/api/v1/general/products?category=missing')->json('data.data'))->toHaveCount(0);
});

it('filters by price range and ids', function () {
    $a = pubProduct(['price' => 10]);
    pubProduct(['price' => 500]);

    expect($this->getJson('/api/v1/general/products?minPrice=100')->json('data.data'))->toHaveCount(1);
    expect($this->getJson('/api/v1/general/products?productsId='.$a->id)->json('data.data'))->toHaveCount(1);
});

it('orders by price and paginates with a limit', function () {
    pubProduct(['price' => 10]);
    pubProduct(['price' => 30]);
    pubProduct(['price' => 20]);

    $res = $this->getJson('/api/v1/general/products?order_price=asc&limit=2')->assertOk();

    expect($res->json('data.data'))->toHaveCount(2);
    expect($res->json('data.links.total'))->toBe(3);
});

it('rejects cursor pagination while the flag is off', function () {
    $this->getJson('/api/v1/general/products?pagination=cursor')->assertUnprocessable();
});

it('searches by name', function () {
    pubProduct(['name' => ['en' => 'Zebra', 'ar' => 'حمار']]);
    pubProduct();

    expect($this->getJson('/api/v1/general/products?search=Zebra')->json('data.data'))->toHaveCount(1);
});

it('shows a product by slug with related, cross-sell keys and filters', function () {
    $cat = pubCategory('rel');
    $a = pubProduct(['slug' => 'main-one']);
    $b = pubProduct();
    $a->categories()->attach($cat->id);
    $b->categories()->attach($cat->id);

    $res = $this->getJson('/api/v1/general/products/main-one')->assertOk();

    expect($res->json('data.slug'))->toBe('main-one');
    expect($res->json('data.related_products'))->toHaveCount(1);
    expect($res->json('data.cross_sell_products'))->toBe([]);
    expect($res->json('data.eligible_cross_sell_count'))->toBe(0);
    // Pinned quirk: the legacy route has no name, so the `filters` block is always merged.
    expect($res->json('data'))->toHaveKey('filters');
});

it('returns 404 for a missing or inactive slug', function () {
    pubProduct(['slug' => 'off', 'status' => false]);

    $this->getJson('/api/v1/general/products/off')->assertNotFound();
    $this->getJson('/api/v1/general/products/missing')->assertNotFound();
});

it('serves brands-products grouped by active brand', function () {
    $brand = Brand::create(['name' => ['en' => 'B', 'ar' => 'ب'], 'slug' => 'bb', 'status' => true]);
    pubProduct()->brands()->attach($brand->id);

    $res = $this->getJson('/api/v1/general/brands-products')->assertOk();

    expect($res->json('data'))->toHaveCount(1);
});

it('shows a brand by slug with its products again (K1 S3 restored)', function () {
    $brand = Brand::create(['name' => ['en' => 'B', 'ar' => 'ب'], 'slug' => 'bs', 'status' => true]);
    pubProduct()->brands()->attach($brand->id);

    $this->getJson('/api/v1/general/brands/bs')->assertOk();
});

// ---- K1 S2 / K2 S5 restorations (K6b) ----

it('syncs products on admin brand create and update and returns the products block', function () {
    Storage::fake('brands');
    $user = User::factory()->create(['type' => 'admin']);
    foreach ([P::CREATE_BRAND, P::UPDATE_BRAND] as $p) {
        Permission::findOrCreate($p, 'api');
        $user->givePermissionTo($p);
    }
    Sanctum::actingAs($user, ['*'], 'sanctum');

    $first = pubProduct();
    $second = pubProduct();

    $created = $this->post('/api/v1/brands', [
        'name' => ['en' => 'Sync', 'ar' => 'مزامنة'],
        'image-desktop' => UploadedFile::fake()->image('d.png'),
        'image-mobile' => UploadedFile::fake()->image('m.png'),
        'products' => [$first->id],
    ], ['Accept' => 'application/json'])->assertStatus(201)->json();

    expect($created['data']['products'])->toHaveCount(1);
    expect($first->fresh()->brands()->pluck('brands.id')->all())->toContain($created['data']['id']);

    $updated = $this->put("/api/v1/brands/{$created['data']['id']}", [
        'name' => ['en' => 'Sync', 'ar' => 'مزامنة'],
        'products' => [$second->id],
    ], ['Accept' => 'application/json'])->assertOk()->json();

    expect($updated['data']['products'])->toHaveCount(1);
    expect($second->fresh()->brands()->pluck('brands.id')->all())->toContain($created['data']['id']);
    expect($first->fresh()->brands()->pluck('brands.id')->all())->not->toContain($created['data']['id']);
});

it('syncs products on admin category create and sorts the index by products_count', function () {
    Storage::fake('categories');
    $user = User::factory()->create(['type' => 'admin']);
    foreach ([P::CREATE_CATEGORY, P::VIEW_CATEGORIES] as $p) {
        Permission::findOrCreate($p, 'api');
        $user->givePermissionTo($p);
    }
    Sanctum::actingAs($user, ['*'], 'sanctum');

    $first = pubProduct();
    $second = pubProduct();
    Category::create(['name' => ['en' => 'Empty', 'ar' => 'فارغ'], 'slug' => 'empty', 'status' => true]);

    $created = $this->post('/api/v1/categories', [
        'name' => ['en' => 'Full', 'ar' => 'ممتلئ'],
        'image-desktop' => UploadedFile::fake()->image('d.png'),
        'image-mobile' => UploadedFile::fake()->image('m.png'),
        'products' => [$first->id, $second->id],
    ], ['Accept' => 'application/json'])->assertOk()->json();

    expect($created['data']['products'])->toHaveCount(2);
    expect($first->fresh()->categories()->pluck('categories.id')->all())->toContain($created['data']['id']);

    $rows = $this->getJson('/api/v1/categories?order=products_count&sortedBy=desc')->assertOk()->json('data.data');
    expect($rows[0]['slug'])->toBe('full');
    expect($rows[0]['products_count'])->toBe(2);
    expect($rows[1]['products_count'])->toBe(0);
});

it('serves storefront category products and products_count', function () {
    $category = pubCategory('with-products');
    pubProduct()->categories()->attach($category->id);

    $res = $this->getJson('/api/v1/general/categories/with-products')->assertOk();

    expect($res->json('data.products_count'))->toBe(1);
    expect($res->json('data.products'))->toHaveCount(1);
});
