<?php

// B6c: review and coupon-assigned notifications and listeners.

use App\Enums\ItemType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Modules\Marketing\Events\CouponAssigned;
use Modules\Marketing\Models\Coupon;
use Modules\Marketing\Models\CouponAssignment;
use Modules\Marketing\Services\Coupon\CouponClaimRequirement;
use Modules\Notifications\Listeners\SendUserCouponAssignedNotification;
use Modules\Notifications\Listeners\SendUserReviewApprovedNotification;
use Modules\Notifications\Listeners\SendUserReviewRejectedNotification;
use Modules\Notifications\Notifications\UserCouponAssignedNotification;
use Modules\Notifications\Notifications\UserReviewApprovedNotification;
use Modules\Notifications\Notifications\UserReviewRejectedNotification;
use Modules\Product\Events\ReviewApproved;
use Modules\Product\Events\ReviewRejected;
use Modules\Product\Models\Product;
use Modules\Product\Models\Review;
use Modules\Users\Models\User;

uses(RefreshDatabase::class);

function rcnReview(string $type = 'user'): Review
{
    static $n = 0;
    $n++;
    $user = User::factory()->create(['type' => $type]);
    $product = Product::create([
        'name' => ['en' => "Notif product {$n}", 'ar' => "منتج {$n}"],
        'slug' => "notif-product-{$n}",
        'description' => ['en' => 'd', 'ar' => 'و'],
        'price' => 100,
        'quantity' => 5,
        'status' => true,
        'product_type' => 'simple',
        'item_type' => ItemType::PHYSICAL,
    ]);

    return Review::create(['user_id' => $user->id, 'product_id' => $product->id, 'comment' => 'c', 'rating' => 5]);
}

it('registers the listeners for the three events', function () {
    expect(Event::hasListeners(ReviewApproved::class))->toBeTrue()
        ->and(Event::hasListeners(ReviewRejected::class))->toBeTrue()
        ->and(Event::hasListeners(CouponAssigned::class))->toBeTrue();
});

it('notifies a customer when a review is approved', function () {
    Notification::fake();
    $review = rcnReview();

    (new SendUserReviewApprovedNotification)->handle(new ReviewApproved($review));

    Notification::assertSentTo($review->user, UserReviewApprovedNotification::class);
});

it('notifies a customer when a review is rejected', function () {
    Notification::fake();
    $review = rcnReview();

    (new SendUserReviewRejectedNotification)->handle(new ReviewRejected($review));

    Notification::assertSentTo($review->user, UserReviewRejectedNotification::class);
});

it('skips non-customer review authors', function () {
    Notification::fake();
    $review = rcnReview('admin');

    (new SendUserReviewApprovedNotification)->handle(new ReviewApproved($review));

    Notification::assertNothingSent();
});

it('builds the bilingual database payload for a review', function () {
    $review = rcnReview();
    $payload = (new UserReviewApprovedNotification($review))->toDatabase($review->user);

    expect($payload['icon'])->toBe('star')
        ->and($payload['resource_type'])->toBe('review')
        ->and($payload['resource_id'])->toBe($review->id)
        ->and($payload['action_url'])->toBe('/reviews/'.$review->id)
        ->and($payload['title']['en'])->toBe('Review approved')
        ->and($payload['title']['ar'])->not->toBe('')
        ->and($payload['message']['en'])->toContain($review->product->name);
    expect((new UserReviewApprovedNotification($review))->via($review->user))->toBe(['database', 'fcm', 'broadcast']);
});

it('stores and lists the notification end to end', function () {
    $review = rcnReview();
    $review->user->notify(new UserReviewRejectedNotification($review));

    $row = $review->user->notifications()->first();
    expect($row->type)->toBe('review.rejected')
        ->and($row->data['review_id'])->toBe($review->id);
});

it('notifies the assignee when a coupon is assigned and skips admins', function () {
    Notification::fake();
    $coupon = Coupon::create([
        'name' => ['en' => 'C', 'ar' => 'ك'],
        'discount_type' => 'percentage',
        'discount' => 10,
        'max_discount_amount' => 50,
        'start_date' => now()->subDay()->toDateString(),
        'end_date' => now()->addDays(5)->toDateString(),
        'status' => true,
    ]);
    $customer = User::factory()->create(['type' => 'user']);
    $admin = User::factory()->create(['type' => 'admin']);
    $a = CouponAssignment::forceCreate(['coupon_id' => $coupon->id, 'user_id' => $customer->id, 'max_uses' => 1]);
    $b = CouponAssignment::forceCreate(['coupon_id' => $coupon->id, 'user_id' => $admin->id, 'max_uses' => 1]);

    (new SendUserCouponAssignedNotification)->handle(new CouponAssigned($a));
    (new SendUserCouponAssignedNotification)->handle(new CouponAssigned($b));

    Notification::assertSentTo($customer, UserCouponAssignedNotification::class);
    Notification::assertNotSentTo($admin, UserCouponAssignedNotification::class);

    $payload = (new UserCouponAssignedNotification($a))->toDatabase($customer);
    expect($payload['coupon_id'])->toBe($coupon->id)
        ->and($payload['requires_claim'])->toBeFalse()
        ->and($payload['icon'])->toBe('tag');
});

it('reports claim requirement from targeting only', function () {
    expect(CouponClaimRequirement::forCoupon(null))->toBeFalse()
        ->and(CouponClaimRequirement::forCoupon((object) ['targeting' => (object) ['require_claim' => true]]))->toBeTrue();
});
