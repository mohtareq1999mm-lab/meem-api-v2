<?php

// B8i2c: the authoritative checkout tax point and its neighbours — legacy
// app/Services/General/OrderService.php (918): withTaxes(), calculatePriceByCoupon(),
// refreshCartItemPrices(), getCartUser(), eligiblePromotionsForUser(), the shipping delegates,
// assertCartProductsActive() and the flow-aware status targets.

use App\DTOs\CheckoutTotals;
use App\Enums\ItemType;
use App\Enums\ShippingMethod;
use App\Models\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Marketing\Models\Coupon;
use Modules\Order\Models\Cart;
use Modules\Order\Models\CartItem;
use Modules\Order\Models\Order;
use Modules\Order\Models\OrderFlow;
use Modules\Order\Models\OrderStatus;
use Modules\Order\Services\OrderService;
use Modules\Product\Models\Product;
use Modules\Users\Models\User;

uses(RefreshDatabase::class);

function ordsService(): OrderService
{
    return app(OrderService::class);
}

function ordsUser(): User
{
    static $n = 0;
    $n++;

    return User::factory()->create(['type' => 'customer', 'email' => "ords{$n}@example.test"]);
}

function ordsProduct(array $overrides = []): Product
{
    static $n = 0;
    $n++;

    return Product::create(array_merge([
        'name' => ['en' => "Totals product {$n}", 'ar' => "منتج {$n}"],
        'slug' => "ords-product-{$n}",
        'description' => ['en' => 'd', 'ar' => 'و'],
        'price' => 100,
        'quantity' => 10,
        'status' => true,
        'product_type' => 'simple',
        'item_type' => ItemType::PHYSICAL,
    ], $overrides));
}

function ordsCart(User $user, array $lines, ?string $coupon = null): Cart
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

function ordsTotals(float $finalTotal, float $couponDiscount = 0.0): CheckoutTotals
{
    return new CheckoutTotals(
        subtotal: $finalTotal + $couponDiscount,
        promotionDiscount: 0.0,
        couponDiscount: $couponDiscount,
        finalTotal: $finalTotal,
    );
}

function ordsOrderTax(bool $enabled, ?float $rate): Settings
{
    return Settings::create([
        'options' => [],
        'order_tax_enabled' => $enabled,
        'order_tax_rate' => $rate,
    ]);
}

it('allocates the coupon across lines and taxes each line at its product rate', function () {
    ordsOrderTax(true, 2.5);
    $user = ordsUser();
    $taxed = ordsProduct(['tax_enabled' => true, 'tax_rate' => 14.0]);
    $low = ordsProduct(['tax_enabled' => true, 'tax_rate' => 5.0]);
    $cart = ordsCart($user, [
        ['product_id' => $taxed->id, 'price' => 100, 'total_price' => 100],
        ['product_id' => $low->id, 'price' => 100, 'total_price' => 100],
    ]);

    $totals = ordsService()->withTaxes(ordsTotals(160.0, 40.0), $cart, 20.0);

    expect($totals->tax)->not->toBeNull()
        ->and($totals->tax->productTaxableAmount)->toBe(160.0)
        ->and($totals->productTaxAmount())->toBe(15.2)
        ->and($totals->tax->orderTaxableAmount)->toBe(160.0)
        ->and((float) $totals->tax->orderTaxRate)->toBe(2.5)
        ->and($totals->orderTaxAmount())->toBe(4.0)
        ->and($totals->finalTotal)->toBe(160.0);

    $lineTaxes = $totals->tax->lineTaxes;
    expect($lineTaxes)->toHaveCount(2);

    $taxedLine = $lineTaxes[$cart->items->firstWhere('product_id', $taxed->id)->id];
    $lowLine = $lineTaxes[$cart->items->firstWhere('product_id', $low->id)->id];

    expect($taxedLine['taxable'])->toBe(80.0)
        ->and($taxedLine['rate'])->toBe(14.0)
        ->and($taxedLine['amount'])->toBe(11.2)
        ->and($lowLine['taxable'])->toBe(80.0)
        ->and($lowLine['amount'])->toBe(4.0);
});

it('leaves totals untouched when the cart only holds gift lines', function () {
    $user = ordsUser();
    $gift = ordsProduct();
    $cart = ordsCart($user, [['product_id' => $gift->id, 'is_gift' => true, 'price' => 0, 'total_price' => 0]]);

    $totals = ordsService()->withTaxes(ordsTotals(100.0), $cart, 20.0);

    expect($totals->tax)->toBeNull()
        ->and($totals->finalTotal)->toBe(100.0);
});

it('reports no order tax when the setting is off', function () {
    ordsOrderTax(false, null);
    $user = ordsUser();
    $product = ordsProduct(['tax_enabled' => true, 'tax_rate' => 14.0]);
    $cart = ordsCart($user, [['product_id' => $product->id]]);

    $totals = ordsService()->withTaxes(ordsTotals(100.0), $cart);

    expect($totals->productTaxAmount())->toBe(14.0)
        ->and($totals->orderTaxAmount())->toBe(0.0)
        ->and($totals->tax->orderTaxRate)->toBeNull();
});

it('prices the coupon by its type through the canonical calculator', function () {
    $user = ordsUser();
    $product = ordsProduct();
    $cart = ordsCart($user, [['product_id' => $product->id]], 'SAVE20');
    $service = ordsService();
    $method = new ReflectionMethod($service, 'calculatePriceByCoupon');
    $method->setAccessible(true);

    Coupon::create([
        'name' => ['en' => 'Save 20', 'ar' => 'خصم 20'],
        'code' => 'SAVE20',
        'discount' => 20,
        'discount_type' => 'fixed_rate',
        'status' => true,
        'start_date' => now()->subDay(),
        'end_date' => now()->addMonth(),
    ]);

    $fixed = $method->invoke($service, $cart->fresh(), 100.0);
    expect($fixed['finalPrice'])->toBe(80.0)
        ->and($fixed['discountAmount'])->toBe(20.0)
        ->and($fixed['discountType'])->toBe('fixed_rate')
        ->and($fixed['freeShipping'])->toBeFalse();

    Coupon::create([
        'name' => ['en' => 'Free shipping', 'ar' => 'شحن مجاني'],
        'code' => 'SHIPFREE',
        'discount' => 0,
        'discount_type' => 'free_shipping',
        'status' => true,
        'start_date' => now()->subDay(),
        'end_date' => now()->addMonth(),
    ]);
    $cart->update(['coupon' => 'SHIPFREE']);
    $shipping = $method->invoke($service, $cart->fresh(), 100.0);
    expect($shipping['freeShipping'])->toBeTrue()
        ->and($shipping['finalPrice'])->toBe(100.0);

    $cart->update(['coupon' => null]);
    $none = $method->invoke($service, $cart->fresh(), 100.0);
    expect($none['finalPrice'])->toBe(100.0)
        ->and($none['discountType'])->toBeNull();
});

it('refreshes line prices to the current product price and skips gift rows', function () {
    $user = ordsUser();
    $product = ordsProduct(['price' => 150]);
    $gift = ordsProduct();
    $cart = ordsCart($user, [
        ['product_id' => $product->id, 'price' => 100, 'total_price' => 100],
        ['product_id' => $gift->id, 'is_gift' => true, 'price' => 0, 'total_price' => 0],
    ]);
    $service = ordsService();
    $method = new ReflectionMethod($service, 'refreshCartItemPrices');
    $method->setAccessible(true);

    $method->invoke($service, $cart->fresh());

    $lines = $cart->fresh()->items;
    expect((float) $lines->firstWhere('product_id', $product->id)->price)->toBe(150.0)
        ->and((float) $lines->firstWhere('product_id', $gift->id)->price)->toBe(0.0);
});

it('blocks checkout for inactive products and unresolved lines', function () {
    $user = ordsUser();
    $inactive = ordsProduct(['status' => false]);
    $cart = ordsCart($user, [['product_id' => $inactive->id]]);
    $service = ordsService();
    $method = new ReflectionMethod($service, 'assertCartProductsActive');
    $method->setAccessible(true);

    expect(fn () => $method->invoke($service, $cart->fresh()))
        ->toThrow(InvalidArgumentException::class, __('checkout.fast_shipping_items_ineligible'));

    $emptyLineCart = ordsCart(ordsUser(), [['product_id' => null]]);
    expect(fn () => $method->invoke($service, $emptyLineCart->fresh()))
        ->toThrow(InvalidArgumentException::class, __('checkout.fast_shipping_items_ineligible'));

    $active = ordsProduct();
    $okCart = ordsCart(ordsUser(), [['product_id' => $active->id]]);
    $method->invoke($service, $okCart->fresh());
    expect(true)->toBeTrue();
});

it('returns eligible promotions only for a cart with items', function () {
    $user = ordsUser();
    $this->actingAs($user);

    expect(ordsService()->eligiblePromotionsForUser())->toBeNull();

    ordsCart($user, [['product_id' => ordsProduct()->id]]);
    expect(ordsService()->eligiblePromotionsForUser())->toBeArray();
});

it('offers the flow successor plus the supervised exits for a flowed order', function () {
    $user = ordsUser();
    $order = Order::create([
        'user_id' => $user->id,
        'name' => 'Mohammed',
        'user_phone' => '+201151410813',
        'status' => 'pending',
        'price' => 100,
        'total_price' => 100,
        'shipping_type' => 'local',
    ]);

    $flow = OrderFlow::query()->where('shipping_type', 'local')->first();
    expect($flow)->not->toBeNull();

    $first = OrderStatus::query()->where('code', 'pending')->first();
    $order->forceFill(['flow_id' => $flow->id, 'current_status_id' => $first->id])->save();

    $targets = ordsService()->getFlowAwareStatusTargets($order->fresh());

    expect($targets)->toContain('cancelled')
        ->and($targets)->not->toContain('pending');
});

it('delegates the shipping quote helpers to the quote authority', function () {
    $service = ordsService();

    expect($service->resolveFreeShippingByThreshold(100.0, 100.0, 25.0))->toBe(25.0)
        ->and($service->resolveFreeShippingByThreshold(101.0, 100.0, 25.0))->toBe(0.0)
        ->and($service->resolveFreeShippingByCoupon('free_shipping', 25.0))->toBe(0.0)
        ->and($service->resolveFreeShippingByCoupon('fixed_rate', 25.0))->toBe(25.0);

    $user = ordsUser();
    $digital = ordsProduct(['item_type' => ItemType::DIGITAL]);
    $cart = ordsCart($user, [['product_id' => $digital->id]]);

    expect($service->resolveShippingChargeForCart($cart, ordsTotals(100.0), $service->getGovernorateShippingInfo(null)))->toBe(0.0);
});
