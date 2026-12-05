<?php

namespace App\Enums;

// Parity port of App\Enums\CouponClaimStatus (legacy app/Enums/CouponClaimStatus.php, all lines).
enum CouponClaimStatus: string
{
    case ACTIVE = 'active';
    case EXPIRED = 'expired';
    case REDEEMED = 'redeemed';
}
