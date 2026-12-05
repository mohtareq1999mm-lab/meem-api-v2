<?php

namespace Modules\Notifications\Listeners;

use App\Enums\QueueName;
use App\Enums\UserType;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Notifications\Notifications\UserReviewRejectedNotification;
use Modules\Product\Events\ReviewRejected;

// Parity port of legacy App\Listeners\SendUserReviewRejectedNotification (all lines).
class SendUserReviewRejectedNotification implements ShouldQueue
{
    use InteractsWithQueue;

    public function viaQueue($event = null): string
    {
        return QueueName::high();
    }

    public function handle(ReviewRejected $event): void
    {
        $user = $event->review->user;
        if (! $user) {
            return;
        }
        if ($user->getAttribute('type') !== UserType::USER->value) {
            return;
        }
        $user->notify(new UserReviewRejectedNotification($event->review));
    }
}
