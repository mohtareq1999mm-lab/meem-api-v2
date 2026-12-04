<?php

namespace Modules\Catalog\Http\Resources;

use App\Http\Resources\Resource;

// Parity port of Marvel\Http\Resources\AttributeResource
// (legacy packages/marvel/src/Http/Resources/AttributeResource.php lines 7-28).
class AttributeResource extends Resource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'name' => request()->routeIs('attributes.index') ? $this->getTranslation('name', app()->getLocale()) : [
                'ar' => $this->getTranslation('name', 'ar'),
                'en' => $this->getTranslation('name', 'en'),
            ],
            'slug' => $this->slug,
            'values' => $this->whenLoaded('values', AttributeValueResource::collection($this->values)),
        ];
    }
}
