<?php

// B8i3a: coupon reservations — legacy app/Services/Coupon/CouponReservationService.php (131),
// app/Models/CouponReservation.php (47) and its migration.

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Marketing\Models\Coupon;
use Modules\Marketing\Models\CouponReservation;
use Modules\Marketing\Services\Coupon\CouponReservationService;
use Modules\Order\Models\Order;
use Modules\Users\Models\User;

uses(RefreshDatabase::class);

function crsCoupon(array $overrides = []): Coupon
{
    static $n = 0;
    $n++;

    return Coupon::create(array_merge([
        'name' => ['en' => "Reserve coupon {$n}", 'ar' => "كوبون {$n}"],
        'code' => "RESERVE{$n}",
        'discount' => 10,
        'discount_type' => 'fixed_rate',
        'status' => true,
        'limiter' => null,
        'used' => 0,
        'start_date' => now()->subDay(),
        'end_date' => now()->addMonth(),
    ], $overrides));
}

function crsUser(): User
{
    static $n = 0;
    $n++;

    return User::factory()->create(['type' => 'customer', 'email' => "crs{$n}@example.test"]);
}

function crsOrder(?User $user = null): Order
{
    static $n = 0;
    $n++;
    $user ??= crsUser();

    return Order::create([
        'user_id' => $user->id,
        'name' => 'Mohammed',
        'user_phone' => '+201151410813',
        'status' => 'pending',
        'price' => 100,
        'total_price' => 100,
        'shipping_type' => 'local',
    ]);
}

function crsService(): CouponReservationService
{
    return app(CouponReservationService::class);
}

it('reserves a coupon for the order payment window', function () {
    $coupon = crsCoupon(['limiter' => 5]);
    $order = crsOrder();

    $reservation = crsService()->reserve($order, $coupon);

    expect($reservation->coupon_id)->toBe($coupon->id)
        ->and($reservation->order_id)->toBe($order->id)
        ->and($reservation->user_id)->toBe($order->user_id)
        ->and($reservation->expires_at->greaterThan(now()->addMinutes(29)))->toBeTrue()
        ->and($reservation->expires_at->lessThanOrEqualTo(now()->addMinutes(31)))->toBeTrue();
});

it('refreshes the existing reservation instead of double-booking the order', function () {
    $coupon = crsCoupon(['limiter' => 5]);
    $order = crsOrder();
    $service = crsService();

    $first = $service->reserve($order, $coupon);
    $first->update(['expires_at' => now()->addMinutes(2)]);

    $second = $service->reserve($order->fresh(), $coupon);

    expect($second->id)->toBe($first->id)
        ->and(CouponReservation::query()->where('order_id', $order->id)->count())->toBe(1)
        ->and($second->expires_at->greaterThan(now()->addMinutes(29)))->toBeTrue();
});

it('refuses to reserve a coupon whose limiter is already taken', function () {
    $coupon = crsCoupon(['limiter' => 1, 'used' => 1]);
    $order = crsOrder();

    expect(fn () => crsService()->reserve($order, $coupon))
        ->toThrow(RuntimeException::class, __('checkout.coupon_usage_limit_reached'));

    expect(CouponReservation::query()->count())->toBe(0);
});

it('counts live reservations against the limiter', function () {
    $coupon = crsCoupon(['limiter' => 1]);
    $service = crsService();

    $service->reserve(crsOrder(), $coupon);

    expect(fn () => $service->reserve(crsOrder(), $coupon))
        ->toThrow(RuntimeException::class, __('checkout.coupon_usage_limit_reached'));

    expect($service->canReserve($coupon))->toBeFalse();
});

it('ignores expired reservations when checking capacity', function () {
    $coupon = crsCoupon(['limiter' => 1]);
    $stale = crsService()->reserve(crsOrder(), $coupon);
    $stale->update(['expires_at' => now()->subMinute()]);

    expect(crsService()->canReserve($coupon))->toBeTrue();

    $reservation = crsService()->reserve(crsOrder(), $coupon);
    expect($reservation->exists)->toBeTrue();
});

it('never limits an unlimited coupon', function () {
    $coupon = crsCoupon(['limiter' => null, 'used' => 50]);
    $service = crsService();

    expect($service->canReserve($coupon))->toBeTrue();

    $service->reserve(crsOrder(), $coupon);
    $service->reserve(crsOrder(), $coupon);

    expect(CouponReservation::query()->where('coupon_id', $coupon->id)->count())->toBe(2);
});

it('consumes and releases the reservation by deleting it', function () {
    $coupon = crsCoupon(['limiter' => 5]);
    $service = crsService();

    $order = crsOrder();
    $service->reserve($order, $coupon);
    $service->consume($order);
    expect(CouponReservation::query()->where('order_id', $order->id)->exists())->toBeFalse();

    $other = crsOrder();
    $service->reserve($other, $coupon);
    $service->release($other);
    expect(CouponReservation::query()->where('order_id', $other->id)->exists())->toBeFalse();
});

it('reports a missing coupon as unreservable', function () {
    $coupon = crsCoupon(['limiter' => 5]);
    $coupon->delete();

    expect(crsService()->canReserve($coupon))->toBeFalse();
});
