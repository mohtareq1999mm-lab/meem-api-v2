<?php

// B8i2d: promotion pricing — legacy app/Services/General/PromotionService.php (363) applySelectedPromotion
// + clearPromotionFromCart + usage counters + gift guards, PromotionEngine/PromotionApplicator.php (142),
// and OrderService::calculateCheckoutTotals().

use App\Enums\ItemType;
use App\Enums\PromotionMountType;
use App\Enums\ShippingMethod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Marketing\Models\Coupon;
use Modules\Marketing\Models\Promotion;
use Modules\Marketing\Services\PromotionService;
use Modules\Order\Models\Cart;
use Modules\Order\Models\CartItem;
use Modules\Order\Services\OrderService;
use Modules\Product\Models\Product;
use Modules\Product\Models\ProductVariant;
use Modules\Users\Models\User;

uses(RefreshDatabase::class);

function pappProduct(array $overrides = []): Product
{
    static $n = 0;
    $n++;

    return Product::create(array_merge([
        'name' => ['en' => "Promo product {$n}", 'ar' => "منتج {$n}"],
        'slug' => "papp-product-{$n}",
        'description' => ['en' => 'd', 'ar' => 'و'],
        'price' => 100,
        'quantity' => 10,
        'stock_quantity' => 10,
        'reserved_quantity' => 0,
        'status' => true,
        'product_type' => 'simple',
        'item_type' => ItemType::PHYSICAL,
    ], $overrides));
}

function pappUser(): User
{
    static $n = 0;
    $n++;

    return User::factory()->create(['type' => 'customer', 'email' => "papp{$n}@example.test"]);
}

function pappCart(User $user, array $lines, ?string $coupon = null): Cart
{
    $cart = Cart::create([
        'user_id' => $user->id,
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

function pappPromotion(array $overrides = []): Promotion
{
    static $n = 0;
    $n++;

    return Promotion::create(array_merge([
        'name' => ['en' => "Promo {$n}", 'ar' => "عرض {$n}"],
        'type' => 'price',
        'type_amount' => PromotionMountType::PERCENTAGE,
        'value' => 10,
        'minimum_order_amount' => 0,
        'apply_to' => 'all_products',
        'status' => true,
    ], $overrides));
}

it('mirrors the cart subtotal when no promotion or coupon is selected', function () {
    $user = pappUser();
    $product = pappProduct();
    $cart = pappCart($user, [['product_id' => $product->id, 'quantity' => 2, 'price' => 100, 'total_price' => 200]]);

    $totals = app(OrderService::class)->calculateCheckoutTotals($cart->fresh(), null, null, ShippingMethod::SCHEDULED);

    expect($totals->subtotal)->toBe(200.0)
        ->and($totals->promotionDiscount)->toBe(0.0)
        ->and($totals->couponDiscount)->toBe(0.0)
        ->and($totals->finalTotal)->toBe(200.0)
        ->and($totals->promotion)->toBeNull();
});

it('applies a percentage promotion to the cart lines and reports it', function () {
    $user = pappUser();
    $product = pappProduct();
    $cart = pappCart($user, [['product_id' => $product->id, 'quantity' => 2, 'price' => 100, 'total_price' => 200]]);
    $promotion = pappPromotion(['value' => 10]);

    $totals = app(OrderService::class)->calculateCheckoutTotals($cart->fresh(), $promotion->id, null, ShippingMethod::SCHEDULED);

    expect($totals->promotionDiscount)->toBe(20.0)
        ->and($totals->finalTotal)->toBe(180.0)
        ->and($totals->subtotal)->toBe(200.0)
        ->and($totals->promotion['id'])->toBe($promotion->id)
        ->and((float) $cart->fresh()->items->first()->total_price)->toBe(180.0)
        ->and((float) $cart->fresh()->items->first()->discount_amount)->toBe(20.0);
});

it('applies the coupon after the promotion', function () {
    $user = pappUser();
    $product = pappProduct();
    $cart = pappCart($user, [['product_id' => $product->id, 'quantity' => 2, 'price' => 100, 'total_price' => 200]], 'TAKE10');
    $promotion = pappPromotion(['value' => 10]);

    Coupon::create([
        'name' => ['en' => 'Take 10', 'ar' => 'خصم 10'],
        'code' => 'TAKE10',
        'discount' => 10,
        'discount_type' => 'fixed_rate',
        'status' => true,
        'start_date' => now()->subDay(),
        'end_date' => now()->addMonth(),
    ]);

    $totals = app(OrderService::class)->calculateCheckoutTotals($cart->fresh(), $promotion->id, null, ShippingMethod::SCHEDULED);

    expect($totals->promotionDiscount)->toBe(20.0)
        ->and($totals->couponDiscount)->toBe(10.0)
        ->and($totals->finalTotal)->toBe(170.0)
        ->and($totals->coupon)->toBe('TAKE10')
        ->and($totals->couponDiscountType)->toBe('fixed_rate');
});

it('purges legacy gift rows before pricing the cart', function () {
    $user = pappUser();
    $product = pappProduct();
    $gift = pappProduct();
    $cart = pappCart($user, [
        ['product_id' => $product->id],
        ['product_id' => $gift->id, 'is_gift' => true, 'price' => 0, 'total_price' => 0],
    ]);

    app(PromotionService::class)->applySelectedPromotion($cart->fresh(), null);

    expect($cart->fresh()->items)->toHaveCount(1)
        ->and($cart->fresh()->items->first()->is_gift)->toBeFalse();
});

it('describes a gift promotion as an order-line descriptor without touching the cart', function () {
    $user = pappUser();
    $product = pappProduct();
    $gift = pappProduct(['stock_quantity' => 5]);
    $cart = pappCart($user, [['product_id' => $product->id]]);

    $promotion = pappPromotion([
        'type' => 'price',
        'type_amount' => PromotionMountType::GIFT,
        'value' => 0,
    ]);
    $promotion->giftProducts()->attach($gift->id, ['quantity' => 2, 'product_variant_id' => null]);

    $totals = app(PromotionService::class)->applySelectedPromotion($cart->fresh(), $promotion->id);

    expect($totals->giftItems)->toHaveCount(1)
        ->and($totals->giftItems[0]['product_id'])->toBe($gift->id)
        ->and($totals->giftItems[0]['quantity'])->toBe(2)
        ->and($totals->giftItems[0]['promotion_id'])->toBe($promotion->id)
        ->and($totals->finalTotal)->toBe(100.0)
        ->and($cart->fresh()->items)->toHaveCount(1);
});

it('clears the promotion from the cart and restores line totals', function () {
    $user = pappUser();
    $product = pappProduct();
    $cart = pappCart($user, [['product_id' => $product->id, 'quantity' => 2, 'price' => 100, 'total_price' => 200]]);
    $promotion = pappPromotion(['value' => 10]);

    app(PromotionService::class)->applySelectedPromotion($cart->fresh(), $promotion->id);
    expect((float) $cart->fresh()->items->first()->total_price)->toBe(180.0);

    $totals = app(PromotionService::class)->clearPromotionFromCart($cart->fresh());

    expect($totals->promotionDiscount)->toBe(0.0)
        ->and($totals->finalTotal)->toBe(200.0)
        ->and((float) $cart->fresh()->items->first()->total_price)->toBe(200.0)
        ->and($cart->fresh()->items->first()->promotion_id)->toBeNull()
        ->and((float) $cart->fresh()->items->first()->discount_amount)->toBe(0.0);
});

it('counts promotion usage under the limiter', function () {
    $promotion = pappPromotion(['limiter' => 1, 'usage' => 0]);
    $service = app(PromotionService::class);

    expect($service->incrementUsage($promotion->id))->toBeTrue()
        ->and((int) $promotion->fresh()->usage)->toBe(1)
        ->and($service->incrementUsage($promotion->id))->toBeFalse()
        ->and((int) $promotion->fresh()->usage)->toBe(1);

    $service->decrementUsage($promotion->id);
    $service->decrementUsage($promotion->id);

    expect((int) $promotion->fresh()->usage)->toBe(0);
});

it('fails the gift guard only when the promised gift is short', function () {
    $service = app(PromotionService::class);
    $available = pappProduct(['stock_quantity' => 5, 'reserved_quantity' => 0]);
    $short = pappProduct(['stock_quantity' => 1, 'reserved_quantity' => 1]);

    $service->throwIfGiftUnavailable([['product_id' => $available->id, 'quantity' => 2]]);
    expect(true)->toBeTrue();

    expect(fn () => $service->throwIfGiftUnavailable([['product_id' => $short->id, 'quantity' => 1]]))
        ->toThrow(InvalidArgumentException::class, __('message.ERROR.PROMOTION_GIFT_UNAVAILABLE'));
});

it('checks the pinned variant stock of a gift', function () {
    $service = app(PromotionService::class);
    $product = pappProduct();
    $variant = ProductVariant::create([
        'product_id' => $product->id,
        'price' => 100,
        'stock_quantity' => 3,
        'reserved_quantity' => 3,
    ]);

    expect(fn () => $service->throwIfGiftUnavailable([[
        'product_id' => $product->id,
        'product_variant_id' => $variant->id,
        'quantity' => 1,
    ]]))->toThrow(InvalidArgumentException::class, __('message.ERROR.PROMOTION_GIFT_UNAVAILABLE'));
});
