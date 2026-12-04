<?php

namespace App\Enums;

use App\Enums\Concerns\ConstantValues;

/**
 * Class RoleType
 */
final class DiscountType
{
    use ConstantValues;

    public const PERCENTAGE = 'percentage';

    public const FIXED_RATE = 'fixed_rate';

    public const FREE_SHIPPING = 'free_shipping';
}
