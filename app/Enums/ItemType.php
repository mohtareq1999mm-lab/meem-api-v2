<?php

namespace App\Enums;

use App\Enums\Concerns\ConstantValues;

/**
 * Class ItemType
 * Describes the nature of a product and its fulfillment behavior.
 * This is NOT the product structure type (simple/variable) stored in product_type.
 */
final class ItemType
{
    use ConstantValues;

    public const PHYSICAL = 'PHYSICAL';

    public const DIGITAL = 'DIGITAL';
}
