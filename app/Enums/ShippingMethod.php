<?php

namespace App\Enums;

use App\Enums\Concerns\ConstantValues;

// Parity port of Marvel\Enums\ShippingMethod (legacy packages/marvel/src/Enums/ShippingMethod.php).
final class ShippingMethod
{
    use ConstantValues;

    public const SCHEDULED = 'SCHEDULED';

    public const FAST = 'FAST';
}
