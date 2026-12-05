<?php

namespace Modules\Marketing\Http\Resources\General;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Product\Http\Resources\General\ProductMiniResource;

// Parity port of App\Http\Resources\FlashSale\FlashSaleResource
// (legacy app/Http/Resources/FlashSale/FlashSaleResource.php, all lines).
// The legacy 'discription' key spelling is kept.
class FlashSaleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->getTranslation('title', app()->getLocale()),
            'discription' => $this->getTranslation('description', app()->getLocale()),
            'slug' => $this->slug,
            'start_date' => $this->start_date,
            'image' => [
                'desktop' => $this->getFirstMediaUrl('flash-sales-desktop'),
                'mobile' => $this->getFirstMediaUrl('flash-sales-mobile'),
            ],
            'end_date' => $this->end_date,
            'products' => ProductMiniResource::collection($this->whenLoaded('products')),
        ];
    }
}
