<?php

namespace Modules\Marketing\Services\Coupon;

// Parity port of App\Services\Coupon\CouponClaimRequirement (legacy file, all lines).
// Source of truth: `coupon_targetings.require_claim`; never derived from targeting mode or assignments.
class CouponClaimRequirement
{
    public static function forCoupon($coupon): bool
    {
        $targeting = $coupon?->targeting ?? null;

        return (bool) ($targeting?->require_claim ?? false);
    }
}
