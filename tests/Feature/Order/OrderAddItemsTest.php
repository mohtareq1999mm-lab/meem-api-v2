<?php

// B8i4c: the canonical order creation door — legacy app/Services/General/OrderService.php
// addItemsInOrder() (lines 200-506).

use App\Enums\ItemType;
use App\Enums\ShippingMethod;
use App\Models\GuestIdentity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Modules\Geo\Models\Country;
use Modules\Geo\Models\Governorate;
use Modules\Marketing\Models\Coupon;
use Modules\Order\Exceptions\CartEmptyException;
use Modules\Order\Models\Cart;
use Modules\Order\Models\CartItem;
use Modules\Order\Models\Order;
use Modules\Order\Services\OrderService;
use Modules\Product\Models\Product;
use Modules\Shipping\Models\ShippingPrice;
use Modules\Users\Models\User;

uses(RefreshDatabase::class);

function ordiUser(): User
{
    static $n = 0;
    $n++;

    return User::factory()->create(['type' => 'customer', 'email' => "ordi{$n}@example.test"]);
}

function ordiProduct(int $stock = 10, float $price = 100): Product
{
    static $n = 0;
    $n++;

    return Product::create([
        'name' => ['en' => "Door product {$n}", 'ar' => "منتج {$n}"],
        'slug' => "ordi-product-{$n}",
        'description' => ['en' => 'd', 'ar' => 'و'],
        'price' => $price,
        'quantity' => $stock,
        'stock_quantity' => $stock,
        'reserved_quantity' => 0,
        'sold_quantity' => 0,
        'in_stock' => true,
        'status' => true,
        'product_type' => 'simple',
        'item_type' => ItemType::PHYSICAL,
    ]);
}

function ordiCart(?User $user, array $lines, ?string $coupon = null, ?int $guestId = null): Cart
{
    $cart = Cart::create([
        'user_id' => $user?->id,
        'guest_id' => $guestId,
        'status' => 'active',
        'total_price' => 0,
        'coupon' => $coupon,
    ]);

    foreach ($lines as $line) {
        CartItem::create(array_merge([
            'cart_id' => $cart->id,
            'quantity' => 1,
            'price' => 100,
            'total_price' => 100,
            'shipping_method' => ShippingMethod::SCHEDULED,
        ], $line));
    }

    return $cart->fresh();
}

function ordiGovernorate(float $price = 20.0): Governorate
{
    // Per call: RefreshDatabase rolls the country back with its test, so a static id would be stale.
    $countryId = Country::create(['name' => ['en' => 'Egypt', 'ar' => 'مصر'], 'phone_code' => '+20', 'status' => true])->id;
    static $n = 0;
    $n++;

    $governorate = Governorate::create([
        'country_id' => $countryId,
        'name' => ['en' => "Door area {$n}", 'ar' => "منطقة {$n}"],
        'status' => true,
    ]);

    ShippingPrice::create([
        'governorate_id' => $governorate->id,
        'price' => $price,
        'estimated_days' => 2,
        'status' => true,
    ]);

    return $governorate;
}

function ordiRequest(?User $user, array $payload = []): Request
{
    $request = Request::create('/test', 'POST', $payload);
    $request->setUserResolver(fn () => $user);

    return $request;
}

function ordiRefill(User $user, Product $product, int $quantity = 1): void
{
    $cart = Cart::query()->where('user_id', $user->id)->firstOrFail();

    CartItem::create([
        'cart_id' => $cart->id,
        'product_id' => $product->id,
        'quantity' => $quantity,
        'price' => 100,
        'total_price' => 100 * $quantity,
        'shipping_method' => ShippingMethod::SCHEDULED,
    ]);
}

function ordiGuestId(): int
{
    return GuestIdentity::create([
        'token_hash' => bin2hex(random_bytes(32)),
        'expires_at' => now()->addDay(),
    ])->id;
}

function ordiService(): OrderService
{
    return app(OrderService::class);
}

it('creates the order from the active cart and reserves its stock', function () {
    $user = ordiUser();
    $this->actingAs($user);
    $product = ordiProduct();
    ordiCart($user, [['product_id' => $product->id, 'quantity' => 2, 'price' => 100, 'total_price' => 200]]);
    $governorate = ordiGovernorate(20.0);

    $order = ordiService()->addItemsInOrder(ordiRequest($user, [
        'name' => 'Mohammed',
        'user_phone' => '+201151410813',
        'governorate_id' => $governorate->id,
        'payment_method' => 'card',
    ]));

    expect($order)->toBeInstanceOf(Order::class)
        ->and($order->status)->toBe('pending')
        ->and((int) $order->user_id)->toBe($user->id)
        ->and($order->orderItems()->count())->toBe(1)
        ->and($order->fresh()->inventory_state)->toBe(Order::INVENTORY_STATE_ACTIVE)
        ->and((float) $order->total_price)->toBe(220.0)
        ->and((int) $product->fresh()->reserved_quantity)->toBe(2)
        ->and(CartItem::query()->where('cart_id', Cart::query()->where('user_id', $user->id)->first()->id)->count())->toBe(0);
});

it('commits COD stock at creation', function () {
    $user = ordiUser();
    $this->actingAs($user);
    $product = ordiProduct();
    ordiCart($user, [['product_id' => $product->id, 'quantity' => 3]]);

    $order = ordiService()->addItemsInOrder(ordiRequest($user, [
        'name' => 'Mohammed',
        'user_phone' => '+201151410813',
        'payment_method' => 'cod',
    ]));

    $product->refresh();

    expect($order->fresh()->inventory_state)->toBe(Order::INVENTORY_STATE_COMMITTED)
        ->and((int) $product->stock_quantity)->toBe(7)
        ->and((int) $product->reserved_quantity)->toBe(0)
        ->and((int) $product->sold_quantity)->toBe(3);
});

it('commits cashier stock at creation', function () {
    $user = ordiUser();
    $this->actingAs($user);
    $product = ordiProduct();
    ordiCart($user, [['product_id' => $product->id, 'quantity' => 2]]);

    $order = ordiService()->addItemsInOrder(ordiRequest($user, [
        'name' => 'Mohammed',
        'user_phone' => '+201151410813',
        'payment_method' => 'pay_at_cashier',
    ]));

    expect($order->fresh()->inventory_state)->toBe(Order::INVENTORY_STATE_COMMITTED)
        ->and((int) $product->fresh()->sold_quantity)->toBe(2);
});

it('reuses the pending order on a retry instead of creating a second one', function () {
    $user = ordiUser();
    $this->actingAs($user);
    $product = ordiProduct();
    ordiCart($user, [['product_id' => $product->id, 'quantity' => 1]]);

    $first = ordiService()->addItemsInOrder(ordiRequest($user, [
        'name' => 'Mohammed',
        'user_phone' => '+201151410813',
        'payment_method' => 'card',
    ]));

    // The checked-out slice left the cart; the retry starts from a refilled cart.
    ordiRefill($user, $product);

    $second = ordiService()->addItemsInOrder(ordiRequest($user, [
        'name' => 'Mohammed',
        'user_phone' => '+201151410813',
        'payment_method' => 'card',
    ]));

    expect($second->id)->toBe($first->id)
        ->and(Order::query()->where('user_id', $user->id)->count())->toBe(1);
});

it('supersedes a committed pending order and creates a fresh one', function () {
    $user = ordiUser();
    $this->actingAs($user);
    $product = ordiProduct();
    ordiCart($user, [['product_id' => $product->id, 'quantity' => 2]]);

    $first = ordiService()->addItemsInOrder(ordiRequest($user, [
        'name' => 'Mohammed',
        'user_phone' => '+201151410813',
        'payment_method' => 'cod',
    ]));

    ordiRefill($user, $product, 2);

    $second = ordiService()->addItemsInOrder(ordiRequest($user, [
        'name' => 'Mohammed',
        'user_phone' => '+201151410813',
        'payment_method' => 'cod',
    ]));

    $first->refresh();

    expect($second->id)->not->toBe($first->id)
        ->and($first->status)->toBe('cancelled')
        ->and($first->inventory_state)->toBe(Order::INVENTORY_STATE_RESTORED)
        ->and($second->fresh()->inventory_state)->toBe(Order::INVENTORY_STATE_COMMITTED)
        ->and((int) $product->fresh()->sold_quantity)->toBe(2);
});

it('refuses an empty cart', function () {
    $user = ordiUser();
    $this->actingAs($user);
    ordiCart($user, []);

    expect(fn () => ordiService()->addItemsInOrder(ordiRequest($user, ['payment_method' => 'card'])))
        ->toThrow(CartEmptyException::class);
});

it('refuses a shipping-type conflict on a pending-order retry', function () {
    $user = ordiUser();
    $this->actingAs($user);
    $product = ordiProduct();
    ordiCart($user, [['product_id' => $product->id, 'quantity' => 1]]);

    ordiService()->addItemsInOrder(ordiRequest($user, [
        'name' => 'Mohammed',
        'user_phone' => '+201151410813',
        'payment_method' => 'card',
    ]));

    ordiRefill($user, $product);

    expect(fn () => ordiService()->addItemsInOrder(ordiRequest($user, [
        'name' => 'Mohammed',
        'user_phone' => '+201151410813',
        'payment_method' => 'card',
        'shipping_type' => 'international',
    ])))->toThrow(InvalidArgumentException::class, __('checkout.pending_order_shipping_type_conflict'));
});

it('links a guest order to the guest identity without a user', function () {
    $guestId = ordiGuestId();
    $product = ordiProduct();
    $cart = ordiCart(null, [['product_id' => $product->id, 'quantity' => 1]], null, $guestId);

    $order = ordiService()->addItemsInOrder(ordiRequest(null, [
        'name' => 'Guest',
        'user_phone' => '+201151410813',
        'payment_method' => 'card',
    ]), $cart, $guestId);

    expect($order)->toBeInstanceOf(Order::class)
        ->and($order->user_id)->toBeNull()
        ->and((int) $order->guest_id)->toBe($guestId);
});

it('refuses a guest checkout whose cart is not the verified guest cart', function () {
    $product = ordiProduct();
    $cart = ordiCart(null, [['product_id' => $product->id]], null, ordiGuestId());

    expect(fn () => ordiService()->addItemsInOrder(ordiRequest(null, ['payment_method' => 'card']), $cart, ordiGuestId()))
        ->toThrow(InvalidArgumentException::class, __('guest_checkout.cart_not_found'));
});

it('zeroes the shipping for a free-shipping coupon', function () {
    $user = ordiUser();
    $this->actingAs($user);
    $product = ordiProduct();
    $coupon = Coupon::create([
        'name' => ['en' => 'Free shipping', 'ar' => 'شحن مجاني'],
        'code' => 'ORDI-FREESHIP',
        'discount_type' => 'free_shipping',
        'discount' => 0,
        'start_date' => now()->subDay(),
        'end_date' => now()->addMonth(),
        'status' => true,
    ]);
    ordiCart($user, [['product_id' => $product->id, 'quantity' => 1]], $coupon->code);
    $governorate = ordiGovernorate(20.0);

    $order = ordiService()->addItemsInOrder(ordiRequest($user, [
        'name' => 'Mohammed',
        'user_phone' => '+201151410813',
        'governorate_id' => $governorate->id,
        'payment_method' => 'card',
    ]));

    expect((float) $order->shipping_price)->toBe(0.0)
        ->and((float) $order->total_price)->toBe(100.0);
});
