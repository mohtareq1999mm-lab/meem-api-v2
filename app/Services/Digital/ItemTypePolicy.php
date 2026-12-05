<?php

namespace App\Services\Digital;

use App\Models\DigitalAsset;
use Modules\Product\Models\Product;
use Symfony\Component\HttpKernel\Exception\HttpException;

// Parity port of legacy app/Services/Digital/ItemTypePolicy.php (lines 1-58), asset half only:
// the legacy order-item check needs the orders module, which is out of scope in v2 (see K6d S38).
class ItemTypePolicy
{
    /**
     * D5 — item_type immutability.
     * A product's item_type may never change once it has commercial history:
     * digital assets pin the classification permanently.
     */
    public function assertChangeable(Product $product, ?string $newItemType): void
    {
        if ($newItemType === null || $newItemType === $product->item_type) {
            return;
        }

        $hasAssets = DigitalAsset::where('product_id', $product->id)->exists();
        if ($hasAssets) {
            throw new HttpException(422, __('message.ERROR.ITEM_TYPE_IMMUTABLE_ASSETS'));
        }
    }
}
