<?php

namespace Modules\Catalog\Http\Resources\General;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Product\Http\Resources\General\ProductMiniResource;

// Parity port of App\Http\Resources\Category\CategoryWithChildResource
// (legacy app/Http/Resources/Category/CategoryWithChildResource.php lines 9-38).
// K6b restores the K2 S5 `products_count` and `products` block.
class CategoryWithChildResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->getTranslation('name', app()->getLocale()),
            'slug' => $this->slug,
            'active_nav' => (bool) $this->active_nav,
            'image' => [
                'desktop' => $this->getFirstMediaUrl('categories-desktop'),
                'mobile' => $this->getFirstMediaUrl('categories-mobile'),
            ],
            'products_count' => $this->whenCounted('products'),
            $this->mergeWhen($this->getTranslation('details', app()->getLocale()), [
                'details' => $this->getTranslation('details', app()->getLocale()),
            ]),
            $this->mergeWhen($this->relationLoaded('children') && $this->children->isNotEmpty(), [
                'children' => CategoryHomeResource::collection($this->children),
            ]),
            $this->mergeWhen($this->relationLoaded('products') && $this->products->isNotEmpty(), [
                'products' => ProductMiniResource::collection($this->products),
            ]),
        ];
    }
}
