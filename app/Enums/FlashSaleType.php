<?php

namespace App\Enums;

use App\Enums\Concerns\ConstantValues;

// Parity port of Marvel\Enums\FlashSaleType (legacy packages/marvel/src/Enums/FlashSaleType.php).
// BenSampo Enum is not installed (ADR 0045), so this stays a constant class.
final class FlashSaleType
{
    use ConstantValues;

    public const PERCENTAGE = 'percentage';

    public const FIXED_RATE = 'fixed_rate';

    public const FINAL_PRICE = 'final_price';
}
