<?php

namespace App\Enums;

use App\Enums\Concerns\ConstantValues;

// Parity port of Marvel\Enums\PromotionMountType (legacy packages/marvel/src/Enums/PromotionMountType.php).
// BenSampo Enum is not installed (ADR 0045), so this stays a constant class.
final class PromotionMountType
{
    use ConstantValues;

    public const FIXED_RATE = 'fixed_rate';

    public const PERCENTAGE = 'percentage';

    public const GIFT = 'gift';
}
