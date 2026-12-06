<?php

// B8i3c: checkout price preview — legacy app/Services/General/OrderService.php calcInvoicePrice() (lines 178-232).

use App\Enums\ItemType;
use App\Enums\ShippingMethod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Modules\Geo\Models\Country;
use Modules\Geo\Models\Governorate;
use Modules\Marketing\Models\Coupon;
use Modules\Marketing\Models\CouponUsage;
use Modules\Marketing\Models\Promotion;
use Modules\Order\Models\Cart;
use Modules\Order\Models\CartItem;
use Modules\Order\Services\OrderService;
use Modules\Product\Models\Product;
use Modules\Shipping\Models\ShippingPrice;
use Modules\Users\Models\User;

uses(RefreshDatabase::class);

function cipUser(): User
{
    static $n = 0;
    $n++;

    return User::factory()->create(['type' => 'customer', 'email' => "cip{$n}@example.test"]);
}

function cipProduct(array $overrides = []): Product
{
    static $n = 0;
    $n++;

    return Product::create(array_merge([
        'name' => ['en' => "Preview product {$n}", 'ar' => "منتج {$n}"],
        'slug' => "cip-product-{$n}",
        'description' => ['en' => 'd', 'ar' => 'و'],
        'price' => 100,
        'quantity' => 10,
        'stock_quantity' => 10,
        'status' => true,
        'product_type' => 'simple',
        'item_type' => ItemType::PHYSICAL,
    ], $overrides));
}

function cipCart(User $user, array $lines, ?string $coupon = null): Cart
{
    $cart = Cart::create(['user_id' => $user->id, 'status' => 'active', 'total_price' => 0, 'coupon' => $coupon]);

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

function cipGovernorate(float $price = 20.0, ?float $freeOver = null): Governorate
{
    static $countryId = null;
    $countryId ??= Country::create(['name' => ['en' => 'Egypt', 'ar' => 'مصر'], 'phone_code' => '+20', 'status' => true])->id;
    static $n = 0;
    $n++;

    $governorate = Governorate::create([
        'country_id' => $countryId,
        'name' => ['en' => "Area {$n}", 'ar' => "منطقة {$n}"],
        'status' => true,
    ]);

    ShippingPrice::create([
        'governorate_id' => $governorate->id,
        'price' => $price,
        'estimated_days' => 2,
        'free_shipping_over' => $freeOver,
        'status' => true,
    ]);

    return $governorate;
}

function cipRequest(User $user, array $payload = []): Request
{
    $request = Request::create('/test', 'POST', $payload);
    $request->setUserResolver(fn () => $user);

    return $request;
}

it('previews the invoice total including the shipping quote', function () {
    $user = cipUser();
    $this->actingAs($user);
    cipCart($user, [['product_id' => cipProduct()->id, 'quantity' => 2, 'price' => 100, 'total_price' => 200]]);
    $governorate = cipGovernorate(20.0);

    $total = app(OrderService::class)->calcInvoicePrice(cipRequest($user, ['governorate_id' => $governorate->id]));

    expect($total)->toBe(220.0)
        ->and((float) Cart::query()->where('user_id', $user->id)->first()->total_price)->toBe(220.0);
});

it('previews without shipping when no governorate is chosen', function () {
    $user = cipUser();
    $this->actingAs($user);
    cipCart($user, [['product_id' => cipProduct()->id]]);

    expect(app(OrderService::class)->calcInvoicePrice(cipRequest($user)))->toBe(100.0);
});

it('applies the selected promotion in the preview', function () {
    $user = cipUser();
    $this->actingAs($user);
    cipCart($user, [['product_id' => cipProduct()->id, 'quantity' => 2, 'price' => 100, 'total_price' => 200]]);

    $promotion = Promotion::create([
        'name' => ['en' => 'Ten off', 'ar' => 'خصم'],
        'type' => 'price',
        'type_amount' => 'percentage',
        'value' => 10,
        'minimum_order_amount' => 0,
        'apply_to' => 'all_products',
        'status' => true,
    ]);

    $total = app(OrderService::class)->calcInvoicePrice(cipRequest($user, ['selected_promotion_id' => $promotion->id]));

    expect($total)->toBe(180.0);
});

it('drops an unusable coupon and previews without its discount', function () {
    $user = cipUser();
    $this->actingAs($user);
    $coupon = Coupon::create([
        'name' => ['en' => 'Used', 'ar' => 'مستخدم'],
        'code' => 'USED10',
        'discount' => 10,
        'discount_type' => 'fixed_rate',
        'status' => true,
        'start_date' => now()->subDay(),
        'end_date' => now()->addMonth(),
    ]);
    cipCart($user, [['product_id' => cipProduct()->id]], 'USED10');
    CouponUsage::create(['coupon_id' => $coupon->id, 'user_id' => $user->id, 'used_at' => now()]);

    $total = app(OrderService::class)->calcInvoicePrice(cipRequest($user));

    expect($total)->toBe(100.0)
        ->and(Cart::query()->where('user_id', $user->id)->first()->coupon)->toBeNull();
});

it('keeps a valid coupon and previews its discount', function () {
    $user = cipUser();
    $this->actingAs($user);
    Coupon::create([
        'name' => ['en' => 'Ten off', 'ar' => 'خصم'],
        'code' => 'TAKE10',
        'discount' => 10,
        'discount_type' => 'fixed_rate',
        'status' => true,
        'start_date' => now()->subDay(),
        'end_date' => now()->addMonth(),
    ]);
    cipCart($user, [['product_id' => cipProduct()->id]], 'TAKE10');

    $total = app(OrderService::class)->calcInvoicePrice(cipRequest($user));

    expect($total)->toBe(90.0)
        ->and(Cart::query()->where('user_id', $user->id)->first()->coupon)->toBe('TAKE10');
});

it('fails the preview when the user has no active cart', function () {
    $user = cipUser();
    $this->actingAs($user);

    expect(fn () => app(OrderService::class)->calcInvoicePrice(cipRequest($user)))
        ->toThrow(InvalidArgumentException::class, __('checkout.cart_not_found'));
});

it('fails the preview for an empty cart', function () {
    $user = cipUser();
    $this->actingAs($user);
    cipCart($user, []);

    expect(fn () => app(OrderService::class)->calcInvoicePrice(cipRequest($user)))
        ->toThrow(InvalidArgumentException::class, __('checkout.cart_empty'));
});
