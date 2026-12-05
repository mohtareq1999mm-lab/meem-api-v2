<?php

// B2a: coupons core parity port. Admin = legacy Rest/Routes.php apiResource('coupons').

use App\Enums\Permission as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\Marketing\Models\Coupon;
use Modules\Marketing\Models\CouponAssignment;
use Modules\Marketing\Models\CouponTargeting;
use Modules\Marketing\Services\Coupon\CouponCalculator;
use Modules\Marketing\Services\Coupon\CouponValidator;
use Modules\Marketing\Support\CouponCode;
use Modules\Users\Models\User;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function cpnAdmin(array $permissions = []): User
{
    $user = User::factory()->create(['type' => 'admin']);
    foreach ($permissions as $p) {
        Permission::findOrCreate($p, 'api');
        $user->givePermissionTo($p);
    }
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function cpnMake(array $overrides = []): Coupon
{
    static $i = 0;
    $i++;

    return Coupon::create(array_merge([
        'name' => ['en' => "Coupon {$i}", 'ar' => "كوبون {$i}"],
        'discount_type' => 'percentage',
        'discount' => 10,
        'max_discount_amount' => 50,
        'start_date' => now()->subDay()->toDateString(),
        'end_date' => now()->addDays(5)->toDateString(),
        'status' => true,
    ], $overrides));
}

function cpnPayload(array $overrides = []): array
{
    return array_merge([
        'name' => ['en' => 'Welcome', 'ar' => 'مرحبا'],
        'image-desktop' => UploadedFile::fake()->image('d.jpg'),
        'image-mobile' => UploadedFile::fake()->image('m.jpg'),
        'discount' => 15,
        'discount_type' => 'percentage',
        'max_discount_amount' => 40,
        'start_date' => now()->toDateString(),
        'end_date' => now()->addDays(3)->toDateString(),
        'limiter' => 5,
        'used' => 99,
        'code' => 'HACK',
    ], $overrides);
}

it('rejects the admin coupon routes without a token', function () {
    $this->getJson('/api/v1/coupons')->assertUnauthorized();
    $this->postJson('/api/v1/coupons', [])->assertUnauthorized();
    $this->getJson('/api/v1/coupons/1')->assertUnauthorized();
    $this->putJson('/api/v1/coupons/1', [])->assertUnauthorized();
    $this->deleteJson('/api/v1/coupons/1')->assertUnauthorized();
});

it('gates each coupon route on its legacy permission', function (string $method, string $uri, string $permission) {
    cpnAdmin();
    expect($this->json($method, $uri)->status())->toBe(403);

    cpnAdmin([$permission]);
    expect($this->json($method, $uri, [])->status())->not->toBe(403);
})->with([
    ['GET', '/api/v1/coupons', P::VIEW_COUPONS],
    ['POST', '/api/v1/coupons', P::CREATE_COUPON],
    ['GET', '/api/v1/coupons/1', P::VIEW_COUPONS],
    ['PUT', '/api/v1/coupons/1', P::UPDATE_COUPON],
    ['DELETE', '/api/v1/coupons/1', P::DELETE_COUPON],
]);

it('normalizes codes and generates code and slug on create', function () {
    $auto = cpnMake();
    $set = cpnMake(['code' => '  save10 ']);

    expect($auto->code)->toStartWith('COUPON_')
        ->and($auto->slug)->not->toBe('')
        ->and($set->code)->toBe('SAVE10')
        ->and(CouponCode::normalize(' ab '))->toBe('AB')
        ->and(Coupon::byCode('save10')->exists())->toBeTrue();

    expect(fn () => cpnMake(['code' => 'Save10']))->toThrow(InvalidArgumentException::class);
});

it('fails closed on invalid configuration', function () {
    expect(fn () => cpnMake(['discount' => 150]))->toThrow(InvalidArgumentException::class)
        ->and(fn () => cpnMake(['discount' => -1]))->toThrow(InvalidArgumentException::class)
        ->and(fn () => cpnMake(['limiter' => -1]))->toThrow(InvalidArgumentException::class)
        ->and(fn () => cpnMake(['end_date' => now()->subDays(3)->toDateString()]))->toThrow(InvalidArgumentException::class);
});

it('lists coupons with the 13-key envelope and filters', function () {
    cpnAdmin([P::VIEW_COUPONS]);
    $live = cpnMake();
    cpnMake(['status' => false]);
    cpnMake(['is_public' => true, 'limiter' => 3, 'used' => 3]);

    $response = $this->getJson('/api/v1/coupons')->assertOk();
    expect($response->json('data.total'))->toBe(3)
        ->and($response->json('data'))->toHaveKeys(['data', 'page', 'current_page', 'from', 'to', 'last_page', 'path', 'per_page', 'total', 'next_page_url', 'prev_page_url', 'last_page_url', 'first_page_url']);

    expect($this->getJson('/api/v1/coupons?active=1')->json('data.data.*.id'))->toBe([$live->id])
        ->and($this->getJson('/api/v1/coupons?inactive=1')->json('data.total'))->toBe(2)
        ->and($this->getJson('/api/v1/coupons?is_public=true')->json('data.total'))->toBe(1)
        ->and($this->getJson('/api/v1/coupons?search='.$live->code)->json('data.total'))->toBe(1)
        ->and($this->getJson('/api/v1/coupons?status=false')->json('data.total'))->toBe(1)
        ->and($this->getJson('/api/v1/coupons?has_assignments=true')->json('data.total'))->toBe(0);

    $this->getJson('/api/v1/coupons?limit=500')->assertUnprocessable();
    $this->getJson('/api/v1/coupons?date_from=2026-02-01&date_to=2026-01-01')->assertUnprocessable();
});

it('stores a coupon and strips system managed fields', function () {
    Storage::fake('coupons');
    cpnAdmin([P::CREATE_COUPON]);

    $response = $this->post('/api/v1/coupons', cpnPayload(), ['Accept' => 'application/json'])->assertCreated();

    $coupon = Coupon::first();
    expect($coupon->used)->toBe(0)
        ->and($coupon->code)->not->toBe('HACK')
        ->and($response->json('data.code'))->toBe($coupon->code)
        ->and($response->json('data.image.desktop'))->toBeString()
        ->and($response->json('data.audience.type'))->toBe('PUBLIC');
});

it('validates the store payload', function () {
    cpnAdmin([P::CREATE_COUPON]);

    $this->postJson('/api/v1/coupons', [])->assertUnprocessable()
        ->assertJsonValidationErrors(['name', 'discount', 'discount_type', 'start_date', 'end_date']);

    $this->postJson('/api/v1/coupons', cpnPayload(['max_discount_amount' => null]))
        ->assertUnprocessable()->assertJsonValidationErrors(['max_discount_amount']);
});

it('updates, shows by id or code, and deletes', function () {
    cpnAdmin([P::UPDATE_COUPON, P::VIEW_COUPONS, P::DELETE_COUPON]);
    $coupon = cpnMake();

    $this->putJson("/api/v1/coupons/{$coupon->id}", ['discount' => 25, 'max_discount_amount' => 60])->assertOk();
    expect((float) $coupon->fresh()->discount)->toBe(25.0);

    $this->putJson('/api/v1/coupons/999999', ['discount' => 25, 'max_discount_amount' => 60])->assertStatus(400);

    expect($this->getJson("/api/v1/coupons/{$coupon->id}")->json('data.id'))->toBe($coupon->id)
        ->and($this->getJson("/api/v1/coupons/{$coupon->code}")->json('data.id'))->toBe($coupon->id);
    $this->getJson('/api/v1/coupons/NOPE-NOPE')->assertNotFound();

    $this->deleteJson("/api/v1/coupons/{$coupon->id}")->assertOk();
    expect(Coupon::count())->toBe(0);
});

it('classifies the audience from assignments and targeting', function () {
    cpnAdmin([P::VIEW_COUPONS]);
    $coupon = cpnMake(['is_public' => true]);
    $user = User::factory()->create();
    CouponAssignment::create(['coupon_id' => $coupon->id, 'user_id' => $user->id, 'max_uses' => 2]);
    CouponTargeting::create(['coupon_id' => $coupon->id, 'mode' => 'dynamic', 'require_claim' => true]);

    $data = $this->getJson("/api/v1/coupons/{$coupon->id}")->assertOk()->json('data');

    expect($data['audience_type'])->toBe('PUBLIC_AND_ASSIGNED_AND_TARGETED')
        ->and($data['is_assigned'])->toBeTrue()
        ->and($data['targeting_mode'])->toBe('dynamic')
        ->and($data['assignments'][0]['remaining'])->toBe(2)
        ->and($data['targeting']['require_claim'])->toBeTrue();
});

it('validates and calculates coupons', function () {
    $ok = cpnMake();
    $off = cpnMake(['status' => false]);
    $expired = cpnMake(['start_date' => now()->subDays(5)->toDateString(), 'end_date' => now()->subDay()->toDateString()]);
    $spent = cpnMake(['limiter' => 1, 'used' => 1]);

    expect(CouponValidator::validate($ok)['valid'])->toBeTrue()
        ->and(CouponValidator::validate($off)['reason'])->toBe('disabled')
        ->and(CouponValidator::validate($expired)['reason'])->toBe('expired')
        ->and(CouponValidator::validate($spent)['reason'])->toBe('usage_limit_reached')
        ->and(CouponValidator::validateByCode('nope')['reason'])->toBe('not_found');

    $fixed = cpnMake(['discount_type' => 'fixed_rate', 'discount' => 30, 'max_discount_amount' => null]);
    $ship = cpnMake(['discount_type' => 'free_shipping', 'discount' => 0]);

    expect(CouponCalculator::calculate($ok, 1000)['discountAmount'])->toBe(50.0)
        ->and(CouponCalculator::calculate($fixed, 20)['finalPrice'])->toBe(0.0)
        ->and(CouponCalculator::calculate($ship, 100)['freeShipping'])->toBeTrue();
});
