<?php

namespace Modules\Catalog\Http\Resources;

use App\Http\Resources\Resource;
use Illuminate\Http\Request;

// Parity port of Marvel\Http\Resources\BrandResource
// (legacy packages/marvel/src/Http/Resources/BrandResource.php lines 7-42).
// K6b restores the K1 S2 `products` block.
class BrandResource extends Resource
{
    /**
     * @return array<int|string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => request()->routeIs('brands.show') ? [
                'ar' => $this->getTranslation('name', 'ar'),
                'en' => $this->getTranslation('name', 'en'),
            ] : $this->getTranslation('name', app()->getLocale()),
            'slug' => $this->slug,
            'image' => [
                'desktop' => $this->getFirstMediaUrl('brands-desktop'),
                'mobile' => $this->getFirstMediaUrl('brands-mobile'),
            ],
            'details' => $this->getTranslation('details', app()->getLocale()),
            'status' => (bool) $this->status,
            $this->mergeWhen($this->relationLoaded('products'), [
                'products' => $this->products->map(fn ($product) => [
                    'id' => $product->id,
                    'name' => $product->name,
                    'slug' => $product->slug,
                    'status' => $product->status,
                    'image' => [
                        'thumbnail' => $product->getFirstMediaUrl('products'),
                    ],
                ]),
            ]),
        ];
    }
}
