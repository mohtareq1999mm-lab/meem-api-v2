<?php

namespace Modules\Catalog\Http\Resources;

use App\Http\Resources\Resource;

// Parity port of Marvel\Http\Resources\ChildrenCategoryResource
// (legacy packages/marvel/src/Http/Resources/ChildrenCategoryResource.php lines 7-28).
// Deviation S5: the `$this->products()->count()` fallback is stripped until K6.
class ChildrenCategoryResource extends Resource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->getTranslation('name', app()->getLocale()),
            'slug' => $this->slug,
            'active_nav' => (bool) $this->active_nav,
            'products_count' => (int) ($this->products_count ?? 0),
            'image' => [
                'desktop' => $this->getFirstMediaUrl('categories-desktop') ?: null,
                'mobile' => $this->getFirstMediaUrl('categories-mobile') ?: null,
            ],
        ];
    }
}
