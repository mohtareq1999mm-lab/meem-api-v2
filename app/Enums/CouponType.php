<?php

namespace App\Enums;

use App\Enums\Concerns\ConstantValues;

// Parity port of Marvel\Enums\CouponType (legacy packages/marvel/src/Enums/CouponType.php).
// BenSampo Enum is not installed (ADR 0045), so this stays a constant class.
final class CouponType
{
    use ConstantValues;

    public const FIXED_COUPON = 'fixed_rate';

    public const PERCENTAGE_COUPON = 'percentage';

    public const FREE_SHIPPING_COUPON = 'free_shipping';
}
