<?php

namespace Modules\Catalog\Http\Resources;

use App\Http\Resources\Resource;
use Illuminate\Http\Request;

// Parity port of Marvel\Http\Resources\CategoryResource
// (legacy packages/marvel/src/Http/Resources/CategoryResource.php lines 8-59).
// Deviation S5: the `products` block is stripped until K6, and `products_count`
// stays 0 because the products relation is not counted yet.
class CategoryResource extends Resource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => request()->routeIs('categories.show') ? [
                'ar' => $this->getTranslation('name', 'ar'),
                'en' => $this->getTranslation('name', 'en'),
            ] : $this->getTranslation('name', app()->getLocale()),
            'slug' => $this->slug,
            'parent_id' => $this->parent_id,
            'parent' => $this->parent ? [
                'id' => $this->parent->id,
                'name' => $this->parent->getTranslation('name', app()->getLocale()),
                'slug' => $this->parent->slug,
            ] : null,
            'level' => $this->level,
            'image' => [
                'desktop' => $this->getFirstMediaUrl('categories-desktop') ?: null,
                'mobile' => $this->getFirstMediaUrl('categories-mobile') ?: null,
            ],
            'is_featured' => (bool) $this->is_featured,
            'active_nav' => (bool) $this->active_nav,
            'products_count' => (int) ($this->products_count ?? 0),
            'status' => (bool) $this->status,
            $this->mergeWhen(! request()->routeIs('categories.index'), [
                'details' => $this->getTranslation('details', app()->getLocale()),
            ]),
            $this->mergeWhen($this->relationLoaded('children') && $this->children->isNotEmpty(), [
                'children' => ChildrenCategoryResource::collection($this->children),
            ]),
        ];
    }
}
