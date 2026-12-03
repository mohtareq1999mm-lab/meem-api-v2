<?php

namespace Modules\Catalog\Http\Resources\General;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

// Parity port of App\Http\Resources\Brand\BrandResource
// (legacy app/Http/Resources/Brand/BrandResource.php lines 9-27).
// Deviation S3: the `products` block (BrandProductResource) is stripped until K6.
class BrandResource extends JsonResource
{
    /**
     * @return array<string, mixed>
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
        ];
    }
}
