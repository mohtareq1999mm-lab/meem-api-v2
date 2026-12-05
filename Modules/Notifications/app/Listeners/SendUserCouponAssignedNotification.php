<?php

namespace Modules\Notifications\Listeners;

use App\Enums\QueueName;
use App\Enums\UserType;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;
use Modules\Marketing\Events\CouponAssigned;
use Modules\Notifications\Notifications\UserCouponAssignedNotification;

// Parity port of legacy App\Listeners\SendUserCouponAssignedNotification (all lines).
class SendUserCouponAssignedNotification implements ShouldQueue
{
    public function viaQueue($event = null): string
    {
        return QueueName::high();
    }

    public function handle(CouponAssigned $event): void
    {
        $user = $event->assignment->user;

        if (! $user || $user->getAttribute('type') !== UserType::USER->value) {
            // Observable skip: non-customer assignees (e.g. admins) never receive coupon.assigned by design.
            Log::info('coupon.assigned.skipped_non_user', [
                'coupon_id' => $event->assignment->coupon_id,
                'assignment_id' => $event->assignment->getKey(),
                'user_id' => $event->assignment->user_id,
            ]);

            return;
        }

        $user->notify(new UserCouponAssignedNotification($event->assignment));
    }
}
