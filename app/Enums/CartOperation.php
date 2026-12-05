<?php

namespace App\Enums;

use App\Enums\Concerns\ConstantValues;

// Parity port of Marvel\Enums\CartOperation (legacy packages/marvel/src/Enums/CartOperation.php).
final class CartOperation
{
    use ConstantValues;

    public const INCREMENT = 'increment';

    public const DECREMENT = 'decrement';
}
