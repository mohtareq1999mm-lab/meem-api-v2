<?php

namespace Modules\Marketing\Services\PromotionEngine\Outcome;

use Modules\Marketing\Services\PromotionEngine\DTOs\GiftItem;

/**
 * Parity port of legacy app/Services/General/PromotionEngine/Outcome/GiftOutcome.php (all lines).
 */
final class GiftOutcome extends PromotionOutcome
{
    /** @param GiftItem[] $giftItems */
    public function __construct(public readonly array $giftItems) {}

    /** @return array<int, array> */
    public function toArray(): array
    {
        return array_map(fn (GiftItem $g) => $g->toArray(), $this->giftItems);
    }
}
