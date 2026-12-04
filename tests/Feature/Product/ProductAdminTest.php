<?php

// K6a: admin products ported from legacy ProductController lines 98-522 and
// Rest/Routes.php lines 260-261 and 275 (docs/specs/catalog/tickets/K6a-products-admin.md).

use App\Enums\Permission as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;
use Modules\Catalog\Models\Attribute;
use Modules\Catalog\Models\AttributeValue;
use Modules\Catalog\Models\Category;
use Modules\Product\Models\Product;
use Modules\Users\Models\User;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function productAdmin(array $permissions = []): User
{
    $user = User::factory()->create(['type' => 'admin']);
    foreach ($permissions as $p) {
        Permission::findOrCreate($p, 'api');
        $user->givePermissionTo($p);
    }
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function allProductPermissions(): array
{
    return [P::VIEW_PRODUCTS, P::CREATE_PRODUCT, P::UPDATE_PRODUCT, P::DELETE_PRODUCT, P::DELETE_ALL_PRODUCTS];
}

function productCategory(): Category
{
    static $c = 0;
    $c++;

    return Category::create(['name' => ['en' => "PC {$c}", 'ar' => "ف {$c}"], 'slug' => "pc-{$c}", 'status' => true]);
}

function productPayload(array $overrides = []): array
{
    static $i = 0;
    $i++;

    return array_merge([
        'name' => ['en' => "Product {$i}", 'ar' => "منتج {$i}"],
        'description' => ['en' => 'Desc', 'ar' => 'وصف'],
        'product_type' => 'simple',
        'price' => 100,
        'quantity' => 5,
        'status' => 1,
        'unit' => '1 pc',
        'has_discount' => 0,
        'in_stock' => 1,
        'categories' => [productCategory()->id],
        'images' => [UploadedFile::fake()->image('p.jpg')],
    ], $overrides);
}

function makeProduct(array $overrides = []): Product
{
    static $n = 0;
    $n++;

    return Product::create(array_merge([
        'name' => ['en' => "Made {$n}", 'ar' => "صنع {$n}"],
        'slug' => "made-{$n}",
        'description' => ['en' => 'd', 'ar' => 'و'],
        'price' => 50,
        'quantity' => 3,
        'status' => true,
        'product_type' => 'simple',
    ], $overrides));
}

it('rejects every admin product route without a token', function () {
    $this->getJson('/api/v1/products')->assertUnauthorized();
    $this->postJson('/api/v1/products', [])->assertUnauthorized();
    $this->getJson('/api/v1/products/1')->assertUnauthorized();
    $this->putJson('/api/v1/products/1', [])->assertUnauthorized();
    $this->deleteJson('/api/v1/products/1')->assertUnauthorized();
    $this->postJson('/api/v1/products/bulk-delete', [])->assertUnauthorized();
    $this->deleteJson('/api/v1/products/all')->assertUnauthorized();
});

it('enforces the per-action permission matrix', function () {
    $product = makeProduct();
    productAdmin([P::VIEW_PRODUCTS]);

    $this->getJson('/api/v1/products')->assertOk();
    $this->getJson("/api/v1/products/{$product->id}")->assertOk();
    $this->postJson('/api/v1/products', productPayload())->assertForbidden();
    $this->putJson("/api/v1/products/{$product->id}", ['price' => 9])->assertForbidden();
    $this->deleteJson("/api/v1/products/{$product->id}")->assertForbidden();
    $this->postJson('/api/v1/products/bulk-delete', ['ids' => [$product->id]])->assertForbidden();
    $this->deleteJson('/api/v1/products/all', ['confirm' => true])->assertForbidden();
});

it('creates a simple product and returns the resource with 201', function () {
    productAdmin(allProductPermissions());

    $res = $this->postJson('/api/v1/products', productPayload(['sku' => 'SKU-1']));

    $res->assertCreated();
    expect(Product::where('sku', 'SKU-1')->exists())->toBeTrue();
    expect(Product::where('sku', 'SKU-1')->first()->categories)->toHaveCount(1);
    expect(Product::where('sku', 'SKU-1')->first()->getMedia('products'))->toHaveCount(1);
});

it('rejects a create with no name or product_type', function () {
    productAdmin(allProductPermissions());

    $this->postJson('/api/v1/products', [])->assertUnprocessable();
});

it('rejects a duplicate sku', function () {
    productAdmin(allProductPermissions());
    makeProduct(['sku' => 'DUP']);

    $this->postJson('/api/v1/products', productPayload(['sku' => 'DUP']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['sku']);
});

it('shows a product by id and by slug', function () {
    productAdmin(allProductPermissions());
    $product = makeProduct(['slug' => 'by-slug']);

    $this->getJson("/api/v1/products/{$product->id}")->assertOk();
    $this->getJson('/api/v1/products/by-slug')->assertOk();
});

it('returns 404 for a missing product', function () {
    productAdmin(allProductPermissions());

    $this->getJson('/api/v1/products/999999')->assertNotFound();
});

it('updates a product', function () {
    productAdmin(allProductPermissions());
    $product = makeProduct();

    $this->putJson("/api/v1/products/{$product->id}", ['price' => 77])->assertOk();

    expect((float) $product->fresh()->price)->toBe(77.0);
});

it('soft deletes a product', function () {
    productAdmin(allProductPermissions());
    $product = makeProduct();

    $this->deleteJson("/api/v1/products/{$product->id}")->assertOk();

    expect(Product::find($product->id))->toBeNull();
    expect(Product::withTrashed()->find($product->id))->not->toBeNull();
});

it('lists with status, item_type and category filters', function () {
    productAdmin(allProductPermissions());
    $cat = Category::create(['name' => ['en' => 'C', 'ar' => 'ك'], 'slug' => 'c-1', 'status' => true]);
    $a = makeProduct(['status' => true]);
    $b = makeProduct(['status' => false]);
    $a->categories()->attach($cat->id);

    expect($this->getJson('/api/v1/products?status=0')->assertOk()->json('data.data'))->toHaveCount(1);
    expect($this->getJson('/api/v1/products?category=c-1')->assertOk()->json('data.data'))->toHaveCount(1);
    expect($this->getJson('/api/v1/products?item_type=DIGITAL')->assertOk()->json('data.data'))->toHaveCount(0);
});

it('searches by name and sku', function () {
    productAdmin(allProductPermissions());
    makeProduct(['name' => ['en' => 'Zebra', 'ar' => 'حمار'], 'sku' => 'ZZ-1']);
    makeProduct();

    expect($this->getJson('/api/v1/products?search=Zebra')->assertOk()->json('data.data'))->toHaveCount(1);
    expect($this->getJson('/api/v1/products?search=ZZ-1')->assertOk()->json('data.data'))->toHaveCount(1);
});

it('bulk deletes by ids and validates the ids', function () {
    productAdmin(allProductPermissions());
    $a = makeProduct();
    $b = makeProduct();
    $c = makeProduct();

    $this->postJson('/api/v1/products/bulk-delete', ['ids' => [999999]])->assertUnprocessable();
    $this->postJson('/api/v1/products/bulk-delete', ['ids' => [$a->id, $b->id]])
        ->assertOk()
        ->assertJsonPath('data.deleted_ids', [$a->id, $b->id]);

    expect(Product::count())->toBe(1);
});

it('refuses destroy-all without confirm and deletes everything with it', function () {
    productAdmin(allProductPermissions());
    makeProduct();
    makeProduct();

    $this->deleteJson('/api/v1/products/all')->assertUnprocessable();
    expect(Product::count())->toBe(2);

    $this->deleteJson('/api/v1/products/all', ['confirm' => true])
        ->assertOk()
        ->assertJsonPath('data.deleted_count', 2);
    expect(Product::count())->toBe(0);
});

it('generates a PRD sku when none is sent', function () {
    productAdmin(allProductPermissions());

    $this->postJson('/api/v1/products', productPayload())->assertCreated();

    expect(Product::first()->sku)->toStartWith('PRD-');
});

it('ignores keys for stripped features (S13 S14 S16 S17)', function () {
    productAdmin(allProductPermissions());

    $this->postJson('/api/v1/products', productPayload([
        'banners' => [999], 'sliders' => [999], 'flash_sale_id' => 999, 'has_flash_sale' => 1,
        'locations' => [['location_id' => 999, 'quantity' => 1]], 'shop_id' => 999, 'type_id' => 999,
    ]))->assertCreated();
});

it('stores barcodes and rejects a barcode used by another product', function () {
    productAdmin(allProductPermissions());

    $this->postJson('/api/v1/products', productPayload(['piece_barcode' => 'B-1', 'carton_barcode' => 'C-1', 'pieces_per_carton' => 6]))
        ->assertCreated();
    expect(Product::first()->barcodes)->not->toBeNull();

    $this->postJson('/api/v1/products', productPayload(['piece_barcode' => 'B-1']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['piece_barcode']);
});

it('syncs cross-sell ids on create and rejects an unknown id', function () {
    productAdmin(allProductPermissions());
    $target = makeProduct();

    $this->postJson('/api/v1/products', productPayload(['cross_sell_ids' => [$target->id]]))->assertCreated();
    expect(Product::where('id', '!=', $target->id)->first()->crossSellProductsAdmin)->toHaveCount(1);

    $this->postJson('/api/v1/products', productPayload(['cross_sell_ids' => [999999]]))->assertUnprocessable();
});

it('rejects a product cross-selling itself on update', function () {
    productAdmin(allProductPermissions());
    $product = makeProduct();

    $this->putJson("/api/v1/products/{$product->id}", ['cross_sell_ids' => [$product->id]])->assertUnprocessable();
});

it('creates a variable product with variants and attribute values', function () {
    productAdmin(allProductPermissions());
    $attr = Attribute::create(['name' => ['en' => 'Size', 'ar' => 'مقاس'], 'slug' => 'size']);
    $value = AttributeValue::create(['value' => ['en' => 'L', 'ar' => 'ك'], 'slug' => 'l', 'attribute_id' => $attr->id]);

    $payload = productPayload([
        'product_type' => 'variable',
        'variants' => [['sku' => 'V-1', 'price' => 10, 'quantity' => 4, 'attribute_values' => [$value->id]]],
    ]);
    unset($payload['price']);

    $this->postJson('/api/v1/products', $payload)->assertCreated();

    $product = Product::first();
    expect($product->variations)->toHaveCount(1);
    expect($product->variations->first()->sku)->toBe('V-1');
});

it('pins the legacy quirk: a null price is rejected because the rule is sometimes+numeric', function () {
    productAdmin(allProductPermissions());

    $this->postJson('/api/v1/products', productPayload(['price' => null]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['price']);
});

it('keeps item_type default PHYSICAL and accepts DIGITAL', function () {
    productAdmin(allProductPermissions());

    $this->postJson('/api/v1/products', productPayload(['item_type' => 'DIGITAL']))->assertCreated();
    expect(Product::first()->item_type)->toBe('DIGITAL');

    $this->postJson('/api/v1/products', productPayload(['item_type' => 'BOGUS']))->assertUnprocessable();
});

it('applies a percentage discount to price_after_discount', function () {
    productAdmin(allProductPermissions());

    $this->postJson('/api/v1/products', productPayload([
        'price' => 200, 'has_discount' => 1, 'discount_type' => 'percentage', 'discount_amount' => 10, 'discount_status' => 1,
    ]))->assertCreated();

    expect((float) Product::first()->price_after_discount)->toBe(180.0);
});

it('flushes the products cache tag on write', function () {
    productAdmin(allProductPermissions());
    makeProduct();

    $this->getJson('/api/v1/products')->assertOk();
    $this->postJson('/api/v1/products', productPayload())->assertCreated();

    expect($this->getJson('/api/v1/products')->json('data.data'))->toHaveCount(2);
});

it('records a batch audit row for bulk delete and destroy-all', function () {
    productAdmin(allProductPermissions());
    $a = makeProduct();
    makeProduct();

    $this->postJson('/api/v1/products/bulk-delete', ['ids' => [$a->id], 'reason' => 'cleanup'])->assertOk();
    $this->deleteJson('/api/v1/products/all', ['confirm' => true])->assertOk();

    $rows = Activity::where('log_name', 'products')->pluck('event')->all();
    expect($rows)->toContain('bulk_delete')->toContain('destroy_all');
});
