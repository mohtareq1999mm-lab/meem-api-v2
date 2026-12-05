<?php

namespace Modules\Cms\Http\Resources;

use App\Http\Resources\Resource;
use Illuminate\Http\Request;

// Parity port of Marvel\Http\Resources\SliderResource
// (legacy packages/marvel/src/Http/Resources/SliderResource.php lines 7-42).
class SliderResource extends Resource
{
    /**
     * @param  Request  $request
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'title' => request()->routeIs('sliders.index') ? $this->getTranslation('title', app()->getLocale()) : $this->getTranslations('title'),
            'slug' => $this->slug,
            'status' => (bool) $this->status,
            'order' => $this->order,
            'image' => [
                'desktop' => $this->getFirstMediaUrl('sliders-desktop') ?: $this->getFirstMediaUrl('slider-image-desktop'),
                'mobile' => $this->getFirstMediaUrl('sliders-mobile') ?: $this->getFirstMediaUrl('slider-image-mobile'),
            ],
            'products' => $this->whenLoaded('products', function () {
                return $this->products->map(fn ($product) => [
                    'id' => $product->id,
                    'name' => $product->name,
                    'slug' => $product->slug,
                    'status' => $product->status,
                    'image' => [
                        'thumbnail' => $product->getFirstMediaUrl('products'),
                    ],
                ]);
            }),
        ];
    }
}
