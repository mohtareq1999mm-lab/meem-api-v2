<?php

// B1: flash sale parity port. Admin = legacy Rest/Routes.php lines 298-302;
// storefront = routes/api.php lines 104-109.

use App\Enums\ItemType;
use App\Enums\Permission as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\Marketing\Models\FlashSale;
use Modules\Product\Models\Product;
use Modules\Users\Models\User;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function flshAdmin(array $permissions = []): User
{
    $user = User::factory()->create(['type' => 'admin']);
    foreach ($permissions as $p) {
        Permission::findOrCreate($p, 'api');
        $user->givePermissionTo($p);
    }
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function flshProduct(): Product
{
    static $n = 0;
    $n++;

    return Product::create([
        'name' => ['en' => "Flash product {$n}", 'ar' => "منتج {$n}"],
        'slug' => "flash-product-{$n}",
        'description' => ['en' => 'd', 'ar' => 'و'],
        'price' => 100,
        'quantity' => 5,
        'status' => true,
        'product_type' => 'simple',
        'item_type' => ItemType::PHYSICAL,
    ]);
}

function flshMake(array $overrides = []): FlashSale
{
    static $i = 0;
    $i++;

    return FlashSale::create(array_merge([
        'title' => ['en' => "Flash {$i}", 'ar' => "فلاش {$i}"],
        'slug' => "flash-{$i}",
        'description' => ['en' => 'desc', 'ar' => 'وصف'],
        'start_date' => now()->subDay()->toDateString(),
        'end_date' => now()->addDays(3)->toDateString(),
        'status' => true,
        'type' => 'percentage',
        'discount' => 20,
        'max_discount_amount' => 50,
    ], $overrides));
}

function flshPayload(array $overrides = []): array
{
    return array_merge([
        'title' => ['en' => 'Big flash', 'ar' => 'فلاش كبير'],
        'description' => ['en' => 'Big', 'ar' => 'كبير'],
        'image-desktop' => UploadedFile::fake()->image('d.jpg'),
        'image-mobile' => UploadedFile::fake()->image('m.jpg'),
        'start_date' => now()->toDateString(),
        'end_date' => now()->addDays(2)->toDateString(),
        'type' => 'percentage',
        'discount' => 20,
        'max_discount_amount' => 50,
        'status' => 1,
    ], $overrides);
}

it('rejects every admin flash-sale route without a token', function () {
    $this->getJson('/api/v1/flash-sale')->assertUnauthorized();
    $this->postJson('/api/v1/flash-sale', [])->assertUnauthorized();
    $this->getJson('/api/v1/flash-sale/1')->assertUnauthorized();
    $this->putJson('/api/v1/flash-sale/1', [])->assertUnauthorized();
    $this->deleteJson('/api/v1/flash-sale/1')->assertUnauthorized();
    $this->putJson('/api/v1/flash-sale/reorder', [])->assertUnauthorized();
    $this->getJson('/api/v1/product-flash-sale-info')->assertUnauthorized();
});

it('gates the flash-sale routes on their legacy permissions', function (string $method, string $uri, string $permission) {
    flshAdmin();
    expect($this->json($method, $uri)->status())->toBe(403);

    flshAdmin([$permission]);
    expect($this->json($method, $uri, [])->status())->not->toBe(403);
})->with([
    ['GET', '/api/v1/flash-sale', P::VIEW_FlASH_SALE],
    ['POST', '/api/v1/flash-sale', P::CREATE_FlASH_SALE],
    ['PUT', '/api/v1/flash-sale/reorder', P::UPDATE_FlASH_SALE],
    ['GET', '/api/v1/product-flash-sale-info', P::VIEW_FlASH_SALE],
]);

it('lists flash sales with the 13-key envelope and filters', function () {
    flshAdmin([P::VIEW_FlASH_SALE]);
    $live = flshMake(['title' => ['en' => 'Alpha live', 'ar' => 'ألفا']]);
    flshMake(['status' => false, 'title' => ['en' => 'Beta off', 'ar' => 'بيتا']]);

    $response = $this->getJson('/api/v1/flash-sale')->assertOk();
    expect($response->json('data.total'))->toBe(2)
        ->and($response->json('data'))->toHaveKeys(['data', 'page', 'current_page', 'from', 'to', 'last_page', 'path', 'per_page', 'total', 'next_page_url', 'prev_page_url', 'last_page_url', 'first_page_url']);

    expect($this->getJson('/api/v1/flash-sale?active=1')->json('data.data.*.id'))->toBe([$live->id])
        ->and($this->getJson('/api/v1/flash-sale?inactive=1')->json('data.total'))->toBe(1)
        ->and($this->getJson('/api/v1/flash-sale?search=Alpha')->json('data.total'))->toBe(1);
});

it('stores a flash sale, attaches products and flags them', function () {
    Storage::fake('flashSales');
    flshAdmin([P::CREATE_FlASH_SALE]);
    $product = flshProduct();

    $response = $this->post('/api/v1/flash-sale', flshPayload(['products' => [$product->id]]), ['Accept' => 'application/json'])->assertOk();

    $data = $response->json('data');
    expect($data['slug'])->toBe('big-flash')
        ->and($data['is_valid'])->toBeTrue()
        ->and($data['products'])->toHaveCount(1)
        ->and($product->fresh()->has_flash_sale)->toBeTrue()
        ->and(FlashSale::count())->toBe(1);
});

it('validates the store payload', function () {
    flshAdmin([P::CREATE_FlASH_SALE]);

    $this->postJson('/api/v1/flash-sale', [])->assertUnprocessable()
        ->assertJsonValidationErrors(['title', 'description', 'start_date', 'end_date', 'type', 'discount', 'status']);

    $this->postJson('/api/v1/flash-sale', flshPayload(['max_discount_amount' => null]))
        ->assertUnprocessable()->assertJsonValidationErrors(['max_discount_amount']);
});

it('updates a flash sale, swaps products and clears the old flag', function () {
    flshAdmin([P::UPDATE_FlASH_SALE]);
    $sale = flshMake();
    $p1 = flshProduct();
    $p2 = flshProduct();
    $sale->products()->sync([$p1->id]);
    $p1->update(['has_flash_sale' => true]);

    $this->putJson("/api/v1/flash-sale/{$sale->id}", ['discount' => 30, 'products' => [$p2->id]])->assertOk();

    expect($sale->fresh()->discount)->toEqual(30)
        ->and($p1->fresh()->has_flash_sale)->toBeFalse()
        ->and($p2->fresh()->has_flash_sale)->toBeTrue()
        ->and((float) $p2->fresh()->price_after_flash_sale)->toEqual(70.0);
});

it('shows by id or slug and answers 404 for unknown', function () {
    flshAdmin([P::VIEW_FlASH_SALE]);
    $sale = flshMake();

    expect($this->getJson("/api/v1/flash-sale/{$sale->id}")->json('data.id'))->toBe($sale->id)
        ->and($this->getJson("/api/v1/flash-sale/{$sale->slug}")->json('data.id'))->toBe($sale->id);
    $this->getJson('/api/v1/flash-sale/999999')->assertNotFound();
});

it('deletes a flash sale softly', function () {
    flshAdmin([P::DELETE_FlASH_SALE]);
    $sale = flshMake();

    $this->deleteJson("/api/v1/flash-sale/{$sale->id}")->assertOk();
    expect(FlashSale::count())->toBe(0)
        ->and(FlashSale::withTrashed()->count())->toBe(1);
});

it('reorders flash sales', function () {
    flshAdmin([P::UPDATE_FlASH_SALE]);
    $a = flshMake();
    $b = flshMake();

    $this->putJson('/api/v1/flash-sale/reorder', ['flash_sales' => [$b->id, $a->id]])->assertOk();
    expect($b->fresh()->order)->toBeLessThan($a->fresh()->order);

    $this->putJson('/api/v1/flash-sale/reorder', ['flash_sales' => [999999]])->assertUnprocessable();
});

it('returns the flash sales of a product', function () {
    flshAdmin([P::VIEW_FlASH_SALE]);
    $sale = flshMake();
    $product = flshProduct();
    $sale->products()->sync([$product->id]);

    expect($this->getJson('/api/v1/product-flash-sale-info?id='.$product->id)->json('data'))->toHaveCount(1)
        ->and($this->getJson('/api/v1/product-flash-sale-info?id=999999')->json('data'))->toBeNull();
});

it('lists only valid flash sales on the storefront and finds one by slug', function () {
    $live = flshMake();
    flshMake(['status' => false]);
    flshMake(['end_date' => now()->subDay()->toDateString(), 'start_date' => now()->subDays(4)->toDateString()]);
    $product = flshProduct();
    $live->products()->sync([$product->id]);

    $list = $this->getJson('/api/v1/general/flash-sales')->assertOk();
    expect($list->json('data'))->toHaveCount(1)
        ->and($list->json('data.0'))->toHaveKeys(['id', 'name', 'discription', 'slug', 'start_date', 'image', 'end_date']);

    $bySlug = $this->getJson('/api/v1/general/flash-sales/'.$live->slug)->assertOk();
    expect($bySlug->json('data.id'))->toBe($live->id)
        ->and($bySlug->json('data.products'))->toHaveCount(1);

    expect($this->getJson('/api/v1/general/flash-sales?slug='.$live->slug)->json('data.id'))->toBe($live->id);
    $this->getJson('/api/v1/general/flash-sales/nope-nope')->assertNotFound();
    $this->getJson('/api/v1/general/flash-sales?order=sideways')->assertUnprocessable();
});

it('lists flash sale products, ending this week and ending today', function () {
    $sale = flshMake(['end_date' => now()->toDateString()]);
    $product = flshProduct();
    $product->update(['has_flash_sale' => true]);
    $sale->products()->sync([$product->id]);
    $later = flshMake(['end_date' => now()->addDays(20)->toDateString()]);
    $other = flshProduct();
    $other->update(['has_flash_sale' => true]);
    $later->products()->sync([$other->id]);

    expect($this->getJson('/api/v1/general/flash-sale-products')->assertOk()->json('data'))->toHaveCount(2)
        ->and($this->getJson('/api/v1/general/flash-sale-products-ending-today')->assertOk()->json('data.*.id'))->toBe([$product->id])
        ->and($this->getJson('/api/v1/general/flash-sale-products-ending-this-week')->assertOk()->json('data.*.id'))->toBe([$product->id]);
});

it('computes flash sale prices by type with the cap', function () {
    $product = flshProduct();
    $pct = flshMake(['type' => 'percentage', 'discount' => 50, 'max_discount_amount' => 30]);
    $fixed = flshMake(['type' => 'fixed_rate', 'discount' => 15]);
    $final = flshMake(['type' => 'final_price', 'discount' => 10]);
    $off = flshMake(['status' => false]);

    expect($pct->calcPrice(100))->toBe(70.0)
        ->and($fixed->calcPrice(100))->toBe(85.0)
        ->and($final->calcPrice(100))->toBe(10.0)
        ->and($off->calcPrice(100))->toBeNull()
        ->and($product->getFlashSalePrice())->toBeNull();

    $pct->products()->sync([$product->id]);
    $product->update(['has_flash_sale' => true]);
    expect($product->fresh()->getFlashSalePrice())->toBe(70.0);
});
