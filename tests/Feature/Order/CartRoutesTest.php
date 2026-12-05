<?php

// B8a: cart routes (legacy packages/marvel/src/Rest/Routes.php lines 418-427, CartController all lines).

use App\Enums\ItemType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\Marketing\Models\Promotion;
use Modules\Order\Models\Cart;
use Modules\Order\Models\CartItem;
use Modules\Product\Models\Product;
use Modules\Product\Models\ProductVariant;
use Modules\Users\Models\User;

uses(RefreshDatabase::class);

function crtUser(): User
{
    $user = User::factory()->create();
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function crtProduct(array $overrides = []): Product
{
    static $n = 0;
    $n++;

    return Product::create(array_merge([
        'name' => ['en' => "Cart product {$n}", 'ar' => "منتج {$n}"],
        'slug' => "crt-product-{$n}",
        'description' => ['en' => 'd', 'ar' => 'و'],
        'price' => 100,
        'quantity' => 10,
        'status' => true,
        'product_type' => 'simple',
        'item_type' => ItemType::PHYSICAL,
    ], $overrides));
}

function crtCart(User $user): Cart
{
    return Cart::create(['user_id' => $user->id, 'status' => 'active']);
}

it('rejects every cart route without a token', function () {
    $this->getJson('/api/v1/cart')->assertUnauthorized();
    $this->postJson('/api/v1/cart', [])->assertUnauthorized();
    $this->getJson('/api/v1/cart/1')->assertUnauthorized();
    $this->postJson('/api/v1/cart/bulk-items', [])->assertUnauthorized();
    $this->putJson('/api/v1/cart/update-item', [])->assertUnauthorized();
    $this->deleteJson('/api/v1/cart/delete-item/1')->assertUnauthorized();
    $this->deleteJson('/api/v1/cart/delete-items')->assertUnauthorized();
});

it('creates the cart on first add with server-side pricing and totals', function () {
    $user = crtUser();
    $product = crtProduct(['price' => 100]);

    $response = $this->postJson('/api/v1/cart', [
        'item' => ['product_id' => $product->id, 'quantity' => 2, 'shipping_method' => 'scheduled'],
    ]);

    $response->assertCreated()
        ->assertJsonPath('message', __('message.MESSAGE.CREATE_CART_SUCCESSFULLY'))
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.total_items', 1)
        ->assertJsonPath('data.total_quantity', 2)
        ->assertJsonPath('data.normal_items_count', 1)
        ->assertJsonPath('data.fast_items_count', 0);

    $cart = Cart::where('user_id', $user->id)->first();
    expect($cart)->not->toBeNull()
        ->and($cart->status)->toBe('active')
        ->and((float) $cart->total_price)->toBe(200.0);

    $item = CartItem::where('cart_id', $cart->id)->first();
    expect((float) $item->price)->toBe(100.0)
        ->and((float) $item->total_price)->toBe(200.0)
        ->and($item->shipping_method)->toBe('SCHEDULED')
        ->and((int) $item->quantity)->toBe(2);
});

it('merges a repeated add into the same line and keeps one cart per user', function () {
    crtUser();
    $product = crtProduct();

    $this->postJson('/api/v1/cart', ['item' => ['product_id' => $product->id, 'quantity' => 1, 'shipping_method' => 'scheduled']])->assertCreated();
    $this->postJson('/api/v1/cart', ['item' => ['product_id' => $product->id, 'quantity' => 2, 'shipping_method' => 'scheduled']])->assertCreated();

    expect(Cart::count())->toBe(1)
        ->and(CartItem::count())->toBe(1)
        ->and((int) CartItem::first()->quantity)->toBe(3)
        ->and((float) Cart::first()->total_price)->toBe(300.0);
});

it('rejects a product that is not purchasable with the 422 rejection envelope', function () {
    crtUser();
    $product = crtProduct(['status' => false]);

    $response = $this->postJson('/api/v1/cart', ['item' => ['product_id' => $product->id, 'quantity' => 1, 'shipping_method' => 'scheduled']])
        ->assertStatus(422)
        ->assertJsonPath('message', __('message.ERROR.PRODUCT_NOT_PURCHASABLE'));

    // The legacy field key itself contains a dot, so read it as a literal key.
    expect($response->json('errors')['item.product_id'][0])->toBe(__('message.ERROR.PRODUCT_NOT_PURCHASABLE'));

    expect(CartItem::count())->toBe(0);
});

it('rejects fast shipping for a product that is not fast-eligible', function () {
    crtUser();
    $product = crtProduct(['is_fast_shipping_available' => false]);

    $this->postJson('/api/v1/cart', ['item' => ['product_id' => $product->id, 'quantity' => 1, 'shipping_method' => 'fast']])
        ->assertStatus(422)
        ->assertJsonPath('message', __('message.MESSAGE.FAST_SHIPPING_PRODUCT_NOT_ELIGIBLE'));
});

it('requires a variant for a variable product', function () {
    crtUser();
    $product = crtProduct(['product_type' => 'variable']);

    $this->postJson('/api/v1/cart', ['item' => ['product_id' => $product->id, 'quantity' => 1, 'shipping_method' => 'scheduled']])
        ->assertStatus(422)
        ->assertJsonPath('message', __('message.ERROR.INVALID_ITEM_DATA'));
});

it('adds a variable product through its own variant and prices from the variant', function () {
    crtUser();
    $product = crtProduct(['product_type' => 'variable']);
    $variant = ProductVariant::create(['product_id' => $product->id, 'price' => 150, 'stock_quantity' => 5]);

    $this->postJson('/api/v1/cart', [
        'item' => ['product_id' => $product->id, 'product_variant_id' => $variant->id, 'quantity' => 2, 'shipping_method' => 'scheduled'],
    ])->assertCreated();

    $item = CartItem::first();
    expect((int) $item->product_variant_id)->toBe($variant->id)
        ->and((float) $item->price)->toBe(150.0)
        ->and((float) $item->total_price)->toBe(300.0);
});

it('caps a cart line at the configured maximum quantity', function () {
    crtUser();
    $product = crtProduct();

    // 101 trips the FormRequest max rule first.
    $this->postJson('/api/v1/cart', ['item' => ['product_id' => $product->id, 'quantity' => 101, 'shipping_method' => 'scheduled']])
        ->assertStatus(422)
        ->assertJsonValidationErrors('item.quantity');

    // 60 + 60 passes validation but exceeds the service choke point.
    $this->postJson('/api/v1/cart', ['item' => ['product_id' => $product->id, 'quantity' => 60, 'shipping_method' => 'scheduled']])->assertCreated();
    $this->postJson('/api/v1/cart', ['item' => ['product_id' => $product->id, 'quantity' => 60, 'shipping_method' => 'scheduled']])
        ->assertStatus(422)
        ->assertJsonPath('message', __('message.cart.inventory.quantity_maximum', ['max' => 100]));

    expect((int) CartItem::first()->quantity)->toBe(60);
});

it('decrements a line and deletes it when the remainder drops below one', function () {
    crtUser();
    $product = crtProduct();

    $this->postJson('/api/v1/cart', ['item' => ['product_id' => $product->id, 'quantity' => 2, 'shipping_method' => 'scheduled']])->assertCreated();

    $this->putJson('/api/v1/cart/update-item', [
        'item' => ['product_id' => $product->id, 'quantity' => 1, 'shipping_method' => 'scheduled', 'operation' => 'decrement'],
    ])->assertOk()->assertJsonPath('message', __('message.MESSAGE.UPDATE_CART_SUCCESSFULLY'));

    expect((int) CartItem::first()->quantity)->toBe(1);

    $this->putJson('/api/v1/cart/update-item', [
        'item' => ['product_id' => $product->id, 'quantity' => 1, 'shipping_method' => 'scheduled', 'operation' => 'decrement'],
    ])->assertOk();

    expect(CartItem::count())->toBe(0)
        ->and((float) Cart::first()->total_price)->toBe(0.0);
});

it('keeps the existing shipping method on update when none is sent', function () {
    crtUser();
    $product = crtProduct(['is_fast_shipping_available' => true]);

    $this->postJson('/api/v1/cart', ['item' => ['product_id' => $product->id, 'quantity' => 1, 'shipping_method' => 'fast']])->assertCreated();
    expect(CartItem::first()->shipping_method)->toBe('FAST');

    $this->putJson('/api/v1/cart/update-item', ['item' => ['product_id' => $product->id, 'quantity' => 1, 'operation' => 'increment']])
        ->assertOk();

    expect(CartItem::count())->toBe(1)
        ->and(CartItem::first()->shipping_method)->toBe('FAST')
        ->and((int) CartItem::first()->quantity)->toBe(2);
});

it('lists the user carts paginated', function () {
    $user = crtUser();
    crtCart($user);
    crtCart(User::factory()->create());

    $response = $this->getJson('/api/v1/cart')->assertOk();

    $response->assertJsonPath('message', __('message.MESSAGE.FETCH_DATA_SUCCESSFULLY'))
        ->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.current_page', 1);
    expect($response->json('data.data'))->toHaveCount(1);
});

it('hides another user cart behind a 404', function () {
    $user = crtUser();
    $mine = crtCart($user);
    $foreign = crtCart(User::factory()->create());

    $this->getJson("/api/v1/cart/{$mine->id}")->assertOk();
    $this->getJson("/api/v1/cart/{$foreign->id}")->assertNotFound();
});

it('deletes one item and recalculates the cart total', function () {
    $user = crtUser();
    $product = crtProduct();
    $other = crtProduct();

    $this->postJson('/api/v1/cart', ['item' => ['product_id' => $product->id, 'quantity' => 1, 'shipping_method' => 'scheduled']])->assertCreated();
    $this->postJson('/api/v1/cart', ['item' => ['product_id' => $other->id, 'quantity' => 2, 'shipping_method' => 'scheduled']])->assertCreated();

    $item = CartItem::where('product_id', $product->id)->first();

    $this->deleteJson("/api/v1/cart/delete-item/{$item->id}")
        ->assertOk()
        ->assertJsonPath('message', __('message.MESSAGE.DELETE_CART_ITEM_SUCCESSFULLY'));

    expect(CartItem::count())->toBe(1)
        ->and((float) Cart::where('user_id', $user->id)->first()->total_price)->toBe(200.0);

    $this->deleteJson('/api/v1/cart/delete-item/999999')
        ->assertStatus(400)
        ->assertJsonPath('message', __('message.ERROR.DELETE_CART_ITEM_FAILED'));
});

it('warns before clearing a cart that has a coupon and clears it on confirm', function () {
    $user = crtUser();
    $product = crtProduct();
    $cart = crtCart($user);
    $cart->update(['coupon' => 'SAVE10']);
    $cart->items()->create(['product_id' => $product->id, 'quantity' => 1, 'price' => 100, 'total_price' => 100, 'shipping_method' => 'SCHEDULED']);

    $warning = $this->deleteJson('/api/v1/cart/delete-items')->assertOk();
    $warning->assertJsonPath('message', __('message.MESSAGE.COUPON_DELETE_CART_WARNING'))
        ->assertJsonPath('success', true);
    expect($warning->json('data'))->toBeNull();
    expect(CartItem::count())->toBe(1);

    $this->deleteJson('/api/v1/cart/delete-items', ['confirm' => true])
        ->assertOk()
        ->assertJsonPath('message', __('message.MESSAGE.DELETE_CART_SUCCESSFULLY'));

    expect(CartItem::count())->toBe(0)
        ->and(Cart::where('user_id', $user->id)->first()->coupon)->toBeNull()
        ->and((float) Cart::where('user_id', $user->id)->first()->total_price)->toBe(0.0);
});

it('returns 404 when clearing a cart that does not exist', function () {
    crtUser();

    $this->deleteJson('/api/v1/cart/delete-items')
        ->assertNotFound()
        ->assertJsonPath('message', __('message.ERROR.CART_NOT_FOUND'));
});

it('bulk-adds valid items, reports skipped products and never fails the batch on one bad line', function () {
    crtUser();
    $good = crtProduct();
    $bad = crtProduct(['status' => false]);
    $variable = crtProduct(['product_type' => 'variable']);

    $response = $this->postJson('/api/v1/cart/bulk-items', [
        'items' => [
            ['product_id' => $good->id, 'quantity' => 1, 'shipping_method' => 'scheduled'],
            ['product_id' => $bad->id, 'quantity' => 1, 'shipping_method' => 'scheduled'],
            ['product_id' => $variable->id, 'quantity' => 1, 'shipping_method' => 'scheduled'],
        ],
    ]);

    $response->assertCreated()
        ->assertJsonPath('message', __('message.MESSAGE.CREATE_CART_SUCCESSFULLY'));

    expect($response->json('data.skipped_product_ids'))->toBe([$bad->id]);
    expect($response->json('data.failed_items'))->toHaveCount(1)
        ->and($response->json('data.failed_items.0.product_id'))->toBe($variable->id);
    expect(CartItem::count())->toBe(1)
        ->and($response->json('data.cart.total_items'))->toBe(1);
});

it('flags an eligible promotion on the cart and none when no promotion applies', function () {
    crtUser();
    $product = crtProduct(['price' => 100]);

    $this->postJson('/api/v1/cart', ['item' => ['product_id' => $product->id, 'quantity' => 2, 'shipping_method' => 'scheduled']])
        ->assertCreated()
        ->assertJsonPath('data.has_eligible_promotion', false);

    Promotion::create([
        'name' => ['en' => 'Ten off', 'ar' => 'خصم'],
        'type' => 'price',
        'type_amount' => 'percentage',
        'value' => 10,
        'minimum_order_amount' => 0,
        'apply_to' => 'all_products',
        'status' => true,
    ]);

    $this->getJson('/api/v1/cart')->assertOk()
        ->assertJsonPath('data.data.0.has_eligible_promotion', true);
});

it('throttles cart routes at twenty requests per minute per user when limiting is enabled', function () {
    // Rate limiting is off by default (legacy BypassThrottle); enable it to prove the limiter is wired.
    config(['app.disable_rate_limiting' => false]);
    crtUser();

    for ($i = 0; $i < 20; $i++) {
        $this->getJson('/api/v1/cart')->assertOk();
    }

    $this->getJson('/api/v1/cart')->assertStatus(429);
});
