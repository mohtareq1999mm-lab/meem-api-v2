<?php

namespace Modules\Catalog\Http\Resources;

use App\Http\Resources\Resource;
use Illuminate\Http\Request;

// Parity port of Marvel\Http\Resources\BrandResource
// (legacy packages/marvel/src/Http/Resources/BrandResource.php lines 7-42).
// Deviation S2: the `products` block is stripped until K6.
class BrandResource extends Resource
{
    /**
     * @return array<string, mixed>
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
        ];
    }
}
