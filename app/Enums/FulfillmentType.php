<?php

namespace App\Enums;

use App\Enums\Concerns\ConstantValues;

// Parity port of Marvel\Enums\FulfillmentType (legacy packages/marvel/src/Enums/FulfillmentType.php).
final class FulfillmentType
{
    use ConstantValues;

    public const DELIVERY = 'delivery';

    public const PICKUP = 'pickup';
}
