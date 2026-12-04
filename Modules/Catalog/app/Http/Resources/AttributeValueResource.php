<?php

namespace Modules\Catalog\Http\Resources;

use App\Http\Resources\Resource;

// Parity port of Marvel\Http\Resources\AttributeValueResource
// (legacy packages/marvel/src/Http/Resources/AttributeValueResource.php lines 7-55).
class AttributeValueResource extends Resource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'value' => request()->routeIs('attribute-values.index') ? $this->getTranslation('value', app()->getLocale()) : [
                'ar' => $this->getTranslation('value', 'ar'),
                'en' => $this->getTranslation('value', 'en'),
            ],
            'slug' => $this->slug,
            $this->mergeWhen(request()->routeIs('attribute-values.show'), [
                'attribute' => new AttributeResource($this->whenLoaded('attribute')),
            ]),
        ];
    }
}
