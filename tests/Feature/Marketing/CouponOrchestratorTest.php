<?php

// B8i3b2: coupon validation orchestrator — legacy app/Services/Coupon/CouponOrchestrator.php (227).

use App\Enums\CouponClaimStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Marketing\Models\Coupon;
use Modules\Marketing\Models\CouponAssignment;
use Modules\Marketing\Models\CouponClaim;
use Modules\Marketing\Models\CouponTargeting;
use Modules\Marketing\Models\CouponUsage;
use Modules\Marketing\Models\CustomerMetrics;
use Modules\Marketing\Services\Coupon\CouponOrchestrator;
use Modules\Users\Models\User;

uses(RefreshDatabase::class);

function coCoupon(array $overrides = []): Coupon
{
    static $n = 0;
    $n++;

    return Coupon::create(array_merge([
        'name' => ['en' => "Orchestrator coupon {$n}", 'ar' => "كوبون {$n}"],
        'code' => "ORCH{$n}",
        'discount' => 10,
        'discount_type' => 'fixed_rate',
        'status' => true,
        'start_date' => now()->subDay(),
        'end_date' => now()->addMonth(),
    ], $overrides));
}

function coUser(): User
{
    static $n = 0;
    $n++;

    return User::factory()->create(['type' => 'customer', 'email' => "co{$n}@example.test"]);
}

function coMetrics(User $user, array $overrides = []): CustomerMetrics
{
    return CustomerMetrics::query()->updateOrCreate(['user_id' => $user->id], array_merge([
        'completed_orders' => 0,
        'total_qualifying_order_value' => 0.00,
        'coupons_used' => 0,
        'computed_at' => now(),
    ], $overrides));
}

it('reports an unknown code as not found', function () {
    $result = CouponOrchestrator::validateByCode('NOPE', coUser());

    expect($result['valid'])->toBeFalse()
        ->and($result['reason'])->toBe('not_found')
        ->and($result['coupon'])->toBeNull();
});

it('accepts a plain public coupon for a user', function () {
    $coupon = coCoupon();
    $user = coUser();

    $result = CouponOrchestrator::validateByCode(strtolower($coupon->code), $user);

    expect($result['valid'])->toBeTrue()
        ->and($result['reason'])->toBeNull()
        ->and($result['coupon']->id)->toBe($coupon->id);
});

it('rejects a coupon the user already redeemed', function () {
    $coupon = coCoupon();
    $user = coUser();

    CouponUsage::create([
        'coupon_id' => $coupon->id,
        'user_id' => $user->id,
        'used_at' => now(),
    ]);

    $result = CouponOrchestrator::validate($coupon, $user);

    expect($result['valid'])->toBeFalse()
        ->and($result['reason'])->toBe('already_used');
});

it('requires an active claim when the targeting demands one', function () {
    $coupon = coCoupon();
    $user = coUser();
    CouponTargeting::create([
        'coupon_id' => $coupon->id,
        'mode' => 'dynamic',
        'require_claim' => true,
        'rule_tree' => null,
    ]);

    $missing = CouponOrchestrator::validate($coupon, $user);
    expect($missing['valid'])->toBeFalse()
        ->and($missing['reason'])->toBe('claim_required');

    CouponClaim::create([
        'coupon_id' => $coupon->id,
        'user_id' => $user->id,
        'status' => CouponClaimStatus::ACTIVE,
        'claimed_at' => now(),
    ]);
    expect(CouponOrchestrator::validate($coupon->fresh(), $user)['valid'])->toBeTrue();

    CouponClaim::query()->where('coupon_id', $coupon->id)->update([
        'status' => CouponClaimStatus::REDEEMED,
        'redeemed_at' => now(),
    ]);
    $redeemed = CouponOrchestrator::validate($coupon->fresh(), $user);
    expect($redeemed['valid'])->toBeFalse()
        ->and($redeemed['reason'])->toBe('already_used');
});

it('enforces the dynamic rule tree in dynamic mode', function () {
    $coupon = coCoupon();
    $user = coUser();
    CouponTargeting::create([
        'coupon_id' => $coupon->id,
        'mode' => 'dynamic',
        'require_claim' => false,
        'rule_tree' => ['type' => 'min_completed_orders', 'value' => 3],
    ]);
    coMetrics($user, ['completed_orders' => 1]);

    $result = CouponOrchestrator::validate($coupon, $user);
    expect($result['valid'])->toBeFalse()
        ->and($result['reason'])->toBe('not_eligible');

    coMetrics($user, ['completed_orders' => 5]);
    expect(CouponOrchestrator::validate($coupon->fresh(), $user)['valid'])->toBeTrue();
});

it('gates assignment mode on the assignment gate alone', function () {
    $coupon = coCoupon();
    $user = coUser();
    CouponTargeting::create(['coupon_id' => $coupon->id, 'mode' => 'assignment', 'require_claim' => false]);

    CouponAssignment::create([
        'coupon_id' => $coupon->id,
        'user_id' => coUser()->id,
        'max_uses' => 1,
        'used' => 0,
        'assigned_at' => now(),
    ]);

    $notAssigned = CouponOrchestrator::validate($coupon, $user);
    expect($notAssigned['valid'])->toBeFalse()
        ->and($notAssigned['reason'])->toBe('not_assigned');

    CouponAssignment::create([
        'coupon_id' => $coupon->id,
        'user_id' => $user->id,
        'max_uses' => 1,
        'used' => 0,
        'assigned_at' => now(),
    ]);
    expect(CouponOrchestrator::validate($coupon->fresh(), $user)['valid'])->toBeTrue();
});

it('keeps the public lifetime history authoritative for an assigned grant', function () {
    $coupon = coCoupon();
    $user = coUser();
    CouponTargeting::create(['coupon_id' => $coupon->id, 'mode' => 'assignment', 'require_claim' => false]);
    CouponAssignment::create([
        'coupon_id' => $coupon->id,
        'user_id' => $user->id,
        'max_uses' => 2,
        'used' => 0,
        'assigned_at' => now(),
    ]);
    CouponUsage::create([
        'coupon_id' => $coupon->id,
        'user_id' => $user->id,
        'used_at' => now(),
    ]);

    $result = CouponOrchestrator::validate($coupon, $user);

    expect($result['valid'])->toBeFalse()
        ->and($result['reason'])->toBe('already_used');
});

it('lets either path satisfy assignment_or_dynamic', function () {
    $coupon = coCoupon();
    $user = coUser();
    CouponTargeting::create([
        'coupon_id' => $coupon->id,
        'mode' => 'assignment_or_dynamic',
        'require_claim' => false,
        'rule_tree' => ['type' => 'min_completed_orders', 'value' => 10],
    ]);
    coMetrics($user, ['completed_orders' => 0]);

    expect(CouponOrchestrator::validate($coupon, $user)['valid'])->toBeFalse();

    CouponAssignment::create([
        'coupon_id' => $coupon->id,
        'user_id' => $user->id,
        'max_uses' => 1,
        'used' => 0,
        'assigned_at' => now(),
    ]);

    expect(CouponOrchestrator::validate($coupon->fresh(), $user)['valid'])->toBeTrue();

    CouponAssignment::query()->where('coupon_id', $coupon->id)->delete();
    coMetrics($user, ['completed_orders' => 11]);

    expect(CouponOrchestrator::validate($coupon->fresh(), $user)['valid'])->toBeTrue();
});

it('validates without a user for a public coupon', function () {
    $coupon = coCoupon();

    expect(CouponOrchestrator::validateByCode($coupon->code)['valid'])->toBeTrue();

    $disabled = coCoupon(['status' => false]);
    $result = CouponOrchestrator::validateByCode($disabled->code);
    expect($result['valid'])->toBeFalse()
        ->and($result['reason'])->toBe('disabled');
});
