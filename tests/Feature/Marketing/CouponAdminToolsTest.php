<?php

// B2b: coupon assignments, rule catalog, configuration helpers and targeting (admin).

use App\Enums\Permission as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\Marketing\Models\Coupon;
use Modules\Marketing\Models\CouponAssignment;
use Modules\Marketing\Models\CouponTargeting;
use Modules\Marketing\Services\Coupon\CouponAssignmentValidator;
use Modules\Marketing\Services\Coupon\RuleTreeValidator;
use Modules\Users\Models\User;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function cpnbAdmin(array $permissions = []): User
{
    $user = User::factory()->create(['type' => 'admin']);
    foreach ($permissions as $p) {
        Permission::findOrCreate($p, 'api');
        $user->givePermissionTo($p);
    }
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function cpnbCoupon(array $overrides = []): Coupon
{
    static $i = 0;
    $i++;

    return Coupon::create(array_merge([
        'name' => ['en' => "Tool {$i}", 'ar' => "أداة {$i}"],
        'discount_type' => 'percentage',
        'discount' => 10,
        'max_discount_amount' => 50,
        'start_date' => now()->subDay()->toDateString(),
        'end_date' => now()->addDays(5)->toDateString(),
        'status' => true,
    ], $overrides));
}

it('rejects the coupon tool routes without a token', function () {
    $this->getJson('/api/v1/coupons/1/assignments')->assertUnauthorized();
    $this->getJson('/api/v1/coupons/rules')->assertUnauthorized();
    $this->postJson('/api/v1/coupons/validate-configuration', [])->assertUnauthorized();
    $this->getJson('/api/v1/coupons/1/targeting')->assertUnauthorized();
});

it('gates the assignment routes on their legacy permission', function (string $method, string $uri, string $permission) {
    cpnbAdmin();
    expect($this->json($method, $uri)->status())->toBe(403);

    cpnbAdmin([$permission]);
    expect($this->json($method, $uri, [])->status())->not->toBe(403);
})->with([
    ['GET', '/api/v1/coupons/1/assignments', P::VIEW_COUPON_ASSIGNMENTS],
    ['POST', '/api/v1/coupons/1/assignments', P::CREATE_COUPON_ASSIGNMENT],
    ['GET', '/api/v1/coupons/1/assignments/1', P::VIEW_COUPON_ASSIGNMENTS],
    ['PUT', '/api/v1/coupons/1/assignments/1', P::UPDATE_COUPON_ASSIGNMENT],
    ['DELETE', '/api/v1/coupons/1/assignments/1', P::DELETE_COUPON_ASSIGNMENT],
]);

it('assigns a coupon, lists it and blocks duplicates', function () {
    cpnbAdmin([P::CREATE_COUPON_ASSIGNMENT, P::VIEW_COUPON_ASSIGNMENTS]);
    $coupon = cpnbCoupon();
    $user = User::factory()->create();

    $this->postJson("/api/v1/coupons/{$coupon->id}/assignments", [])
        ->assertUnprocessable()->assertJsonValidationErrors(['user_id', 'max_uses']);
    $this->postJson("/api/v1/coupons/{$coupon->id}/assignments", [
        'user_id' => $user->id, 'max_uses' => 2, 'expires_at' => now()->subDay()->toDateTimeString(),
    ])->assertUnprocessable()->assertJsonValidationErrors(['expires_at']);

    $created = $this->postJson("/api/v1/coupons/{$coupon->id}/assignments", [
        'user_id' => $user->id, 'max_uses' => 2,
    ])->assertCreated();
    expect($created->json('data.user_id'))->toBe($user->id)
        ->and($created->json('data.max_uses'))->toBe(2)
        ->and($created->json('data.user.email'))->toBe($user->email);

    $this->postJson("/api/v1/coupons/{$coupon->id}/assignments", [
        'user_id' => $user->id, 'max_uses' => 1,
    ])->assertStatus(409);

    $this->postJson('/api/v1/coupons/999999/assignments', [
        'user_id' => $user->id, 'max_uses' => 1,
    ])->assertNotFound();

    $list = $this->getJson("/api/v1/coupons/{$coupon->id}/assignments")->assertOk();
    expect($list->json('data.total'))->toBe(1)
        ->and($list->json('data.data.0.id'))->toBe($created->json('data.id'));
});

it('shows, updates and deletes an assignment', function () {
    cpnbAdmin([P::VIEW_COUPON_ASSIGNMENTS, P::UPDATE_COUPON_ASSIGNMENT, P::DELETE_COUPON_ASSIGNMENT]);
    $coupon = cpnbCoupon();
    $other = cpnbCoupon();
    $assignment = CouponAssignment::create(['coupon_id' => $coupon->id, 'user_id' => User::factory()->create()->id, 'max_uses' => 3]);
    $assignment->update(['used' => 2]);

    $this->getJson("/api/v1/coupons/{$coupon->id}/assignments/{$assignment->id}")->assertOk();
    $this->getJson("/api/v1/coupons/{$other->id}/assignments/{$assignment->id}")->assertNotFound();

    $this->putJson("/api/v1/coupons/{$coupon->id}/assignments/{$assignment->id}", ['max_uses' => 1])->assertStatus(422);
    $this->putJson("/api/v1/coupons/{$coupon->id}/assignments/{$assignment->id}", ['max_uses' => 5])->assertOk();
    expect($assignment->fresh()->max_uses)->toBe(5);

    $this->deleteJson("/api/v1/coupons/{$coupon->id}/assignments/{$assignment->id}")->assertStatus(409);

    $assignment->update(['used' => 0]);
    $this->deleteJson("/api/v1/coupons/{$other->id}/assignments/{$assignment->id}")->assertNotFound();
    $this->deleteJson("/api/v1/coupons/{$coupon->id}/assignments/{$assignment->id}")->assertOk();
    expect(CouponAssignment::count())->toBe(0);
});

it('validates a user against assignments', function () {
    $coupon = cpnbCoupon();
    $user = User::factory()->create();

    expect(CouponAssignmentValidator::validate($coupon, $user))->toBe(['has_assignments' => false, 'valid' => true]);

    $assignment = CouponAssignment::create(['coupon_id' => $coupon->id, 'user_id' => User::factory()->create()->id, 'max_uses' => 1]);
    expect(CouponAssignmentValidator::validate($coupon, $user)['reason'])->toBe('not_assigned');

    $mine = CouponAssignment::create(['coupon_id' => $coupon->id, 'user_id' => $user->id, 'max_uses' => 1]);
    expect(CouponAssignmentValidator::validate($coupon, $user)['valid'])->toBeTrue();

    $mine->update(['used' => 1]);
    expect(CouponAssignmentValidator::validate($coupon, $user)['reason'])->toBe('usage_quota_exceeded');

    $mine->update(['used' => 0, 'expires_at' => now()->subHour()]);
    expect(CouponAssignmentValidator::validate($coupon, $user)['reason'])->toBe('assignment_expired')
        ->and($assignment->id)->not->toBe($mine->id);
});

it('serves the static rule catalog before the coupon show route', function () {
    cpnbAdmin();
    $this->getJson('/api/v1/coupons/rules')->assertForbidden();

    cpnbAdmin([P::VIEW_COUPONS]);
    $data = $this->getJson('/api/v1/coupons/rules')->assertOk()->json('data');

    expect($data['rules'])->toHaveCount(17)
        ->and($data['rules'][0]['type'])->toBe('min_completed_orders')
        ->and($data['rule_tree']['max_depth'])->toBe(10)
        ->and($data['rule_tree']['operators'])->toBe(['AND', 'OR']);
});

it('validates rule trees fail closed', function () {
    expect(RuleTreeValidator::validate(null)['valid'])->toBeTrue()
        ->and(RuleTreeValidator::validate(['type' => 'min_total_spend', 'value' => '10.5'])['valid'])->toBeTrue()
        ->and(RuleTreeValidator::validate(['operator' => 'OR', 'rules' => [['type' => 'claimed'], ['type' => 'has_email', 'value' => false]]])['valid'])->toBeTrue()
        ->and(RuleTreeValidator::validate(['type' => 'nope'])['valid'])->toBeFalse()
        ->and(RuleTreeValidator::validate(['operator' => 'XOR', 'rules' => [['type' => 'claimed']]])['valid'])->toBeFalse()
        ->and(RuleTreeValidator::validate(['operator' => 'AND', 'rules' => []])['valid'])->toBeFalse()
        ->and(RuleTreeValidator::validate(['foo' => 'bar'])['valid'])->toBeFalse()
        ->and(RuleTreeValidator::validate(['type' => 'min_completed_orders', 'value' => -1])['valid'])->toBeFalse()
        ->and(RuleTreeValidator::validate(['type' => 'area_in', 'value' => [1, '2']])['valid'])->toBeTrue()
        ->and(RuleTreeValidator::validate(['type' => 'area_in', 'value' => [1.5]])['valid'])->toBeFalse()
        ->and(RuleTreeValidator::validate(['type' => 'first_order_after', 'value' => 'not a date'])['valid'])->toBeFalse()
        ->and(RuleTreeValidator::validate(['type' => 'has_email', 'value' => 'yes'])['valid'])->toBeFalse();

    $deep = ['type' => 'claimed'];
    for ($i = 0; $i < 12; $i++) {
        $deep = ['operator' => 'AND', 'rules' => [$deep]];
    }
    expect(RuleTreeValidator::validate($deep)['valid'])->toBeFalse();
});

it('upserts, shows and deletes targeting', function () {
    cpnbAdmin([P::VIEW_COUPONS, P::UPDATE_COUPON, P::COUPONS_TARGETING_SHOW, P::COUPONS_TARGETING_UPDATE, P::COUPONS_TARGETING_DELETE]);
    $coupon = cpnbCoupon();

    $this->getJson("/api/v1/coupons/{$coupon->id}/targeting")->assertNotFound();
    $this->deleteJson("/api/v1/coupons/{$coupon->id}/targeting")->assertNotFound();
    $this->getJson('/api/v1/coupons/999999/targeting')->assertNotFound();

    $this->putJson("/api/v1/coupons/{$coupon->id}/targeting", [])
        ->assertUnprocessable()->assertJsonValidationErrors(['mode', 'require_claim']);
    $this->putJson("/api/v1/coupons/{$coupon->id}/targeting", [
        'mode' => 'dynamic', 'require_claim' => true, 'rule_tree' => ['type' => 'nope'],
    ])->assertStatus(422)->assertJsonPath('data.errors.0', 'Unknown rule type: nope.');
    expect(CouponTargeting::count())->toBe(0);

    $this->putJson("/api/v1/coupons/{$coupon->id}/targeting", [
        'mode' => 'dynamic', 'require_claim' => true, 'max_claims' => 10,
        'rule_tree' => ['type' => 'min_completed_orders', 'value' => 2],
    ])->assertOk()->assertJsonPath('data.mode', 'dynamic');

    $this->putJson("/api/v1/coupons/{$coupon->id}/targeting", [
        'mode' => 'assignment', 'require_claim' => false,
    ])->assertOk();
    expect(CouponTargeting::count())->toBe(1)
        ->and(CouponTargeting::first()->mode)->toBe('assignment')
        ->and(CouponTargeting::first()->max_claims)->toBeNull();

    $this->getJson("/api/v1/coupons/{$coupon->id}/targeting")->assertOk()->assertJsonPath('data.mode', 'assignment');
    $this->deleteJson("/api/v1/coupons/{$coupon->id}/targeting")->assertOk();
    expect(CouponTargeting::count())->toBe(0);
});

it('requires update or create coupon permission to write targeting', function () {
    cpnbAdmin([P::VIEW_COUPONS, P::COUPONS_TARGETING_UPDATE, P::COUPONS_TARGETING_DELETE]);
    $coupon = cpnbCoupon();

    $this->putJson("/api/v1/coupons/{$coupon->id}/targeting", ['mode' => 'dynamic', 'require_claim' => false])->assertForbidden();
    $this->deleteJson("/api/v1/coupons/{$coupon->id}/targeting")->assertForbidden();
});

it('validates a coupon configuration', function () {
    cpnbAdmin([P::VIEW_COUPONS, P::COUPONS_VALIDATE_CONFIG]);

    $this->postJson('/api/v1/coupons/validate-configuration', [])->assertUnprocessable();

    $bad = $this->postJson('/api/v1/coupons/validate-configuration', ['coupon_type' => 'public', 'max_uses_per_user' => 3])->assertOk();
    expect($bad->json('success'))->toBeFalse()
        ->and($bad->json('data.valid'))->toBeFalse()
        ->and($bad->json('data.errors.0.field'))->toBe('max_uses_per_user');

    $warn = $this->postJson('/api/v1/coupons/validate-configuration', ['coupon_type' => 'public', 'limiter' => 5000])->assertOk();
    expect($warn->json('data.valid'))->toBeTrue()
        ->and($warn->json('data.warnings.0.field'))->toBe('limiter');

    $assigned = $this->postJson('/api/v1/coupons/validate-configuration', ['coupon_type' => 'assigned'])->assertOk();
    expect($assigned->json('data.warnings.0.field'))->toBe('limiter');
});

it('describes usage and suggests fixes', function () {
    cpnbAdmin([P::VIEW_COUPONS, P::COUPONS_USAGE_INFO, P::COUPONS_SUGGEST_FIX]);
    $coupon = cpnbCoupon(['limiter' => 10]);

    $info = $this->getJson("/api/v1/coupons/{$coupon->id}/usage-info")->assertOk()->json('data');
    expect($info['coupon_type'])->toBe('public')
        ->and($info['remaining_capacity'])->toBe(10)
        ->and($info['assignment_info'])->toBeNull();

    $this->getJson('/api/v1/coupons/999999/usage-info')->assertNotFound();
    $this->postJson("/api/v1/coupons/{$coupon->id}/suggest-fix", ['desired_behavior' => 'bogus'])
        ->assertStatus(400)->assertJsonPath('data.allowed_values', ['multi_use_per_user', 'single_use_per_user']);

    $multi = $this->postJson("/api/v1/coupons/{$coupon->id}/suggest-fix", ['desired_behavior' => 'multi_use_per_user'])->assertOk();
    expect($multi->json('data.recommended_action'))->toBe('convert_to_assigned')
        ->and($multi->json('data.available_actions.0.path'))->toBe("/api/v1/coupons/{$coupon->id}/assignments");

    $single = $this->postJson("/api/v1/coupons/{$coupon->id}/suggest-fix", ['desired_behavior' => 'single_use_per_user'])->assertOk();
    expect($single->json('data.recommended_action'))->toBe('no_change_needed');

    CouponAssignment::create(['coupon_id' => $coupon->id, 'user_id' => User::factory()->create()->id, 'max_uses' => 1]);
    $up = $this->postJson("/api/v1/coupons/{$coupon->id}/suggest-fix", ['desired_behavior' => 'multi_use_per_user'])->assertOk();
    expect($up->json('data.recommended_action'))->toBe('update_assignments');

    $after = $this->getJson("/api/v1/coupons/{$coupon->id}/usage-info")->json('data');
    expect($after['coupon_type'])->toBe('assigned')
        ->and($after['assignment_info']['total_assignments'])->toBe(1);
});
