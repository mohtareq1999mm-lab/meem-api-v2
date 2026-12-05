<?php

namespace Modules\Marketing\Repositories;

use App\Exceptions\MarvelBadRequestException;
use App\Traits\MediaManager;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\Catalog\Support\Slug;
use Modules\Marketing\Models\Promotion;
use Modules\Product\Models\ProductVariant;

// Parity port of Marvel\Database\Repositories\PromotionRepository
// (legacy packages/marvel/src/Database/Repositories/PromotionRepository.php, all lines).
// Plain class instead of the Prettus BaseRepository (ADR 0024).
class PromotionRepository
{
    use MediaManager;

    /**
     * @var array<int, string>
     */
    protected array $dataArray = [
        'name',
        'type',
        'type_amount',
        'value',
        'discount',
        'code',
        'max_discount_amount',
        'required_quantity_type',
        'minimum_order_amount',
        'apply_to',
        'limiter',
        'start_at',
        'end_at',
        'status',
    ];

    /**
     * @return array<int, string>
     */
    public function getDataArray(): array
    {
        return $this->dataArray;
    }

    /**
     * @return Builder<Promotion>
     */
    public function query(): Builder
    {
        return Promotion::query();
    }

    public function findOrFail(int|string $id): Promotion
    {
        return Promotion::query()->findOrFail($id);
    }

    public function storePromotion(Request $request): Promotion
    {
        try {
            $data = $request->only($this->dataArray);
            $data['slug'] = $this->makeSlug($request);

            $data = $this->normalizePromotionData($data);
            /** @var Promotion $promotion */
            $promotion = Promotion::query()->create($data);
            $this->syncPromotionProducts($promotion, $request);

            if ($request->hasFile('image-desktop')) {
                if (! $this->uploadSingleImage($request, 'image-desktop', $promotion, 'promotions-desktop', 'promotions')) {
                    throw new MarvelBadRequestException('Image upload failed');
                }
            }
            if ($request->hasFile('image-mobile')) {
                if (! $this->uploadSingleImage($request, 'image-mobile', $promotion, 'promotions-mobile', 'promotions')) {
                    throw new MarvelBadRequestException('Image upload failed');
                }
            }

            return $promotion;
        } catch (Exception $e) {
            Log::error('Promotion store failed: '.$e->getMessage(), ['trace' => $e->getTraceAsString()]);
            throw new MarvelBadRequestException(COULD_NOT_CREATE_THE_RESOURCE);
        }
    }

    public function updatePromotion(int|string $id, Request $request): Promotion
    {
        try {
            $promotion = Promotion::query()->find($id);
            if (! $promotion) {
                throw new MarvelBadRequestException(COULD_NOT_UPDATE_THE_RESOURCE);
            }

            $data = $request->only($this->dataArray);
            $data = $this->normalizePromotionData($data);
            $data['slug'] = $this->makeSlug($request, 'slug', $promotion->id);
            $promotion->update($data);
            $this->syncPromotionProducts($promotion, $request);

            if ($request->hasFile('image-desktop')) {
                if (! $this->updateSingleImage($request, 'image-desktop', $promotion, 'promotions-desktop', 'promotions')) {
                    throw new MarvelBadRequestException('Image upload failed');
                }
            }
            if ($request->hasFile('image-mobile')) {
                if (! $this->updateSingleImage($request, 'image-mobile', $promotion, 'promotions-mobile', 'promotions')) {
                    throw new MarvelBadRequestException('Image upload failed');
                }
            }

            return $promotion;
        } catch (MarvelBadRequestException $e) {
            throw $e;
        } catch (Exception $e) {
            Log::error('Promotion update failed: '.$e->getMessage(), ['trace' => $e->getTraceAsString()]);
            throw new MarvelBadRequestException(COULD_NOT_UPDATE_THE_RESOURCE);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalizePromotionData(array $data): array
    {
        if (array_key_exists('discount', $data) && ! array_key_exists('value', $data)) {
            $data['value'] = $data['discount'];
        }

        if (array_key_exists('value', $data) && ! array_key_exists('discount', $data)) {
            $data['discount'] = $data['value'];
        }

        return $data;
    }

    private function syncPromotionProducts(Promotion $promotion, Request $request): void
    {
        if ($request->has('product_ids')) {
            $promotion->products()->sync($request->input('product_ids', []));
        }

        if ($request->has('gift_product_ids')) {
            if (! Schema::hasColumn('promotion_gift_products', 'product_variant_id')) {
                throw new MarvelBadRequestException('Gift variants require a migration.');
            }
            $giftProducts = collect($request->input('gift_product_ids', []))
                ->mapWithKeys(fn ($productId) => [(int) $productId => ['quantity' => 1, 'product_variant_id' => null]])
                ->all();

            $promotion->giftProducts()->sync($giftProducts);
        }

        if ($request->has('gift_products')) {
            if (! Schema::hasColumn('promotion_gift_products', 'product_variant_id')) {
                throw new MarvelBadRequestException('Gift variants require a migration.');
            }
            $giftProducts = collect($request->input('gift_products', []))
                ->mapWithKeys(function ($gift) {
                    $productId = (int) $gift['product_id'];
                    $variantId = isset($gift['product_variant_id']) ? (int) $gift['product_variant_id'] : null;

                    if ($variantId) {
                        $variant = ProductVariant::query()->whereKey($variantId)->first();
                        if (! $variant || (int) $variant->getAttribute('product_id') !== $productId) {
                            throw new MarvelBadRequestException('Gift variant does not belong to the selected product.');
                        }
                    }

                    return [
                        $productId => [
                            'quantity' => max(1, (int) ($gift['quantity'] ?? 1)),
                            'product_variant_id' => $variantId,
                        ],
                    ];
                })
                ->all();

            $promotion->giftProducts()->sync($giftProducts);
        }
    }

    public function makeSlug(Request $request, string $key = '', ?int $update = null): string
    {
        $slugText = match (true) {
            ! empty($request->slug) => $request->slug,
            ! empty($request->name) => $request->name,
            ! empty($request->title) => $request->title,
            ! empty($request[$key]) => $request[$key],
            default => 'auto-generated-string',
        };

        if (is_array($slugText)) {
            $slugText = $slugText['en'] ?? reset($slugText);
        }

        if (empty($key)) {
            return Slug::make(slugText: (string) $slugText, model: Promotion::class, update: $update);
        }

        return Slug::make(slugText: (string) $slugText, model: Promotion::class, key: $key, update: $update);
    }
}
