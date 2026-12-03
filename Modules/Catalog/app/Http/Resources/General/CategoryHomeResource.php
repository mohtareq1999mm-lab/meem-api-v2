<?php

namespace Modules\Catalog\Http\Resources\General;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

// Parity port of App\Http\Resources\Category\CategoryHomeResource
// (legacy app/Http/Resources/Category/CategoryHomeResource.php lines 8-31).
// Deviation S5: `products_count` is omitted until K6 (the legacy `whenCounted`
// only renders when the products relation is counted).
class CategoryHomeResource extends JsonResource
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
            $this->mergeWhen($this->getTranslation('details', app()->getLocale()), [
                'details' => $this->getTranslation('details', app()->getLocale()),
            ]),
        ];
    }
}
