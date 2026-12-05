<?php

namespace App\Enums;

use App\Enums\Concerns\ConstantValues;

// Parity port of Marvel\Enums\PromotionType (legacy packages/marvel/src/Enums/PromotionType.php).
// BenSampo Enum is not installed (ADR 0045), so this stays a constant class.
final class PromotionType
{
    use ConstantValues;

    public const PRICE = 'price';

    public const QTY = 'quantity';
}
