<?php

namespace Modules\Notifications\Providers;

use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Modules\Marketing\Events\CouponAssigned;
use Modules\Notifications\Listeners\SendUserCouponAssignedNotification;
use Modules\Notifications\Listeners\SendUserReviewApprovedNotification;
use Modules\Notifications\Listeners\SendUserReviewRejectedNotification;
use Modules\Product\Events\ReviewApproved;
use Modules\Product\Events\ReviewRejected;

// Parity of legacy app/Providers/EventServiceProvider.php lines 213-214 (CouponAssigned) and 245-249 (reviews).
class EventServiceProvider extends ServiceProvider
{
    protected $listen = [
        CouponAssigned::class => [
            SendUserCouponAssignedNotification::class,
        ],
        ReviewApproved::class => [
            SendUserReviewApprovedNotification::class,
        ],
        ReviewRejected::class => [
            SendUserReviewRejectedNotification::class,
        ],
    ];

    public function shouldDiscoverEvents(): bool
    {
        return false;
    }
}
