<?php

declare(strict_types=1);

namespace Modules\Marketing\Services\PromotionEngine\Outcome;

/**
 * Parity port of legacy app/Services/General/PromotionEngine/Outcome/DiscountOutcome.php (all lines).
 */
final class DiscountOutcome extends PromotionOutcome
{
    /** amount and baseAmount are expressed in integer cents */
    public function __construct(
        public readonly int $amountCents,
        public readonly int $baseAmountCents,
    ) {}
}
