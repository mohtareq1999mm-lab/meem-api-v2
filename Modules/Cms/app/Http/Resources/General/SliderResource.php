<?php

namespace Modules\Cms\Http\Resources\General;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Product\Http\Resources\General\ProductMiniResource;

// Parity port of App\Http\Resources\Slider\SliderResource
// (legacy app/Http/Resources/Slider/SliderResource.php lines 9-32).
class SliderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->getTranslation('title', app()->getLocale()),
            'slug' => $this->slug,
            'status' => (bool) $this->status,
            'image' => [
                'desktop' => $this->getFirstMediaUrl('sliders-desktop'),
                'mobile' => $this->getFirstMediaUrl('sliders-mobile'),
            ],
            'products' => $this->whenLoaded('products', function () {
                return ProductMiniResource::collection($this->products);
            }),
        ];
    }
}
