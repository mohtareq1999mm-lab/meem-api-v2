<?php

// B8i4b2: the production wiring behind OrderTransitionConsequences — the domain side effects and lifecycle
// events the legacy executor (app/Services/Order/OrderTransitionService.php) ran inline.

use App\Enums\ItemType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Modules\Invoice\Services\InvoiceService;
use Modules\Marketing\Exceptions\CouponConsumptionException;
use Modules\Marketing\Models\Coupon;
use Modules\Marketing\Models\CouponAssignment;
use Modules\Marketing\Models\CouponReservation;
use Modules\Marketing\Models\CouponUsage;
use Modules\Marketing\Models\Promotion;
use Modules\Order\Events\OrderCancelled;
use Modules\Order\Events\OrderDelivered;
use Modules\Order\Events\OrderStatusChanged;
use Modules\Order\Events\PaymentSucceeded;
use Modules\Order\Models\Order;
use Modules\Order\Models\OrderProduct;
use Modules\Order\Services\OrderDomainConsequences;
use Modules\Order\Services\OrderReservationService;
use Modules\Order\Services\OrderTransitionService;
use Modules\Order\ValueObjects\TransitionActor;
use Modules\Product\Models\Product;
use Modules\Users\Models\User;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function otscUser(): User
{
    static $n = 0;
    $n++;

    return User::factory()->create(['type' => 'customer', 'email' => "otsc{$n}@example.test"]);
}

function otscOrder(array $overrides = []): Order
{
    static $n = 0;
    $n++;

    return Order::create(array_merge([
        'user_id' => otscUser()->id,
        'name' => 'Consequence Owner '.$n,
        'user_phone' => '+2011600000'.$n,
        'status' => 'pending',
        'price' => 100,
        'total_price' => 100,
        'shipping_type' => 'local',
    ], $overrides));
}

function otscProduct(int $stock = 10): Product
{
    static $n = 0;
    $n++;

    return Product::create([
        'name' => ['en' => "Consequence product {$n}", 'ar' => "منتج {$n}"],
        'slug' => "otsc-product-{$n}",
        'description' => ['en' => 'd', 'ar' => 'و'],
        'price' => 100,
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

function otscLine(Order $order, Product $product, int $quantity = 1): OrderProduct
{
    return OrderProduct::create([
        'order_id' => $order->id,
        'product_id' => $product->id,
        'product_name' => $product->name,
        'product_quantity' => $quantity,
        'product_price' => 100,
        'product_total_price' => 100 * $quantity,
        'item_type' => ItemType::PHYSICAL,
    ]);
}

function otscCoupon(int $limiter = 10): Coupon
{
    static $n = 0;
    $n++;

    return Coupon::create([
        'name' => ['en' => "Consequence coupon {$n}", 'ar' => "كوبون {$n}"],
        'code' => 'OTSC-COUPON-'.$n,
        'discount_type' => 'fixed_rate',
        'discount' => 10,
        'start_date' => now()->subDay(),
        'end_date' => now()->addMonth(),
        'limiter' => $limiter,
        'status' => true,
    ]);
}

function otscReservation(Order $order, Coupon $coupon): CouponReservation
{
    return CouponReservation::create([
        'coupon_id' => $coupon->id,
        'user_id' => $order->user_id,
        'order_id' => $order->id,
        'reserved_at' => now(),
        'expires_at' => now()->addMinutes(30),
    ]);
}

function otscService(): OrderTransitionService
{
    return app(OrderTransitionService::class);
}

function otscConsequences(): OrderDomainConsequences
{
    return app(OrderDomainConsequences::class);
}

it('commits coupon usage and stamps the order on completion', function () {
    $order = otscOrder();
    $coupon = otscCoupon();
    $order->update(['coupon' => $coupon->code]);
    otscReservation($order, $coupon);

    otscService()->completeFromGateway($order->fresh(), TransitionActor::gateway());

    $order->refresh();

    expect($order->status)->toBe('completed')
        ->and($order->coupon_consumed)->toBeTrue()
        ->and((int) $coupon->fresh()->used)->toBe(1)
        ->and(CouponUsage::query()->where('coupon_id', $coupon->id)->where('order_id', $order->id)->count())->toBe(1)
        ->and(CouponReservation::query()->where('order_id', $order->id)->count())->toBe(0);
});

it('fails closed and keeps the order pending when the coupon cannot be committed', function () {
    $order = otscOrder();
    $order->update(['coupon' => 'DOES-NOT-EXIST']);

    expect(fn () => otscService()->completeFromGateway($order->fresh(), TransitionActor::gateway()))
        ->toThrow(CouponConsumptionException::class);

    expect($order->fresh()->status)->toBe('pending')
        ->and($order->fresh()->coupon_consumed)->toBeFalse();
});

it('fails closed when the assignment quota is exhausted', function () {
    $order = otscOrder();
    $coupon = otscCoupon();
    $order->update(['coupon' => $coupon->code]);
    otscReservation($order, $coupon);
    CouponAssignment::create([
        'coupon_id' => $coupon->id,
        'user_id' => $order->user_id,
        'max_uses' => 1,
        'used' => 1,
    ]);

    try {
        otscService()->completeFromGateway($order->fresh(), TransitionActor::gateway());
        $this->fail('The completion should have been refused.');
    } catch (CouponConsumptionException $exception) {
        expect($exception->reason)->toBe(CouponConsumptionException::REASON_QUOTA_EXHAUSTED);
    }

    expect($order->fresh()->status)->toBe('pending');
});

it('commits the inventory reservation on completion', function () {
    $order = otscOrder();
    $product = otscProduct(10);
    otscLine($order, $product, 3);
    app(OrderReservationService::class)->reserveForOrder($order);

    otscService()->completeFromGateway($order->fresh(), TransitionActor::gateway());

    $product->refresh();

    expect($order->fresh()->inventory_state)->toBe(Order::INVENTORY_STATE_COMMITTED)
        ->and((int) $product->stock_quantity)->toBe(7)
        ->and((int) $product->reserved_quantity)->toBe(0)
        ->and((int) $product->sold_quantity)->toBe(3);
});

it('restores committed stock when a committed order is cancelled', function () {
    $order = otscOrder(['inventory_state' => Order::INVENTORY_STATE_COMMITTED]);
    $product = otscProduct(7);
    $product->update(['sold_quantity' => 3]);
    otscLine($order, $product, 3);

    otscService()->cancelByStaff($order->fresh(), TransitionActor::system(), 'customer changed their mind');

    $order->refresh();
    $product->refresh();

    expect($order->inventory_state)->toBe(Order::INVENTORY_STATE_RESTORED)
        ->and($order->inventory_restored_at)->not->toBeNull()
        ->and((int) $product->stock_quantity)->toBe(10)
        ->and((int) $product->sold_quantity)->toBe(0);
});

it('releases an active reservation when an uncommitted order is cancelled', function () {
    $order = otscOrder();
    $product = otscProduct(10);
    otscLine($order, $product, 2);
    app(OrderReservationService::class)->reserveForOrder($order);

    otscService()->cancelByStaff($order->fresh(), TransitionActor::system(), 'no longer needed');

    $order->refresh();

    expect($order->inventory_state)->toBe(Order::INVENTORY_STATE_RELEASED)
        ->and((int) $product->fresh()->reserved_quantity)->toBe(0);
});

it('releases the coupon reservation on cancellation', function () {
    $order = otscOrder();
    $coupon = otscCoupon();
    otscReservation($order, $coupon);

    otscService()->cancelByStaff($order->fresh(), TransitionActor::system(), 'cancelled before payment');

    expect(CouponReservation::query()->where('order_id', $order->id)->count())->toBe(0);
});

it('counts the promotion once and stamps promotion_consumed', function () {
    $promotion = Promotion::create([
        'name' => 'Consequence promotion',
        'slug' => 'consequence-promotion',
        'code' => 'OTSC-PROMO',
        'type' => 'price',
        'type_amount' => 'fixed_rate',
        'value' => 10,
        'apply_to' => 'specific_products',
    ]);
    $order = otscOrder(['promotion_id' => $promotion->id]);

    otscConsequences()->promotionUsageFinalized($order);
    otscConsequences()->promotionUsageFinalized($order->fresh());

    expect((int) $promotion->fresh()->usage)->toBe(1)
        ->and($order->fresh()->promotion_consumed)->toBeTrue();
});

it('dispatches the lifecycle events', function () {
    Event::fake([OrderStatusChanged::class, OrderCancelled::class, OrderDelivered::class, PaymentSucceeded::class]);

    $completed = otscOrder();
    // completeFromGateway suppresses the payment event (the callback owns it); the zero-value path emits it.
    otscService()->completeZeroValue($completed, TransitionActor::system());

    Event::assertDispatched(OrderStatusChanged::class);
    Event::assertDispatched(PaymentSucceeded::class);

    $cancelled = otscOrder();
    otscService()->cancelByStaff($cancelled, TransitionActor::system(), 'ops');
    Event::assertDispatched(OrderCancelled::class);

    $delivered = otscOrder();
    otscService()->completeFromGateway($delivered, TransitionActor::gateway());
    Permission::findOrCreate('update-order-status', 'api');
    $clerk = otscUser();
    $clerk->givePermissionTo('update-order-status');
    otscService()->forceDeliver($delivered->fresh(), TransitionActor::user($clerk), 'digital delivery');
    Event::assertDispatched(OrderDelivered::class);
});

it('asks the invoice service for the invoice only when leaving pending', function () {
    $mock = Mockery::mock(InvoiceService::class);
    $mock->shouldReceive('generateFromOrder')->once()->andReturn(null);
    app()->instance(InvoiceService::class, $mock);

    $order = otscOrder();

    otscService()->transitionTo($order, TransitionActor::system(), 'processing');
    otscService()->transitionTo($order->fresh(), TransitionActor::system(), 'processing');

    expect($order->fresh()->status)->toBe('processing');
});

it('leaves a fulfillment cascade warning once the fulfillment table exists', function () {
    $order = otscOrder();

    // B9c1 created the fulfillments table; the cascade itself lands in B9c2, so the seam warns and the
    // cancel still commits.
    Log::spy();
    otscService()->cancelByStaff($order, TransitionActor::system(), 'seam check');

    expect($order->fresh()->status)->toBe('cancelled')
        ->and(DB::getSchemaBuilder()->hasTable('fulfillments'))->toBeTrue();

    Log::shouldHaveReceived('warning')
        ->withArgs(fn ($message) => is_string($message) && str_contains($message, 'fulfillment cascade'))
        ->once();
});
