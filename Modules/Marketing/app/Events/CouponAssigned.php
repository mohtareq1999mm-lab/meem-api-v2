<?php

namespace Modules\Marketing\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Modules\Marketing\Models\CouponAssignment;

// Parity port of legacy app/Events/CouponAssigned.php. The notification listener lands with B6.
class CouponAssigned
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public CouponAssignment $assignment,
    ) {}
}
