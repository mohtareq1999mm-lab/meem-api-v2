<?php

// B8i2b: order creation persistence — legacy app/Services/Checkout/OrderCreationService.php (712),
// app/Services/Shipping/ShippingBreakdownService.php (176), app/Models/OrderAnalytics.php (81),
// app/Events/OrderCreated.php (23), OrderFlowService::columnsForNewOrder()/assignFlowToOrder().

use App\DTOs\CheckoutTotals;
use App\DTOs\Tax\TaxBreakdown;
use App\Enums\ItemType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Order\Models\Cart;
use Modules\Order\Models\CartItem;
use Modules\Order\Models\Order;
use Modules\Order\Models\OrderAnalytics;
use Modules\Order\Models\Transaction;
use Modules\Order\Services\OrderCreationService;
use Modules\Product\Models\Product;
use Modules\Shipping\Models\PickupLocation;
use Modules\Users\Models\User;

uses(RefreshDatabase::class);

function ocrnService(): OrderCreationService
{
    return app(OrderCreationService::class);
}

function ocrnUser(): User
{
    static $n = 0;
    $n++;

    return User::factory()->create(['type' => 'customer', 'email' => "ocrn{$n}@example.test"]);
}

function ocrnProduct(string $itemType = ItemType::PHYSICAL): Product
{
    static $n = 0;
    $n++;

    return Product::create([
        'name' => ['en' => "Creation product {$n}", 'ar' => "منتج {$n}"],
        'slug' => "ocrn-product-{$n}",
        'description' => ['en' => 'd', 'ar' => 'و'],
        'price' => 100,
        'quantity' => 10,
        'status' => true,
        'product_type' => 'simple',
        'item_type' => $itemType,
    ]);
}

function ocrnCart(User $user, array $lines): Cart
{
    $cart = Cart::create(['user_id' => $user->id, 'status' => 'active', 'total_price' => 100]);

    foreach ($lines as $line) {
        CartItem::create(array_merge([
            'cart_id' => $cart->id,
            'quantity' => 1,
            'price' => 100,
            'total_price' => 100,
            'shipping_method' => 'SCHEDULED',
        ], $line));
    }

    return $cart->fresh();
}

function ocrnTotals(float $finalTotal = 100.0, ?TaxBreakdown $tax = null, array $overrides = []): CheckoutTotals
{
    return new CheckoutTotals(
        subtotal: $overrides['subtotal'] ?? 100.0,
        promotionDiscount: $overrides['promotionDiscount'] ?? 0.0,
        couponDiscount: $overrides['couponDiscount'] ?? 0.0,
        finalTotal: $finalTotal,
        promotion: $overrides['promotion'] ?? null,
        giftItems: $overrides['giftItems'] ?? [],
        coupon: $overrides['coupon'] ?? null,
        couponDiscountType: $overrides['couponDiscountType'] ?? null,
        couponDiscountMaxAmount: $overrides['couponDiscountMaxAmount'] ?? null,
        currency: 'EGP',
        tax: $tax,
    );
}

function ocrnOrderData(User $user, array $overrides = []): array
{
    return array_merge([
        'user_id' => $user->id,
        'name' => 'Mohammed',
        'user_phone' => '+201151410813',
        'user_email' => 'm@example.test',
        'address' => ['city' => 'Giza'],
        'fulfillment_type' => 'delivery',
        'payment_method' => 'online',
    ], $overrides);
}

it('creates a pending order with the authoritative total and currency snapshot', function () {
    $user = ocrnUser();
    $cart = ocrnCart($user, [['product_id' => ocrnProduct()->id]]);

    $order = ocrnService()->createOrder(ocrnOrderData($user), $cart, ocrnTotals(100.0), shippingPrice: 20.0, fastShippingFee: 5.0);

    expect($order)->not->toBeNull()
        ->and($order->status)->toBe(Order::ORDER_STATUS_PENDING)
        ->and($order->payment_status)->toBe(Order::PAYMENT_STATUS_PENDING)
        ->and($order->fulfillment_status)->toBe(Order::FULFILLMENT_STATUS_PENDING)
        ->and((float) $order->total_price)->toBe(125.0)
        ->and((float) $order->price)->toBe(100.0)
        ->and((float) $order->shipping_price)->toBe(20.0)
        ->and($order->currency_code)->toBe($order->catalog_currency_code)
        ->and((float) $order->converted_total_price)->toBe(125.0);
});

it('adds both tax components into the total and snapshots them', function () {
    $user = ocrnUser();
    $cart = ocrnCart($user, [['product_id' => ocrnProduct()->id]]);

    $tax = new TaxBreakdown(
        productTaxableAmount: 100.0,
        productTaxAmount: 14.0,
        orderTaxRate: 2.5,
        orderTaxableAmount: 100.0,
        orderTaxAmount: 2.5,
        lineTaxes: [],
        taxableBase: 100.0,
    );

    $order = ocrnService()->createOrder(ocrnOrderData($user), $cart, ocrnTotals(100.0, $tax), shippingPrice: 10.0);

    expect((float) $order->total_price)->toBe(126.5)
        ->and((float) $order->product_tax_amount)->toBe(14.0)
        ->and((float) $order->order_tax_amount)->toBe(2.5)
        ->and((float) $order->order_tax_rate)->toBe(2.5);
});

it('snapshots the pickup location on a pickup order', function () {
    $user = ocrnUser();
    $cart = ocrnCart($user, [['product_id' => ocrnProduct()->id]]);

    $location = PickupLocation::create([
        'store_name' => 'Dokki Hub',
        'address' => 'Dokki, Giza',
        'phone' => '+201000000000',
        'latitude' => '30.038',
        'longitude' => '31.212',
        'status' => true,
    ]);

    $order = ocrnService()->createOrder(
        ocrnOrderData($user, ['fulfillment_type' => 'pickup', 'pickup_location_id' => $location->id]),
        $cart,
        ocrnTotals(100.0),
    );

    expect($order->pickup_location_name)->toBe('Dokki Hub')
        ->and($order->pickup_location_address)->toBe('Dokki, Giza')
        ->and($order->pickup_location_phone)->toBe('+201000000000')
        ->and($order->pickup_location_coordinates)->toBe('30.038,31.212');
});

it('persists the analytics snapshot once per order', function () {
    $user = ocrnUser();
    $cart = ocrnCart($user, [['product_id' => ocrnProduct()->id]]);

    $order = ocrnService()->createOrder(ocrnOrderData($user, [
        'analytics' => [
            'client_id' => '  client-1  ',
            'session_id' => 'session-1',
            'consent' => ['ad_user_data' => 'GRANTED'],
        ],
    ]), $cart, ocrnTotals(100.0));

    $analytics = OrderAnalytics::query()->where('order_id', $order->id)->first();

    expect($analytics)->not->toBeNull()
        ->and($analytics->client_id)->toBe('client-1')
        ->and($analytics->session_id)->toBe('session-1')
        ->and($analytics->consent)->toBe(['ad_user_data' => 'GRANTED']);
});

it('snapshots cart lines with per-line tax and skips gift rows', function () {
    $user = ocrnUser();
    $product = ocrnProduct();
    $giftProduct = ocrnProduct();
    $cart = ocrnCart($user, [
        ['product_id' => $product->id, 'quantity' => 2, 'price' => 100, 'total_price' => 180],
        ['product_id' => $giftProduct->id, 'is_gift' => true, 'price' => 0, 'total_price' => 0],
    ]);

    $lineId = $cart->items->firstWhere('product_id', $product->id)->id;
    $tax = new TaxBreakdown(productTaxAmount: 25.2, lineTaxes: [$lineId => ['taxable' => 180.0, 'rate' => 14.0, 'amount' => 25.2]]);
    $order = ocrnService()->createOrder(ocrnOrderData($user), $cart, ocrnTotals(180.0, $tax));

    expect(ocrnService()->createOrderItems($order, $cart, [], ocrnTotals(180.0, $tax)))->toBeTrue();

    $lines = $order->orderItems()->get();
    expect($lines)->toHaveCount(1)
        ->and((int) $lines[0]->product_quantity)->toBe(2)
        ->and((float) $lines[0]->product_price)->toBe(90.0)
        ->and((float) $lines[0]->product_total_price)->toBe(180.0)
        ->and((float) $lines[0]->product_tax_amount)->toBe(25.2)
        ->and((float) $lines[0]->product_tax_rate)->toBe(14.0)
        ->and($lines[0]->item_type)->toBe(ItemType::PHYSICAL);
});

it('adds promotion gift items as zero-priced lines', function () {
    $user = ocrnUser();
    $cart = ocrnCart($user, [['product_id' => ocrnProduct()->id]]);
    $gift = ocrnProduct();

    $order = ocrnService()->createOrder(ocrnOrderData($user), $cart, ocrnTotals(100.0));
    ocrnService()->createOrderItems($order, $cart, [['product_id' => $gift->id, 'quantity' => 1]]);

    $giftLine = $order->orderItems()->where('is_gift', true)->first();

    expect($giftLine)->not->toBeNull()
        ->and((float) $giftLine->product_price)->toBe(0.0)
        ->and((float) $giftLine->product_total_price)->toBe(0.0)
        ->and((int) $giftLine->product_quantity)->toBe(1);
});

it('recomputes totals and coupon metadata when updating an order', function () {
    $user = ocrnUser();
    $cart = ocrnCart($user, [['product_id' => ocrnProduct()->id]]);

    $order = ocrnService()->createOrder(ocrnOrderData($user), $cart, ocrnTotals(100.0));

    $updated = ocrnService()->updateOrder($order, ocrnOrderData($user), $cart, ocrnTotals(80.0, null, [
        'subtotal' => 100.0,
        'couponDiscount' => 20.0,
        'coupon' => 'SAVE20',
        'couponDiscountType' => 'fixed',
        'couponDiscountMaxAmount' => 20.0,
    ]), shippingPrice: 15.0);

    expect((float) $updated->total_price)->toBe(95.0)
        ->and((float) $updated->coupon_discount)->toBe(20.0)
        ->and($updated->coupon)->toBe('SAVE20')
        ->and($updated->coupon_discount_type)->toBe('fixed');
});

it('falls back to the shipping scalar when breakdown components do not reconcile', function () {
    $user = ocrnUser();
    $cart = ocrnCart($user, [['product_id' => ocrnProduct()->id]]);

    $order = ocrnService()->createOrder(
        ocrnOrderData($user),
        $cart,
        ocrnTotals(100.0),
        shippingPrice: 20.0,
        shippingBreakdownComponents: ['base_shipping' => 50.0, 'threshold_waiver' => 10.0],
    );

    expect((float) $order->shipping_breakdown['base_shipping'])->toBe(20.0)
        ->and((float) $order->shipping_breakdown['threshold_waiver'])->toBe(0.0)
        ->and((float) $order->shipping_breakdown['net_shipping'])->toBe(20.0);
});

it('keeps the reconciled breakdown when components match the scalar', function () {
    $user = ocrnUser();
    $cart = ocrnCart($user, [['product_id' => ocrnProduct()->id]]);

    $order = ocrnService()->createOrder(
        ocrnOrderData($user),
        $cart,
        ocrnTotals(100.0),
        shippingPrice: 20.0,
        fastShippingFee: 5.0,
        shippingBreakdownComponents: ['base_shipping' => 30.0, 'threshold_waiver' => 10.0, 'coupon_waiver' => 0.0],
    );

    expect((float) $order->shipping_breakdown['base_shipping'])->toBe(30.0)
        ->and((float) $order->shipping_breakdown['threshold_waiver'])->toBe(10.0)
        ->and((float) $order->shipping_breakdown['total'])->toBe(25.0);
});

it('updates the pending transaction amount to the order total', function () {
    $user = ocrnUser();
    $cart = ocrnCart($user, [['product_id' => ocrnProduct()->id]]);
    $order = ocrnService()->createOrder(ocrnOrderData($user), $cart, ocrnTotals(100.0));

    $transaction = Transaction::create([
        'order_id' => $order->id,
        'user_id' => $user->id,
        'payment_method' => 'online',
        'status' => 'pending',
        'amount' => 10.0,
    ]);

    ocrnService()->updateTransactionAmount($order);

    expect((float) $transaction->fresh()->amount)->toBe((float) $order->total_price);
});

it('finds the pending order of a user', function () {
    $user = ocrnUser();
    $cart = ocrnCart($user, [['product_id' => ocrnProduct()->id]]);
    $order = ocrnService()->createOrder(ocrnOrderData($user), $cart, ocrnTotals(100.0));

    expect(ocrnService()->findPendingOrderForUser($user->id)?->id)->toBe($order->id)
        ->and(ocrnService()->findPendingOrderForGuest($user->id))->toBeNull();
});

it('rides the flow columns on the creation insert', function () {
    $user = ocrnUser();
    $cart = ocrnCart($user, [['product_id' => ocrnProduct()->id]]);

    $order = ocrnService()->createOrder(ocrnOrderData($user), $cart, ocrnTotals(100.0), shippingType: 'local');

    expect($order->flow_id)->not->toBeNull()
        ->and($order->shipping_type)->toBe('local')
        ->and($order->current_status_id)->not->toBeNull()
        ->and($order->status)->toBe('pending');
});
