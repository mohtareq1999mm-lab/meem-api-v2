<?php

// M8: site reviews parity port. Admin = legacy Rest/Routes.php lines 245-248;
// storefront list = routes/api.php line 129; authed store = line 331.

use App\Enums\Permission as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\Cms\Enums\SiteReviewStatus;
use Modules\Cms\Models\SiteReview;
use Modules\Users\Models\User;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function srAdmin(array $permissions = []): User
{
    $user = User::factory()->create(['type' => 'admin']);
    foreach ($permissions as $p) {
        Permission::findOrCreate($p, 'api');
        $user->givePermissionTo($p);
    }
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function srMake(User $user, array $o = []): SiteReview
{
    return SiteReview::create(array_merge([
        'user_id' => $user->id,
        'rating' => 5,
        'title' => 'Great',
        'comment' => 'Loved it',
        'status' => SiteReviewStatus::PENDING,
    ], $o));
}

it('rejects admin routes without a token and gates on legacy permissions', function () {
    $this->getJson('/api/v1/site-reviews')->assertUnauthorized();

    $author = User::factory()->create();
    $r = srMake($author);

    foreach ([
        ['GET', '/api/v1/site-reviews', P::VIEW_SITE_REVIEWS],
        ['GET', "/api/v1/site-reviews/{$r->id}", P::VIEW_SITE_REVIEWS],
        ['PATCH', "/api/v1/site-reviews/{$r->id}/approve", P::APPROVE_SITE_REVIEWS],
        ['PATCH', "/api/v1/site-reviews/{$r->id}/reject", P::REJECT_SITE_REVIEWS],
    ] as [$method, $uri, $perm]) {
        srAdmin();
        expect($this->json($method, $uri)->status())->toBe(403);
        srAdmin([$perm]);
        expect($this->json($method, $uri)->status())->not->toBe(403);
    }
});

it('lists with the 13-key envelope, status filter and limit clamp', function () {
    srAdmin([P::VIEW_SITE_REVIEWS]);
    $u = User::factory()->create();
    srMake($u);
    srMake($u, ['status' => SiteReviewStatus::APPROVED]);

    $all = $this->getJson('/api/v1/site-reviews')->assertOk();
    expect($all->json('data.total'))->toBe(2)
        ->and($all->json('data'))->toHaveKeys(['data', 'page', 'current_page', 'from', 'to', 'last_page', 'path', 'per_page', 'total', 'next_page_url', 'prev_page_url', 'last_page_url', 'first_page_url']);

    expect($this->getJson('/api/v1/site-reviews?status=approved')->json('data.total'))->toBe(1)
        ->and($this->getJson('/api/v1/site-reviews?status=all')->json('data.total'))->toBe(2)
        ->and($this->getJson('/api/v1/site-reviews?status=bogus')->json('data.total'))->toBe(2)
        ->and($this->getJson('/api/v1/site-reviews?limit=1')->json('data.data'))->toHaveCount(1)
        ->and($this->getJson('/api/v1/site-reviews?limit=0')->json('data.per_page'))->toBe(1)
        ->and($this->getJson('/api/v1/site-reviews?limit=500')->json('data.per_page'))->toBe(100);
});

it('shows a review with customer and moderator, 404 when missing, numeric ids only', function () {
    srAdmin([P::VIEW_SITE_REVIEWS]);
    $u = User::factory()->create();
    $r = srMake($u);

    $res = $this->getJson("/api/v1/site-reviews/{$r->id}")->assertOk();
    expect($res->json('data.customer.email'))->toBe($u->email)->and($res->json('data.moderator'))->toBeNull();

    $this->getJson('/api/v1/site-reviews/999')->assertNotFound();
    $this->getJson('/api/v1/site-reviews/abc')->assertNotFound();
});

it('approves and rejects only pending reviews, recording the moderator', function () {
    $admin = srAdmin([P::APPROVE_SITE_REVIEWS, P::REJECT_SITE_REVIEWS]);
    $u = User::factory()->create();
    $a = srMake($u);
    $b = srMake($u);

    $this->patchJson("/api/v1/site-reviews/{$a->id}/approve")->assertOk()->assertJsonPath('data.status', 'approved')->assertJsonPath('data.moderator.id', $admin->id);
    $this->patchJson("/api/v1/site-reviews/{$a->id}/approve")->assertNotFound();
    $this->patchJson("/api/v1/site-reviews/{$a->id}/reject")->assertNotFound();
    $this->patchJson("/api/v1/site-reviews/{$b->id}/reject")->assertOk()->assertJsonPath('data.status', 'rejected');
    $this->patchJson('/api/v1/site-reviews/999/approve')->assertNotFound();
});

it('creates a pending review for the authenticated user with 201 and validates', function () {
    $user = User::factory()->create();
    $this->postJson('/api/v1/general/site-reviews', [])->assertUnauthorized();

    Sanctum::actingAs($user, ['*'], 'sanctum');
    $res = $this->postJson('/api/v1/general/site-reviews', ['rating' => 4, 'comment' => 'Nice'])->assertCreated();

    expect($res->json('data.rating'))->toBe(4)
        ->and($res->json('data'))->not->toHaveKey('status')
        ->and(SiteReview::sole()->status)->toBe(SiteReviewStatus::PENDING)
        ->and(SiteReview::sole()->user_id)->toBe($user->id);

    $this->postJson('/api/v1/general/site-reviews', ['rating' => 6, 'comment' => 'x'])->assertUnprocessable()->assertJsonValidationErrors('rating');
    $this->postJson('/api/v1/general/site-reviews', ['rating' => 3])->assertUnprocessable()->assertJsonValidationErrors('comment');
    $this->postJson('/api/v1/general/site-reviews', ['rating' => 3, 'comment' => str_repeat('a', 2001)])->assertUnprocessable();
});

it('shows only approved reviews publicly and refreshes the cache on moderation', function () {
    $u = User::factory()->create();
    $pending = srMake($u);
    srMake($u, ['status' => SiteReviewStatus::APPROVED, 'comment' => 'Public one']);
    srMake($u, ['status' => SiteReviewStatus::REJECTED]);

    $list = $this->getJson('/api/v1/general/site-reviews')->assertOk();
    expect($list->json('data'))->toHaveCount(1)->and($list->json('data.0'))->not->toHaveKey('status');

    srAdmin([P::APPROVE_SITE_REVIEWS]);
    $this->patchJson("/api/v1/site-reviews/{$pending->id}/approve")->assertOk();
    expect($this->getJson('/api/v1/general/site-reviews')->json('data'))->toHaveCount(2);
});
