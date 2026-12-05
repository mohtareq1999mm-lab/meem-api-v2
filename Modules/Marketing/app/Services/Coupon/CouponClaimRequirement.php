<?php

namespace Modules\Marketing\Services\Coupon;

// Parity port of App\Services\Coupon\CouponClaimRequirement (legacy file, all lines).
// Source of truth: `coupon_targetings.require_claim`; never derived from targeting mode or assignments.
class CouponClaimRequirement
{
    public static function forCoupon($coupon): bool
    {
        $targeting = optional($coupon)->targeting;

        return (bool) optional($targeting)->require_claim;
    }
}
