<?php

namespace Modules\Catalog\Http\Resources\General;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Product\Http\Resources\General\BrandProductResource;

// Parity port of App\Http\Resources\Brand\BrandResource
// (legacy app/Http/Resources/Brand/BrandResource.php lines 9-27).
// K6b restores the K1 S3 `products` block (BrandProductResource).
class BrandResource extends JsonResource
{
    /**
     * @return array<int|string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->getTranslation('name', app()->getLocale()),
            'slug' => $this->slug,
            'image' => [
                'desktop' => $this->getFirstMediaUrl('brands-desktop'),
                'mobile' => $this->getFirstMediaUrl('brands-mobile'),
            ],
            'status' => (bool) $this->status,
            $this->mergeWhen($this->relationLoaded('products'), [
                'products' => BrandProductResource::collection($this->products),
            ]),
        ];
    }
}
