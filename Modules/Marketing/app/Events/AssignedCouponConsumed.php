<?php

declare(strict_types=1);

namespace Modules\Marketing\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

// Parity port of legacy app/Events/AssignedCouponConsumed.php (all 21 lines).
class AssignedCouponConsumed
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public $coupon,
        public $couponAssignment,
        public $user,
        public $order,
        public int $remainingUses,
        public $consumedAt,
    ) {}
}
