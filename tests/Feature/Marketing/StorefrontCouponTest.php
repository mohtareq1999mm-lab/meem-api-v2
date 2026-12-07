<?php

// B2c: storefront coupons. Legacy routes/api.php line 90 (public catalog) and
// lines 269-272 (mine / available / apply / claim) with the legacy controllers
// General\CouponController, Services\General\CouponService, Coupon\CouponClaimService,
// Discovery\CouponDiscoveryPolicy and Distribution\Discovery\AvailableCouponsService.

use App\Enums\CouponClaimStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\Marketing\Models\Coupon;
use Modules\Marketing\Models\CouponAssignment;
use Modules\Marketing\Models\CouponClaim;
use Modules\Marketing\Models\CouponTargeting;
use Modules\Order\Models\Cart;
use Modules\Users\Models\User;

uses(RefreshDatabase::class);

function sfcpCoupon(array $overrides = []): Coupon
{
    static $n = 0;
    $n++;

    return Coupon::create(array_merge([
        'name' => ['en' => "Storefront coupon {$n}", 'ar' => "كوبون {$n}"],
        'code' => "SFCP{$n}",
        'discount' => 10,
        'discount_type' => 'fixed_rate',
        'status' => true,
        'start_date' => now()->subDay(),
        'end_date' => now()->addMonth(),
    ], $overrides));
}

function sfcpUser(): User
{
    static $n = 0;
    $n++;

    $user = User::factory()->create(['type' => 'customer', 'email' => "sfcp{$n}@example.test"]);
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function sfcpCart(User $user, float $total = 100): Cart
{
    return Cart::create(['user_id' => $user->id, 'status' => 'active', 'total_price' => $total]);
}

function sfcpTargeting(Coupon $coupon, array $overrides = []): CouponTargeting
{
    return CouponTargeting::create(array_merge([
        'coupon_id' => $coupon->id,
        'mode' => 'dynamic',
        'require_claim' => true,
        'rule_tree' => null,
    ], $overrides));
}

it('serves the public catalog to guests with codes hidden', function () {
    $coupon = sfcpCoupon();

    $response = $this->getJson('/api/v1/general/coupons')->assertOk();

    expect($response->json('success'))->toBeTrue();

    $row = collect($response->json('data'))->firstWhere('id', $coupon->id);
    expect($row)->not->toBeNull()
        ->and($row['code'])->toBeNull()
        ->and($row['visibility'])->toBe('public')
        ->and($row['eligible'])->toBeTrue()
        ->and($row['action'])->toBeNull();
});

it('rejects an unresolvable bearer token on the public catalog', function () {
    $this->withHeader('Authorization', 'Bearer not-a-real-token')
        ->getJson('/api/v1/general/coupons')
        ->assertUnauthorized();
});

it('filters and limits the public catalog', function () {
    $match = sfcpCoupon(['name' => ['en' => 'Zebra special', 'ar' => 'زيبرا']]);
    sfcpCoupon(['name' => ['en' => 'Something else', 'ar' => 'آخر']]);

    $rows = $this->getJson('/api/v1/general/coupons?search=Zebra&limit=1')->assertOk()->json('data');

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['id'])->toBe($match->id);
});

it('hides assignment-only coupons from the public catalog', function () {
    $user = sfcpUser();
    $coupon = sfcpCoupon(['is_public' => false]);
    CouponAssignment::create(['coupon_id' => $coupon->id, 'user_id' => $user->id, 'max_uses' => 1]);

    $ids = collect($this->getJson('/api/v1/general/coupons')->assertOk()->json('data'))->pluck('id');

    expect($ids)->not->toContain($coupon->id);
});

it('keeps publicly discoverable coupons with assignments listed', function () {
    $user = sfcpUser();
    $coupon = sfcpCoupon(['is_public' => true]);
    CouponAssignment::create(['coupon_id' => $coupon->id, 'user_id' => $user->id, 'max_uses' => 1]);

    $ids = collect($this->getJson('/api/v1/general/coupons')->assertOk()->json('data'))->pluck('id');

    expect($ids)->toContain($coupon->id);
});

it('requires a token on every authenticated customer coupon route', function () {
    $this->getJson('/api/v1/general/coupons/mine')->assertUnauthorized();
    $this->getJson('/api/v1/general/coupons/available')->assertUnauthorized();
    $this->postJson('/api/v1/general/coupons/apply', ['code' => 'X'])->assertUnauthorized();
    $this->postJson('/api/v1/general/coupons/1/claim')->assertUnauthorized();
});

it('returns the caller assignments and claims from my coupons', function () {
    $user = sfcpUser();
    $assigned = sfcpCoupon();
    $claimed = sfcpCoupon();

    CouponAssignment::create([
        'coupon_id' => $assigned->id,
        'user_id' => $user->id,
        'max_uses' => 3,
        'used' => 1,
        'assigned_at' => now()->subDay(),
    ]);
    CouponClaim::create([
        'coupon_id' => $claimed->id,
        'user_id' => $user->id,
        'status' => CouponClaimStatus::ACTIVE,
        'claimed_at' => now()->subHour(),
    ]);

    $data = $this->getJson('/api/v1/general/coupons/mine')->assertOk()->json('data');

    expect($data['assignments'])->toHaveCount(1)
        ->and($data['assignments'][0]['code'])->toBe($assigned->code)
        ->and($data['assignments'][0]['remaining'])->toBe(2)
        ->and($data['assignments'][0]['expired'])->toBeFalse()
        ->and($data['claims'])->toHaveCount(1)
        ->and($data['claims'][0]['code'])->toBe($claimed->code)
        ->and($data['claims'][0]['status'])->toBe('active');
});

it('lists eligible coupons on the available feed without leaking unclaimed codes', function () {
    $user = sfcpUser();
    $open = sfcpCoupon();
    $claimRequired = sfcpCoupon();
    sfcpTargeting($claimRequired);

    $body = $this->getJson('/api/v1/general/coupons/available')->assertOk()->json();

    $rows = collect($body['data']['data'])->keyBy('id');

    expect($rows->has($open->id))->toBeTrue()
        ->and($rows[$open->id]['code'])->toBe($open->code)
        ->and($rows[$open->id]['action'])->toBe('apply')
        ->and($rows->has($claimRequired->id))->toBeTrue()
        ->and($rows[$claimRequired->id]['code'])->toBeNull()
        ->and($rows[$claimRequired->id]['action'])->toBe('claim')
        ->and($rows[$claimRequired->id]['requires_claim'])->toBeTrue()
        ->and($body['data']['meta']['total'])->toBe(count($body['data']['data']));
});

it('applies a coupon to the cart and reports the second attempt as already applied', function () {
    $user = sfcpUser();
    sfcpCart($user, 100);
    $coupon = sfcpCoupon(['discount' => 10]);

    $first = $this->postJson('/api/v1/general/coupons/apply', ['code' => $coupon->code])->assertOk();
    expect($first->json('success'))->toBeTrue()
        ->and($first->json('data.coupon_discount'))->toEqual(10.0)
        ->and($first->json('data.total_price'))->toEqual(90.0);

    expect(Cart::where('user_id', $user->id)->value('coupon'))->toBe($coupon->code);

    $second = $this->postJson('/api/v1/general/coupons/apply', ['code' => $coupon->code])->assertOk();
    expect($second->json('data.already_applied'))->toBeTrue();
});

it('rejects apply without a code, without a cart, and for an unknown code', function () {
    $user = sfcpUser();

    $this->postJson('/api/v1/general/coupons/apply', [])->assertStatus(422);

    $noCart = $this->postJson('/api/v1/general/coupons/apply', ['code' => 'WHATEVER'])->assertStatus(400);
    expect($noCart->json('data.code'))->toBe('COUPON_NO_CART');

    sfcpCart($user);
    Sanctum::actingAs($user->fresh(), ['*'], 'sanctum');

    $unknown = $this->postJson('/api/v1/general/coupons/apply', ['code' => 'NOPE-CODE'])->assertStatus(400);
    expect($unknown->json('data.reason'))->toBe('not_found')
        ->and($unknown->json('data.code'))->toBe('COUPON_NOT_FOUND');
});

it('claims a coupon and rejects a second claim', function () {
    sfcpUser();
    $coupon = sfcpCoupon();
    sfcpTargeting($coupon);

    $first = $this->postJson("/api/v1/general/coupons/{$coupon->id}/claim")->assertCreated();
    expect($first->json('data.coupon_id'))->toBe($coupon->id)
        ->and($first->json('data.code'))->toBe($coupon->code)
        ->and($first->json('data.status'))->toBe('active')
        ->and($first->json('data.eligibility_snapshot'))->toBeNull();

    $second = $this->postJson("/api/v1/general/coupons/{$coupon->id}/claim")->assertStatus(409);
    expect($second->json('data.reason'))->toBe('already_claimed');
});

it('returns 404 for an unknown coupon and 409 when no claim is required', function () {
    sfcpUser();

    $this->postJson('/api/v1/general/coupons/999999/claim')->assertNotFound();

    $coupon = sfcpCoupon();
    sfcpTargeting($coupon, ['require_claim' => false]);

    $response = $this->postJson("/api/v1/general/coupons/{$coupon->id}/claim")->assertStatus(409);
    expect($response->json('data.reason'))->toBe('claim_not_required');
});

it('caps the available page size at the configured maximum', function () {
    sfcpUser();

    $body = $this->getJson('/api/v1/general/coupons/available?limit=50')->assertOk()->json();
    expect($body['data']['meta']['per_page'])->toBe(50);

    $this->getJson('/api/v1/general/coupons/available?limit=500')->assertStatus(422);
});
