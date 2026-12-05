<?php

namespace Modules\Catalog\Http\Resources;

use App\Http\Resources\Resource;
use Illuminate\Http\Request;

// Parity port of Marvel\Http\Resources\TagResource
// (legacy packages/marvel/src/Http/Resources/TagResource.php lines 8-37).
// `image` and `icon` both read the single `tags` media collection, as legacy.
class TagResource extends Resource
{
    /**
     * @return array<int|string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => request()->routeIs('tags.show') ? $this->name : $this->getTranslation('name', app()->getLocale()),
            'slug' => $this->slug,
            'image' => $this->getFirstMediaUrl('tags') ?? null,
            'icon' => $this->getFirstMediaUrl('tags') ?? null,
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
