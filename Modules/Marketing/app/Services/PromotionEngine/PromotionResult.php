<?php

namespace Modules\Marketing\Services\PromotionEngine;

use Modules\Marketing\Models\Promotion;
use Modules\Marketing\Services\PromotionEngine\DTOs\GiftItem;

/**
 * Parity port of legacy app/Services/General/PromotionEngine/PromotionResult.php (all lines).
 */
class PromotionResult
{
    /** @param GiftItem[] $giftItems */
    public function __construct(
        public readonly Promotion $promotion,
        public readonly float $discount,
        public readonly array $giftItems = [],
        public readonly int $matchedSubtotalCents = 0,
    ) {}

    public function toArray(): array
    {
        return [
            'id' => $this->promotion->id,
            'type' => $this->promotion->type_amount,
            'title' => $this->title(),
            'code' => $this->promotion->code,
            'discount' => round($this->discount, 2),
            'gift_items' => array_map(fn (GiftItem $g) => $g->toArray(), $this->giftItems),
        ];
    }

    private function title(): string
    {
        // Promotion uses HasTranslations, so the legacy method_exists guard is always true.
        $title = $this->promotion->getTranslation('name', app()->getLocale(), false);

        if ($title) {
            return (string) $title;
        }

        $name = $this->promotion->getAttribute('name');

        return is_string($name) && $name !== '' ? $name : (string) $this->promotion->code;
    }
}
