<?php

// B8i3b1: coupon eligibility engine — legacy app/Services/Coupon/Eligibility/EligibilityEngine.php (902),
// app/Services/Customer/CustomerMetricsService.php (138), app/DTOs/Coupon/EligibilityResult.php (33),
// packages/marvel/src/Database/Models/CustomerMetrics.php, and the customer_metrics / targeting-mode migrations.

use App\Enums\CouponClaimStatus;
use App\Services\Customer\CustomerMetricsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Geo\Models\Country;
use Modules\Geo\Models\Governorate;
use Modules\Marketing\Models\Coupon;
use Modules\Marketing\Models\CouponAssignment;
use Modules\Marketing\Models\CouponClaim;
use Modules\Marketing\Models\CouponTargeting;
use Modules\Marketing\Models\CustomerMetrics;
use Modules\Marketing\Services\Coupon\Eligibility\EligibilityEngine;
use Modules\Order\Models\Order;
use Modules\Users\Models\Address;
use Modules\Users\Models\User;

uses(RefreshDatabase::class);

function eeUser(array $overrides = []): User
{
    static $n = 0;
    $n++;

    return User::factory()->create(array_merge([
        'type' => 'customer',
        'email' => "ee{$n}@example.test",
    ], $overrides));
}

function eeCoupon(): Coupon
{
    static $n = 0;
    $n++;

    return Coupon::create([
        'name' => ['en' => "Engine coupon {$n}", 'ar' => "كوبون {$n}"],
        'code' => "ENGINE{$n}",
        'discount' => 10,
        'discount_type' => 'fixed_rate',
        'status' => true,
        'start_date' => now()->subDay(),
        'end_date' => now()->addMonth(),
    ]);
}

function eeTargeting(Coupon $coupon, array $overrides = []): CouponTargeting
{
    return CouponTargeting::create(array_merge([
        'coupon_id' => $coupon->id,
        'mode' => 'assignment',
        'require_claim' => false,
    ], $overrides));
}

function eeEngine(): EligibilityEngine
{
    return app(EligibilityEngine::class);
}

function eeMetrics(User $user, array $overrides = []): CustomerMetrics
{
    return CustomerMetrics::query()->updateOrCreate(['user_id' => $user->id], array_merge([
        'completed_orders' => 0,
        'total_qualifying_order_value' => 0.00,
        'first_order_at' => null,
        'last_order_at' => null,
        'coupons_used' => 0,
        'computed_at' => now(),
    ], $overrides));
}

it('treats a coupon with no targeting as always eligible', function () {
    $coupon = eeCoupon();
    $user = eeUser();

    $result = eeEngine()->evaluate($coupon, $user);

    expect($result->isEligible)->toBeTrue()
        ->and($result->passedRules)->toBe(['no_targeting'])
        ->and($result->failedRules)->toBe([]);
});

it('requires a usable assignment in assignment mode', function () {
    $coupon = eeCoupon();
    $user = eeUser();
    eeTargeting($coupon, ['mode' => 'assignment']);

    expect(eeEngine()->evaluate($coupon, $user)->isEligible)->toBeFalse();

    CouponAssignment::create([
        'coupon_id' => $coupon->id,
        'user_id' => $user->id,
        'max_uses' => 1,
        'used' => 0,
        'assigned_at' => now(),
    ]);
    expect(eeEngine()->evaluate($coupon, $user)->isEligible)->toBeTrue();

    CouponAssignment::query()->where('coupon_id', $coupon->id)->update(['used' => 1]);
    $exhausted = eeEngine()->evaluate($coupon, $user);
    expect($exhausted->isEligible)->toBeFalse()
        ->and($exhausted->failedRules[0]['reason'])->toBe('Assignment usage quota exhausted');

    CouponAssignment::query()->where('coupon_id', $coupon->id)->update(['used' => 0, 'expires_at' => now()->subDay()]);
    $expired = eeEngine()->evaluate($coupon, $user);
    expect($expired->isEligible)->toBeFalse()
        ->and($expired->failedRules[0]['reason'])->toBe('Assignment expired');
});

it('evaluates order metrics against the rule thresholds in dynamic mode', function () {
    $coupon = eeCoupon();
    $user = eeUser();
    eeTargeting($coupon, [
        'mode' => 'dynamic',
        'rule_tree' => ['operator' => 'AND', 'rules' => [
            ['type' => 'min_completed_orders', 'value' => 2],
            ['type' => 'max_completed_orders', 'value' => 5],
            ['type' => 'min_total_spend', 'value' => '100.00'],
            ['type' => 'min_coupons_used', 'value' => 1],
        ]],
    ]);

    eeMetrics($user, ['completed_orders' => 3, 'total_qualifying_order_value' => 150.00, 'coupons_used' => 2]);

    $result = eeEngine()->evaluate($coupon, $user);

    expect($result->isEligible)->toBeTrue()
        ->and($result->evaluatedMetrics['completed_orders'])->toBe(3)
        ->and($result->evaluatedMetrics['total_qualifying_order_value'])->toBe(150.0)
        ->and($result->passedRules)->toHaveCount(4);
});

it('fails a rule that the metrics do not satisfy', function () {
    $coupon = eeCoupon();
    $user = eeUser();
    eeTargeting($coupon, [
        'mode' => 'dynamic',
        'rule_tree' => ['type' => 'min_completed_orders', 'value' => 5],
    ]);
    eeMetrics($user, ['completed_orders' => 1]);

    $result = eeEngine()->evaluate($coupon, $user);

    expect($result->isEligible)->toBeFalse()
        ->and($result->failedRules[0]['type'])->toBe('min_completed_orders')
        ->and($result->failedRules[0]['actual'])->toBe(1);
});

it('treats an empty rule tree as eligible and an empty group as fail-closed', function () {
    $coupon = eeCoupon();
    $user = eeUser();

    eeTargeting($coupon, ['mode' => 'dynamic', 'rule_tree' => null]);
    expect(eeEngine()->evaluate($coupon, $user)->isEligible)->toBeTrue();

    CouponTargeting::query()->where('coupon_id', $coupon->id)->update([
        'rule_tree' => json_encode(['operator' => 'AND', 'rules' => []]),
    ]);
    $result = eeEngine()->evaluate($coupon->fresh(), $user);
    expect($result->isEligible)->toBeFalse()
        ->and($result->failedRules[0]['type'])->toBe('empty_group');
});

it('rejects unknown rule types, unknown operators and unknown modes', function () {
    $coupon = eeCoupon();
    $user = eeUser();

    eeTargeting($coupon, ['mode' => 'dynamic', 'rule_tree' => ['type' => 'free_money', 'value' => 1]]);
    $unknownRule = eeEngine()->evaluate($coupon, $user);
    expect($unknownRule->isEligible)->toBeFalse()
        ->and($unknownRule->failedRules[0]['type'])->toBe('free_money');

    CouponTargeting::query()->where('coupon_id', $coupon->id)->update([
        'rule_tree' => json_encode(['operator' => 'XOR', 'rules' => [['type' => 'has_email']]]),
    ]);
    $unknownOperator = eeEngine()->evaluate($coupon->fresh(), $user);
    expect($unknownOperator->isEligible)->toBeFalse()
        ->and($unknownOperator->failedRules[0]['type'])->toBe('unknown_operator');

    CouponTargeting::query()->where('coupon_id', $coupon->id)->update(['mode' => 'assignment_or_dynamic']);
    $combined = eeEngine()->evaluate($coupon->fresh(), $user);
    expect($combined->isEligible)->toBeFalse();
});

it('fails closed when the rule tree nests deeper than ten levels', function () {
    $coupon = eeCoupon();
    $user = eeUser();

    $node = ['type' => 'has_email'];
    for ($i = 0; $i < 11; $i++) {
        $node = ['operator' => 'AND', 'rules' => [$node]];
    }
    eeTargeting($coupon, ['mode' => 'dynamic', 'rule_tree' => $node]);

    $result = eeEngine()->evaluate($coupon, $user);

    expect($result->isEligible)->toBeFalse()
        ->and($result->failedRules[0]['type'])->toBe('max_depth_exceeded');
});

it('combines assignment and dynamic rules per mode', function () {
    $user = eeUser();
    $coupon = eeCoupon();
    eeTargeting($coupon, [
        'mode' => 'assignment_and_dynamic',
        'rule_tree' => ['type' => 'min_completed_orders', 'value' => 1],
    ]);
    eeMetrics($user, ['completed_orders' => 2]);

    expect(eeEngine()->evaluate($coupon, $user)->isEligible)->toBeFalse();

    CouponAssignment::create([
        'coupon_id' => $coupon->id,
        'user_id' => $user->id,
        'max_uses' => 2,
        'used' => 0,
        'assigned_at' => now(),
    ]);
    expect(eeEngine()->evaluate($coupon, $user)->isEligible)->toBeTrue();

    CouponTargeting::query()->where('coupon_id', $coupon->id)->update(['mode' => 'assignment_or_dynamic']);
    CouponAssignment::query()->where('coupon_id', $coupon->id)->update(['used' => 2]);

    $orResult = eeEngine()->evaluate($coupon->fresh(), $user);
    expect($orResult->isEligible)->toBeTrue();
});

it('treats active and redeemed claims as claimed', function () {
    $coupon = eeCoupon();
    $user = eeUser();
    eeTargeting($coupon, ['mode' => 'dynamic', 'rule_tree' => ['type' => 'not_claimed']]);

    expect(eeEngine()->evaluate($coupon, $user)->isEligible)->toBeTrue();

    $claim = CouponClaim::create([
        'coupon_id' => $coupon->id,
        'user_id' => $user->id,
        'status' => CouponClaimStatus::ACTIVE,
        'claimed_at' => now(),
    ]);
    $blocked = eeEngine()->evaluate($coupon, $user);
    expect($blocked->isEligible)->toBeFalse()
        ->and($blocked->failedRules[0]['type'])->toBe('not_claimed');

    CouponClaim::query()->whereKey($claim->id)->update(['status' => CouponClaimStatus::REDEEMED]);
    expect(eeEngine()->evaluate($coupon->fresh(), $user)->isEligible)->toBeFalse();

    CouponClaim::query()->whereKey($claim->id)->update(['status' => CouponClaimStatus::ACTIVE, 'expires_at' => now()->subDay()]);
    expect(eeEngine()->evaluate($coupon->fresh(), $user)->isEligible)->toBeTrue();

    CouponTargeting::query()->where('coupon_id', $coupon->id)->update([
        'rule_tree' => json_encode(['type' => 'claimed']),
    ]);
    expect(eeEngine()->evaluate($coupon->fresh(), $user)->isEligible)->toBeFalse();
});

it('matches the area rule against the user saved addresses only', function () {
    $user = eeUser();
    $coupon = eeCoupon();
    $country = Country::create(['name' => ['en' => 'Egypt', 'ar' => 'مصر'], 'phone_code' => '+20', 'status' => true]);
    $giza = Governorate::create(['country_id' => $country->id, 'name' => ['en' => 'Giza', 'ar' => 'الجيزة'], 'status' => true]);
    $cairo = Governorate::create(['country_id' => $country->id, 'name' => ['en' => 'Cairo', 'ar' => 'القاهرة'], 'status' => true]);
    $inactive = Governorate::create(['country_id' => $country->id, 'name' => ['en' => 'Asyut', 'ar' => 'أسيوط'], 'status' => false]);

    eeTargeting($coupon, ['mode' => 'dynamic', 'rule_tree' => ['type' => 'area_in', 'value' => [$giza->id, $inactive->id]]]);

    expect(eeEngine()->evaluate($coupon, $user)->isEligible)->toBeFalse();

    Address::create([
        'customer_id' => $user->id,
        'title' => 'Home',
        'address' => json_encode(['street' => 'Nile St']),
        'governorate_id' => $cairo->id,
    ]);
    expect(eeEngine()->evaluate($coupon, $user)->isEligible)->toBeFalse();

    Address::query()->update(['governorate_id' => $giza->id]);
    expect(eeEngine()->evaluate($coupon, $user)->isEligible)->toBeTrue();

    CouponTargeting::query()->where('coupon_id', $coupon->id)->update([
        'rule_tree' => json_encode(['type' => 'area_in', 'value' => ['1.5']]),
    ]);
    $malformed = eeEngine()->evaluate($coupon->fresh(), $user);
    expect($malformed->isEligible)->toBeFalse()
        ->and($malformed->failedRules[0]['reason'])->toBe('Malformed area_in rule value');
});

it('evaluates the email and registration-date rules', function () {
    $user = eeUser(['email' => 'user@example.test', 'created_at' => now()->subMonth()]);
    $coupon = eeCoupon();

    eeTargeting($coupon, ['mode' => 'dynamic', 'rule_tree' => ['type' => 'has_email']]);
    expect(eeEngine()->evaluate($coupon, $user)->isEligible)->toBeTrue();

    CouponTargeting::query()->where('coupon_id', $coupon->id)->update([
        'rule_tree' => json_encode(['type' => 'has_email', 'value' => false]),
    ]);
    expect(eeEngine()->evaluate($coupon->fresh(), $user)->isEligible)->toBeFalse();

    CouponTargeting::query()->where('coupon_id', $coupon->id)->update([
        'rule_tree' => json_encode(['type' => 'registered_after', 'value' => now()->subWeek()->toIso8601String()]),
    ]);
    expect(eeEngine()->evaluate($coupon->fresh(), $user)->isEligible)->toBeFalse();

    CouponTargeting::query()->where('coupon_id', $coupon->id)->update([
        'rule_tree' => json_encode(['type' => 'registered_before', 'value' => now()->subWeek()->toIso8601String()]),
    ]);
    expect(eeEngine()->evaluate($coupon->fresh(), $user)->isEligible)->toBeTrue();

    CouponTargeting::query()->where('coupon_id', $coupon->id)->update([
        'rule_tree' => json_encode(['type' => 'registered_after', 'value' => 'not-a-date']),
    ]);
    expect(eeEngine()->evaluate($coupon->fresh(), $user)->isEligible)->toBeFalse();
});

it('rebuilds customer metrics from completed paid orders only', function () {
    $user = eeUser();

    Order::create([
        'user_id' => $user->id,
        'name' => 'Mohammed',
        'user_phone' => '+201151410813',
        'status' => Order::ORDER_STATUS_COMPLETED,
        'payment_status' => Order::PAYMENT_STATUS_SUCCESS,
        'coupon' => 'SAVE10',
        'price' => 100,
        'total_price' => 100,
        'converted_total_price' => 100,
        'shipping_type' => 'local',
    ]);
    Order::create([
        'user_id' => $user->id,
        'name' => 'Mohammed',
        'user_phone' => '+201151410813',
        'status' => Order::ORDER_STATUS_COMPLETED,
        'payment_status' => Order::PAYMENT_STATUS_SUCCESS,
        'price' => 50,
        'total_price' => 50,
        'converted_total_price' => 50,
        'shipping_type' => 'local',
    ]);
    Order::create([
        'user_id' => $user->id,
        'name' => 'Mohammed',
        'user_phone' => '+201151410813',
        'status' => 'pending',
        'payment_status' => 'payment-pending',
        'price' => 999,
        'total_price' => 999,
        'converted_total_price' => 999,
        'shipping_type' => 'local',
    ]);

    $metrics = app(CustomerMetricsService::class)->rebuildForUser($user);

    expect($metrics->completed_orders)->toBe(2)
        ->and((float) $metrics->total_qualifying_order_value)->toBe(150.0)
        ->and($metrics->coupons_used)->toBe(1)
        ->and($metrics->first_order_at)->not->toBeNull()
        ->and($metrics->last_order_at)->not->toBeNull()
        ->and(app(CustomerMetricsService::class)->getMetrics($user)->user_id)->toBe($user->id);
});

it('lazily creates empty metrics without rebuilding', function () {
    $user = eeUser();

    $metrics = app(CustomerMetricsService::class)->ensureMetrics($user);

    expect($metrics->completed_orders)->toBe(0)
        ->and((float) $metrics->total_qualifying_order_value)->toBe(0.0)
        ->and($metrics->coupons_used)->toBe(0)
        ->and(CustomerMetrics::query()->where('user_id', $user->id)->count())->toBe(1);
});
