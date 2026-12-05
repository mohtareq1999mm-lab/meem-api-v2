<?php

declare(strict_types=1);

namespace Modules\Marketing\Services\PromotionEngine\Strategies;

use Modules\Marketing\Models\Promotion;
use Modules\Marketing\Services\PromotionEngine\Contracts\PromotionStrategy;
use Modules\Marketing\Services\PromotionEngine\Outcome\DiscountOutcome;
use Modules\Marketing\Services\PromotionEngine\Outcome\PromotionOutcome;
use Modules\Marketing\Services\PromotionEngine\PromotionEvaluation;
use Modules\Order\Models\Cart;

/**
 * Parity port of legacy app/Services/General/PromotionEngine/Strategies/FixedPromotionStrategy.php (all lines).
 */
class FixedPromotionStrategy extends AbstractPromotionStrategy implements PromotionStrategy
{
    public function eligible(Promotion $promotion, Cart $cart, int $subtotal, PromotionEvaluation $evaluation): bool
    {
        return parent::eligible($promotion, $cart, $subtotal, $evaluation);
    }

    public function computeOutcome(Promotion $promotion, Cart $cart, int $subtotal, PromotionEvaluation $evaluation): PromotionOutcome
    {
        // compute discount amount using promotion helper (returns decimal), convert to integer cents
        $amountDecimal = $promotion->discountAmount($evaluation->matchedSubtotalCents / 100.0, $evaluation->matchedQuantity);
        $amountCents = (int) round($amountDecimal * 100);

        return new DiscountOutcome($amountCents, $evaluation->matchedSubtotalCents);
    }
}
