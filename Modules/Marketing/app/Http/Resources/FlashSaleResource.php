<?php

namespace Modules\Marketing\Http\Resources;

use App\Http\Resources\Resource;
use Illuminate\Http\Request;
use Modules\Product\Http\Resources\ProductResource;

// Parity port of Marvel\Http\Resources\FlashSaleResource
// (legacy packages/marvel/src/Http/Resources/FlashSaleResource.php, all lines).
class FlashSaleResource extends Resource
{
    /**
     * @return array<int|string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => request()->routeIs('flash-sale.index') ? $this->getTranslation('title', app()->getLocale()) : [
                'ar' => $this->getTranslation('title', 'ar'),
                'en' => $this->getTranslation('title', 'en'),
            ],
            'slug' => $this->slug,
            'image' => [
                'desktop' => $this->getFirstMediaUrl('flash-sales-desktop'),
                'mobile' => $this->getFirstMediaUrl('flash-sales-mobile'),
            ],
            'description' => $this->getTranslation('description', app()->getLocale()),
            'start_date' => $this->start_date,
            'end_date' => $this->end_date,
            'status' => (bool) $this->status,
            'is_valid' => $this->isValid(),
            'type' => $this->typeByLang(),
            'discount' => $this->discount,
            'max_discount_amount' => $this->roundMoney($this->max_discount_amount),
            'created_at' => $this->created_at->format('Y-m-d'),
            $this->mergeWhen($this->relationLoaded('products'), function () {
                return [
                    'products' => ProductResource::collection($this->products),
                ];
            }),
        ];
    }

    private function roundMoney(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        return round((float) $value, 2);
    }
}
