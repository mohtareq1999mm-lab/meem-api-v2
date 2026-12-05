<?php

declare(strict_types=1);

namespace Modules\Marketing\Services\PromotionEngine\Contracts;

use Modules\Marketing\Models\Promotion;
use Modules\Marketing\Services\PromotionEngine\Outcome\PromotionOutcome;
use Modules\Marketing\Services\PromotionEngine\PromotionEvaluation;
use Modules\Order\Models\Cart;

/**
 * Parity port of legacy app/Services/General/PromotionEngine/Contracts/PromotionStrategy.php (all lines).
 */
interface PromotionStrategy
{
    // Determine eligibility using the evaluation (read-only)
    // `subtotal` provided in integer cents
    public function eligible(Promotion $promotion, Cart $cart, int $subtotalCents, PromotionEvaluation $evaluation): bool;

    // Compute read-only outcome (DiscountOutcome or GiftOutcome). Amounts in outcomes must be integer cents.
    public function computeOutcome(Promotion $promotion, Cart $cart, int $subtotalCents, PromotionEvaluation $evaluation): PromotionOutcome;
}
