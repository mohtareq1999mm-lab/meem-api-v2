<?php

declare(strict_types=1);

namespace Modules\Marketing\Services\PromotionEngine\Strategies;

use Modules\Marketing\Models\Promotion;
use Modules\Marketing\Services\PromotionEngine\Contracts\PromotionStrategy;
use Modules\Marketing\Services\PromotionEngine\DTOs\GiftItem;
use Modules\Marketing\Services\PromotionEngine\Outcome\GiftOutcome;
use Modules\Marketing\Services\PromotionEngine\Outcome\PromotionOutcome;
use Modules\Marketing\Services\PromotionEngine\PromotionEvaluation;
use Modules\Order\Models\Cart;
use Modules\Product\Models\Product;

/**
 * Parity port of legacy app/Services/General/PromotionEngine/Strategies/GiftPromotionStrategy.php (all lines).
 */
class GiftPromotionStrategy extends AbstractPromotionStrategy implements PromotionStrategy
{
    public function eligible(Promotion $promotion, Cart $cart, int $subtotal, PromotionEvaluation $evaluation): bool
    {
        return parent::eligible($promotion, $cart, $subtotal, $evaluation)
            && $promotion->giftProducts->isNotEmpty();
    }

    public function computeOutcome(Promotion $promotion, Cart $cart, int $subtotal, PromotionEvaluation $evaluation): PromotionOutcome
    {
        $giftItems = $promotion->giftProducts
            ->map(function ($product) {
                $variantId = (int) ($product->pivot->product_variant_id ?? 0);
                $variant = $variantId ? $this->resolveVariant($product, $variantId) : null;

                if ($variantId && (! $variant || (int) ($variant->available_stock ?? 0) <= 0)) {
                    return null;
                }

                if (! $variantId && ! $this->hasAvailableStock($product)) {
                    return null;
                }

                $quantity = max(1, (int) ($product->pivot->quantity ?? 1));
                $variantPayload = $variant ? $this->variantPayload($variant, $product) : null;

                return new GiftItem(
                    (int) $product->id,
                    $variantId > 0 ? $variantId : null,
                    $variantPayload,
                    (string) $product->name,
                    (string) $product->sku,
                    $product->getFirstMediaUrl('products'),
                    $quantity,
                    0,
                    true
                );
            })
            ->filter()
            ->values()
            ->all();

        return new GiftOutcome($giftItems);
    }

    private function hasAvailableStock(Product $product): bool
    {
        if ($product->isSimple()) {
            return (int) ($product->available_stock ?? 0) > 0;
        }

        if ($product->relationLoaded('variations')) {
            return $product->variations
                ->contains(fn ($variant) => (int) ($variant->available_stock ?? 0) > 0);
        }

        return $product->variations()
            ->whereRaw('(COALESCE(stock_quantity, 0) - COALESCE(reserved_quantity, 0)) > 0')
            ->exists();
    }

    private function resolveVariant(Product $product, int $variantId)
    {
        if ($product->relationLoaded('variations')) {
            return $product->variations->firstWhere('id', $variantId);
        }

        return $product->variations()->whereKey($variantId)->first();
    }

    private function variantPayload($variant, Product $product): array
    {
        $attributes = [];
        if (isset($variant->attributeProducts)) {
            $attributes = $variant->attributeProducts->map(function ($attrProduct) {
                return [
                    'attribute_name' => optional(optional($attrProduct->attributeValue)->attribute)->name,
                    'value' => optional($attrProduct->attributeValue)->value,
                ];
            })->values()->all();
        }

        return [
            'id' => $variant->id,
            'price' => $variant->price ?? null,
            'current_price' => 0,
            'height' => $variant->height ?? null,
            'width' => $variant->width ?? null,
            'length' => $variant->length ?? null,
            'weight' => $variant->weight ?? null,
            'available_stock' => $variant->available_stock ?? null,
            'attributes' => $attributes,
        ];
    }
}
