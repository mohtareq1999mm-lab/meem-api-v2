<?php

namespace Modules\Product\Http\Resources\General;

use App\Traits\HasProductFilters;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Catalog\Http\Resources\General\BrandResource;
use Modules\Product\Http\Resources\TagResource;

class ProductMiniResource extends JsonResource
{
    use ConvertsProductPrice, HasProductFilters;

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray($request): array
    {
        $convertedCurrentPrice = $this->convertCatalogPrice($this->current_price);

        return [
            'id' => $this->id,
            'name' => $this->getTranslation('name', app()->getLocale()),
            'slug' => $this->slug,
            'price' => $this->convertCatalogPrice($this->price),
            'has_variants' => $this->product_type !== 'simple' ? true : false,
            'item_type' => $this->item_type,
            // Barcode attributes (one product_barcodes row per product);
            // lists eager-load it via ProductService::productRelations().
            'piece_barcode' => $this->barcodes?->piece_barcode,
            'carton_barcode' => $this->barcodes?->carton_barcode,
            'pieces_per_carton' => $this->barcodes?->pieces_per_carton,
            'current_price' => $convertedCurrentPrice,
            'currency' => $this->effectiveCurrency(),
            'quantity' => (int) $this->stock_quantity,
            'in_stock' => (bool) $this->in_stock,
            'discount_active' => (bool) $this->discount_active,
            'flash_sale_active' => (bool) $this->flash_sale_active,
            'is_fast_shipping_available' => (bool) $this->is_fast_shipping_available,
            // S22: reviews are stripped, so ratings stay 0 and ratings_count is absent.
            'ratings' => round((float) ($this->reviews_avg_rating ?? 0), 2),
            'ratings_count' => $this->whenCounted('reviews'),
            'brands' => BrandResource::collection($this->whenLoaded('brands')),
            'tags' => $this->relationLoaded('tags') ? TagResource::collection($this->tags) : TagResource::collection(collect()),
            'image' => [
                'thumbnail' => $this->getFirstMediaUrl('products'),
                'original' => $this->getMediaImages('products'),
            ],
        ];
    }

    private function getMediaImages($collection)
    {
        $media = $this->getMedia($collection);

        // Return all media URLs except the first (used as 'original')
        return $media->slice(1)
            ->map(function ($m) {
                return $m->getUrl();
            });
    }
}
