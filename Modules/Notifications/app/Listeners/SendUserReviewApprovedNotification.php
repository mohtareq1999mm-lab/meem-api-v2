<?php

namespace Modules\Notifications\Listeners;

use App\Enums\QueueName;
use App\Enums\UserType;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Notifications\Notifications\UserReviewApprovedNotification;
use Modules\Product\Events\ReviewApproved;

// Parity port of legacy App\Listeners\SendUserReviewApprovedNotification (all lines).
class SendUserReviewApprovedNotification implements ShouldQueue
{
    use InteractsWithQueue;

    public function viaQueue($event = null): string
    {
        return QueueName::high();
    }

    public function handle(ReviewApproved $event): void
    {
        $user = $event->review->user;
        if (! $user) {
            return;
        }
        if ($user->getAttribute('type') !== UserType::USER->value) {
            return;
        }
        $user->notify(new UserReviewApprovedNotification($event->review));
    }
}
