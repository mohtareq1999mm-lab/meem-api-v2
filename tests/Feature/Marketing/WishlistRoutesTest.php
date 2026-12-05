<?php

// B3: wishlists parity port (legacy Rest/Routes.php lines 334-342).

use App\Enums\ItemType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\Marketing\Models\Wishlist;
use Modules\Product\Models\Product;
use Modules\Users\Models\User;

uses(RefreshDatabase::class);

function wshUser(): User
{
    $user = User::factory()->create();
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function wshProduct(bool $variable = false): Product
{
    static $n = 0;
    $n++;

    return Product::create([
        'name' => ['en' => "Wish product {$n}", 'ar' => "منتج {$n}"],
        'slug' => "wish-product-{$n}",
        'description' => ['en' => 'd', 'ar' => 'و'],
        'price' => 100,
        'quantity' => 5,
        'status' => true,
        'product_type' => $variable ? 'variable' : 'simple',
        'item_type' => ItemType::PHYSICAL,
    ]);
}

function wshVariant(Product $product): int
{
    return $product->variations()->forceCreate([
        'product_id' => $product->id,
        'price' => 80,
        'quantity' => 3,
    ])->id;
}

it('rejects the wishlist routes without a token', function () {
    $this->getJson('/api/v1/wishlists')->assertUnauthorized();
    $this->postJson('/api/v1/wishlists', [])->assertUnauthorized();
    $this->patchJson('/api/v1/wishlists/toggle', [])->assertUnauthorized();
    $this->getJson('/api/v1/wishlists/in_wishlist/1')->assertUnauthorized();
    $this->deleteJson('/api/v1/wishlists/1')->assertUnauthorized();
});

it('adds a product and blocks duplicates', function () {
    $user = wshUser();
    $product = wshProduct();

    $this->postJson('/api/v1/wishlists', [])->assertUnprocessable()->assertJsonValidationErrors(['product_id']);
    $this->postJson('/api/v1/wishlists', ['product_id' => 999999])->assertUnprocessable();

    $this->postJson('/api/v1/wishlists', ['product_id' => $product->id])->assertOk()
        ->assertJsonPath('data.product_id', $product->id)
        ->assertJsonPath('data.user_id', $user->id);

    $this->postJson('/api/v1/wishlists', ['product_id' => $product->id])->assertStatus(400)
        ->assertJsonPath('success', false);
    expect(Wishlist::count())->toBe(1);
});

it('requires a variant for variable products and keys rows by variant', function () {
    wshUser();
    $product = wshProduct(true);
    $one = wshVariant($product);
    $two = wshVariant($product);

    $this->postJson('/api/v1/wishlists', ['product_id' => $product->id])
        ->assertUnprocessable()->assertJsonValidationErrors(['product_variant_id']);

    $this->postJson('/api/v1/wishlists', ['product_id' => $product->id, 'product_variant_id' => $one])->assertOk();
    $this->postJson('/api/v1/wishlists', ['product_id' => $product->id, 'product_variant_id' => $two])->assertOk();
    $this->postJson('/api/v1/wishlists', ['product_id' => $product->id, 'product_variant_id' => $one])->assertStatus(400);
    expect(Wishlist::count())->toBe(2);
});

it('toggles a wishlist row on and off', function () {
    wshUser();
    $product = wshProduct();

    $this->patchJson('/api/v1/wishlists/toggle', ['product_id' => $product->id])->assertOk();
    expect(Wishlist::count())->toBe(1);

    $this->patchJson('/api/v1/wishlists/toggle', ['product_id' => $product->id])->assertOk();
    expect(Wishlist::count())->toBe(0);
});

it('lists only the caller products with the product shape', function () {
    $user = wshUser();
    $mine = wshProduct();
    $other = wshProduct();
    $variable = wshProduct(true);
    $variantId = wshVariant($variable);
    wshVariant($variable);

    Wishlist::create(['user_id' => $user->id, 'product_id' => $mine->id]);
    Wishlist::create(['user_id' => $user->id, 'product_id' => $variable->id, 'product_variant_id' => $variantId]);
    Wishlist::create(['user_id' => User::factory()->create()->id, 'product_id' => $other->id]);

    $response = $this->getJson('/api/v1/wishlists')->assertOk();

    expect($response->json('data.total'))->toBe(2)
        ->and($response->json('data'))->toHaveKeys(['data', 'page', 'current_page', 'from', 'to', 'last_page', 'path', 'per_page', 'total', 'next_page_url', 'prev_page_url', 'last_page_url', 'first_page_url'])
        ->and(collect($response->json('data.data'))->pluck('id')->sort()->values()->all())->toBe(collect([$mine->id, $variable->id])->sort()->values()->all());

    $item = collect($response->json('data.data'))->firstWhere('id', $variable->id);
    expect($item['variants'])->toHaveCount(1)
        ->and($item['variants'][0]['id'])->toBe($variantId)
        ->and($item)->toHaveKeys(['name', 'slug', 'price', 'current_price', 'in_stock', 'images']);
});

it('removes a product by id and scopes the removal to the owner', function () {
    $user = wshUser();
    $product = wshProduct();
    $variable = wshProduct(true);
    $variantId = wshVariant($variable);

    Wishlist::create(['user_id' => $user->id, 'product_id' => $product->id]);
    Wishlist::create(['user_id' => $user->id, 'product_id' => $variable->id, 'product_variant_id' => $variantId]);
    Wishlist::create(['user_id' => User::factory()->create()->id, 'product_id' => $product->id]);

    $this->deleteJson('/api/v1/wishlists/999999')->assertNotFound();
    $this->deleteJson("/api/v1/wishlists/{$variable->id}")->assertNotFound();

    $this->deleteJson("/api/v1/wishlists/{$variable->id}?product_variant_id={$variantId}")->assertOk();
    $this->deleteJson("/api/v1/wishlists/{$product->id}")->assertOk()->assertJsonPath('data', true);
    $this->deleteJson("/api/v1/wishlists/{$product->id}")->assertNotFound();

    expect(Wishlist::count())->toBe(1);
});

it('reports whether a product is in the caller wishlist', function () {
    $user = wshUser();
    $product = wshProduct();

    $absent = $this->getJson("/api/v1/wishlists/in_wishlist/{$product->id}")->assertOk();
    expect($absent->json())->not->toHaveKey('data');

    Wishlist::create(['user_id' => User::factory()->create()->id, 'product_id' => $product->id]);
    expect($this->getJson("/api/v1/wishlists/in_wishlist/{$product->id}")->json())->not->toHaveKey('data');

    Wishlist::create(['user_id' => $user->id, 'product_id' => $product->id]);
    $this->getJson("/api/v1/wishlists/in_wishlist/{$product->id}")->assertOk()->assertJsonPath('data', true);
});
