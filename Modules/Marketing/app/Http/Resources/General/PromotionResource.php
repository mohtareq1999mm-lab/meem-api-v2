<?php

namespace Modules\Marketing\Http\Resources\General;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Product\Http\Resources\General\ProductMiniResource;

// Parity port of App\Http\Resources\Promotion\PromotionResource
// (legacy app/Http/Resources/Promotion/PromotionResource.php all lines).
class PromotionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var array<string, mixed> $data */
        $data = [
            'id' => $this->id,
            'name' => $this->getTranslation('name', app()->getLocale()),
            'slug' => $this->slug,
            'status' => (bool) $this->status,
            'image' => [
                'desktop' => $this->getFirstMediaUrl('promotions-desktop'),
                'mobile' => $this->getFirstMediaUrl('promotions-mobile'),
            ],
            $this->mergeWhen($this->relationLoaded('products'), [
                'products' => ProductMiniResource::collection($this->products),
            ]),
        ];

        return $data;
    }
}
