<?php

declare(strict_types=1);

namespace Modules\Marketing\Services;

use Illuminate\Support\Collection;
use Modules\Marketing\Models\Promotion;
use Modules\Marketing\Services\PromotionEngine\PromotionEligibilityResolver;
use Modules\Marketing\Services\PromotionEngine\PromotionResult;
use Modules\Order\Models\Cart;

/**
 * Parity port of the eligibility half of legacy app/Services/General/PromotionService.php
 * (lines 28-54, 218-225, 326-339). The checkout-coupled half — applySelectedPromotion,
 * clearPromotionFromCart, increment/decrementUsage, gift availability guards and
 * CheckoutTotals — belongs to the checkout ticket and lands there (B8a deviation 4).
 */
class PromotionService
{
    public function __construct(
        private PromotionEligibilityResolver $resolver,
    ) {}

    public function eligiblePromotions(Cart $cart): Collection
    {
        $cart->load(['items.product', 'items.productVariant']);

        $subtotal = $this->subtotal($cart);
        $subtotalCents = (int) round((float) $subtotal * 100);
        $promotions = Promotion::valid()
            ->with([
                'products:id',
                'giftProducts:id,name,sku,product_type,stock_quantity,reserved_quantity',
                'giftProducts.variations:id,product_id,stock_quantity,reserved_quantity,price,height,width,length,weight',
                'giftProducts.variations.attributeProducts.attributeValue.attribute',
            ])
            ->get();

        return $this->resolver->eligible($cart, $promotions, $subtotalCents);
    }

    public function eligiblePromotionsPayload(Cart $cart): array
    {
        return [
            'eligible_promotions' => $this->eligiblePromotions($cart)
                ->map(fn (PromotionResult $result) => $result->toArray())
                ->values()
                ->all(),
        ];
    }

    public function hasEligiblePromotion(Cart $cart): bool
    {
        if ($cart->items->isEmpty()) {
            return false;
        }

        return $this->eligiblePromotions($cart)->isNotEmpty();
    }

    private function subtotal(Cart $cart): float
    {
        return round((float) $cart->items
            ->reject(fn ($item) => (bool) ($item->is_gift ?? false))
            ->sum(function ($item) {
                $baseLineTotal = ((float) ($item->price ?? 0)) * ((int) ($item->quantity ?? 0));

                if ($baseLineTotal > 0) {
                    return $baseLineTotal;
                }

                return (float) ($item->total_price ?? 0);
            }), 2);
    }
}
