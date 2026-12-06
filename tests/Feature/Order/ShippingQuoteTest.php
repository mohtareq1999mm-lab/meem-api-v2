<?php

// B8i1: the checkout money primitives — legacy app/DTOs/CheckoutTotals.php, app/DTOs/Tax/TaxBreakdown.php and
// app/Services/Shipping/ShippingQuoteService.php (137), the single shipping-quote authority for checkout.

use App\DTOs\CheckoutTotals;
use App\DTOs\Tax\TaxBreakdown;
use App\Enums\DiscountType;
use App\Enums\ItemType;
use App\Services\Shipping\ShippingQuoteService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Geo\Models\Country;
use Modules\Geo\Models\Governorate;
use Modules\Order\Models\Cart;
use Modules\Order\Models\CartItem;
use Modules\Product\Models\Product;
use Modules\Shipping\Models\ShippingPrice;

uses(RefreshDatabase::class);

function sqCountry(): Country
{
    return Country::create([
        'name' => ['en' => 'Egypt', 'ar' => 'مصر'],
        'phone_code' => '20',
        'status' => true,
    ]);
}

function sqGovernorate(bool $status = true, ?array $shippingPrice = null): Governorate
{
    $governorate = Governorate::create([
        'country_id' => sqCountry()->id,
        'name' => ['en' => 'Giza', 'ar' => 'الجيزة'],
        'status' => $status,
    ]);

    if ($shippingPrice !== null) {
        ShippingPrice::create(array_merge([
            'governorate_id' => $governorate->id,
            'estimated_days' => 3,
            'status' => true,
        ], $shippingPrice));
    }

    return $governorate;
}

function sqProduct(ItemType|string $itemType = ItemType::PHYSICAL): Product
{
    static $n = 0;
    $n++;

    return Product::create([
        'name' => ['en' => "Quote product {$n}", 'ar' => "منتج {$n}"],
        'slug' => "sq-product-{$n}",
        'description' => ['en' => 'd', 'ar' => 'و'],
        'price' => 100,
        'quantity' => 10,
        'status' => true,
        'product_type' => 'simple',
        'item_type' => $itemType,
    ]);
}

function sqCart(Product $product, float $lineTotal): Cart
{
    $cart = Cart::create(['status' => 'active', 'total_price' => $lineTotal]);

    CartItem::create([
        'cart_id' => $cart->id,
        'product_id' => $product->id,
        'quantity' => 1,
        'price' => $lineTotal,
        'total_price' => $lineTotal,
        'shipping_method' => 'SCHEDULED',
    ]);

    return $cart->fresh(['items.product']);
}

it('resolves the governorate shipping info and never invents a price', function () {
    $service = app(ShippingQuoteService::class);

    expect($service->governorateShippingInfo(null))->toBe([
        'price' => 0.0,
        'free_shipping_over' => null,
        'governorate_id' => null,
    ])->and($service->governorateShippingInfo(999999)['price'])->toBe(0.0);

    $priced = sqGovernorate(true, ['price' => 30, 'free_shipping_over' => 500]);
    expect($service->governorateShippingInfo($priced->id))->toBe([
        'price' => 30.0,
        'free_shipping_over' => 500.0,
        'governorate_id' => $priced->id,
    ]);

    // An inactive governorate or an inactive price row charges nothing.
    $inactive = sqGovernorate(false, ['price' => 30]);
    expect($service->governorateShippingInfo($inactive->id)['price'])->toBe(0.0);
});

it('charges shipping for physical lines and honours the free-shipping threshold', function () {
    $service = app(ShippingQuoteService::class);
    $governorate = sqGovernorate(true, ['price' => 30, 'free_shipping_over' => 500]);

    $under = sqCart(sqProduct(), 100);
    $over = sqCart(sqProduct(), 600);

    expect($service->shippingForCart($under, $service->governorateShippingInfo($governorate->id)))->toBe(30.0)
        ->and($service->shippingForCart($over, $service->governorateShippingInfo($governorate->id)))->toBe(0.0);

    expect($service->applyFreeShippingThreshold(500.0, 500.0, 30.0))->toBe(30.0)
        ->and($service->applyFreeShippingThreshold(500.01, 500.0, 30.0))->toBe(0.0);
});

it('never charges shipping for a digital-only cart but keeps the rate in the projection', function () {
    $service = app(ShippingQuoteService::class);
    $governorate = sqGovernorate(true, ['price' => 45]);
    $cart = sqCart(sqProduct(ItemType::DIGITAL), 100);

    $quote = $service->quoteForCart($cart, $governorate->id);

    expect($quote['shipping_amount'])->toBe(0.0)
        ->and($quote['price'])->toBe(45.0)
        ->and($quote['base_shipping'])->toBe(0.0)
        ->and($quote['threshold_waiver'])->toBe(0.0)
        ->and($quote['coupon_waiver'])->toBe(0.0)
        ->and($quote['subtotal'])->toBe(0.0);
});

it('waives the quoted shipping for a free-shipping coupon and reports the waivers', function () {
    $service = app(ShippingQuoteService::class);
    $governorate = sqGovernorate(true, ['price' => 30]);

    $quote = $service->quote($governorate->id, 100.0, DiscountType::FREE_SHIPPING);

    expect($quote['base_shipping'])->toBe(30.0)
        ->and($quote['threshold_waiver'])->toBe(0.0)
        ->and($quote['coupon_waiver'])->toBe(30.0)
        ->and($quote['shipping_amount'])->toBe(0.0)
        ->and($service->applyCouponWaiver(null, 30.0))->toBe(30.0);
});

it('computes the checkout totals contract from the tax breakdown', function () {
    $totals = new CheckoutTotals(
        subtotal: 1000.0,
        promotionDiscount: 50.0,
        couponDiscount: 25.0,
        finalTotal: 925.0,
        coupon: 'SAVE10',
        couponDiscountType: 'percentage',
        tax: new TaxBreakdown(
            productTaxableAmount: 925.0,
            productTaxAmount: 46.25,
            orderTaxRate: 5.0,
            orderTaxableAmount: 925.0,
            orderTaxAmount: 46.25,
            lineTaxes: [1 => ['taxable' => 925.0, 'rate' => 5.0, 'amount' => 46.25]],
            taxableBase: 925.0,
        ),
    );

    expect($totals->hasTax())->toBeTrue()
        ->and($totals->productTaxAmount())->toBe(46.25)
        ->and($totals->orderTaxAmount())->toBe(46.25)
        ->and($totals->totalTaxAmount())->toBe(92.5)
        ->and($totals->getTotalDiscount())->toBe(75.0)
        ->and($totals->hasCoupon())->toBeTrue()
        ->and($totals->hasPromotion())->toBeFalse();

    // A fresh DTO with no tax reports zeros, never nulls.
    $bare = new CheckoutTotals(100.0, 0.0, 0.0, 100.0);
    expect($bare->hasTax())->toBeFalse()
        ->and($bare->totalTaxAmount())->toBe(0.0)
        ->and($bare->toArray()['tax'])->toBeNull();

    // withTax() returns a copy that carries the breakdown.
    $taxed = $bare->withTax(new TaxBreakdown(productTaxAmount: 5.0));
    expect($taxed->totalTaxAmount())->toBe(5.0)
        ->and($taxed->finalTotal)->toBe(100.0);
});
