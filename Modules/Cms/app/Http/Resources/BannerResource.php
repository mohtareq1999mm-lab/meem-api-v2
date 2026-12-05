<?php

namespace Modules\Cms\Http\Resources;

use App\Http\Resources\Resource;
use Illuminate\Http\Request;
use Modules\Product\Http\Resources\ProductResource;

// Parity port of Marvel\Http\Resources\BannerResource
// (legacy packages/marvel/src/Http/Resources/BannerResource.php lines 7-42).
class BannerResource extends Resource
{
    /**
     * Transform the resource into an array.
     *
     * @param  Request  $request
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'title' => request()->routeIs('banners.show') ? [
                'ar' => $this->getTranslation('title', 'ar'),
                'en' => $this->getTranslation('title', 'en'),
            ] : $this->getTranslation('title', app()->getLocale()),
            'slug' => $this->slug,
            'description' => $this->description,
            'image' => [
                'desktop' => $this->when($this->getFirstMediaUrl('banners-desktop'), $this->getFirstMediaUrl('banners-desktop')),
                'mobile' => $this->when($this->getFirstMediaUrl('banners-mobile'), $this->getFirstMediaUrl('banners-mobile')),
            ],
            'status' => (bool) $this->status,
            'products' => $this->whenLoaded('products', function () {
                return ProductResource::collection($this->products);
            }),
        ];
    }
}
