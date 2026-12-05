<?php

namespace Modules\Marketing\Events\Coupons;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Modules\Marketing\Models\Coupon;

// Parity port of legacy app/Events/Coupons/CouponLifecycleEvent.php. Distribution listeners land with B2c.
abstract class CouponLifecycleEvent implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly Coupon $coupon,
    ) {}
}
