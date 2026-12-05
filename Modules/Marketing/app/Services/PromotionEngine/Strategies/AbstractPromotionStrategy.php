<?php

declare(strict_types=1);

namespace Modules\Marketing\Services\PromotionEngine\Strategies;

use Modules\Marketing\Models\Promotion;
use Modules\Marketing\Services\PromotionEngine\PromotionEvaluation;
use Modules\Order\Models\Cart;

/**
 * Parity port of legacy app/Services/General/PromotionEngine/Strategies/AbstractPromotionStrategy.php (all lines).
 */
abstract class AbstractPromotionStrategy
{
    // subtotal cents
    public function eligible(Promotion $promotion, Cart $cart, int $subtotal, PromotionEvaluation $evaluation): bool
    {
        if (! $promotion->isValid()) {
            return false;
        }

        // Eligibility should be based on matched subtotal (scope of the promotion)
        $minimumCents = (int) round(((float) ($promotion->minimum_order_amount ?? 0)) * 100);
        if ($evaluation->matchedSubtotalCents < $minimumCents) {
            return false;
        }

        return $promotion->isRequiredQuantityTrue($evaluation->matchedQuantity);
    }
}
