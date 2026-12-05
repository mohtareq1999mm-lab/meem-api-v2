<?php

namespace Modules\Marketing\Repositories;

use App\Traits\MediaManager;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Catalog\Support\Slug;
use Modules\Marketing\Models\FlashSale;
use Modules\Product\Models\Product;
use Symfony\Component\HttpKernel\Exception\HttpException;

// Parity port of Marvel\Database\Repositories\FlashSaleRepository
// (legacy packages/marvel/src/Database/Repositories/FlashSaleRepository.php, all lines).
// Plain class instead of the Prettus BaseRepository (ADR 0024).
class FlashSaleRepository
{
    use MediaManager;

    /**
     * @var array<int, string>
     */
    protected array $dataArray = [
        'title',
        'slug',
        'description',
        'start_date',
        'end_date',
        'type',
        'status',
        'max_discount_amount',
        'discount',
    ];

    /**
     * @return Builder<FlashSale>
     */
    public function modelQuery(): Builder
    {
        return FlashSale::query();
    }

    public function findOrFail(int|string $id): FlashSale
    {
        return FlashSale::query()->findOrFail($id);
    }

    public function storeFlashSale(Request $request): FlashSale
    {
        try {
            DB::beginTransaction();
            $request['slug'] = $this->makeSlug($request);
            $data = $request->only($this->dataArray);
            /** @var FlashSale $flashSale */
            $flashSale = FlashSale::query()->create($data);

            if ($request->hasFile('image-desktop')) {
                if (! $this->uploadSingleImage($request, 'image-desktop', $flashSale, 'flash-sales-desktop', 'flashSales')) {
                    throw new HttpException(422, 'Flash sale image upload failed, please check the file format or size.');
                }
            }

            if ($request->hasFile('image-mobile')) {
                if (! $this->uploadSingleImage($request, 'image-mobile', $flashSale, 'flash-sales-mobile', 'flashSales')) {
                    throw new HttpException(422, 'Flash sale image upload failed, please check the file format or size.');
                }
            }

            if ($request->has('products')) {
                $flashSale->products()->sync($request->products);
                $this->setProductInFlashSale($request->products);
            }

            DB::commit();

            return $flashSale;
        } catch (Exception $th) {
            DB::rollBack();
            Log::error('FlashSale store failed: '.$th->getMessage(), ['trace' => $th->getTraceAsString()]);
            throw new HttpException(500, SOMETHING_WENT_WRONG);
        }
    }

    public function updateFlashSale(Request $request, int|string $id): FlashSale
    {
        try {
            DB::beginTransaction();
            $flashSale = $this->findOrFail($id);
            $request['slug'] = $this->makeSlug($request, 'slug', $flashSale->id);
            $flashSale->update($request->except('image-desktop', 'image-mobile'));

            if ($request->hasFile('image-desktop')) {
                if (! $this->updateSingleImage($request, 'image-desktop', $flashSale, 'flash-sales-desktop', 'flashSales')) {
                    throw new HttpException(422, 'Flash sale image upload failed, please check the file format or size.');
                }
            }

            if ($request->hasFile('image-mobile')) {
                if (! $this->updateSingleImage($request, 'image-mobile', $flashSale, 'flash-sales-mobile', 'flashSales')) {
                    throw new HttpException(422, 'Flash sale image upload failed, please check the file format or size.');
                }
            }

            if ($request->has('products')) {
                $oldProductIds = $flashSale->products()->pluck('product_id')->toArray();
                $products = array_filter(array_map('intval', (array) $request->products), fn ($id) => $id > 0);
                $flashSale->products()->sync($products);
                $this->unsetProductFromFlashSale($oldProductIds, $products);
                $this->setProductInFlashSale($products);
            }

            $this->updateFlashSaleProductPrices($flashSale);
            DB::commit();

            return $flashSale;
        } catch (Exception $e) {
            DB::rollBack();
            throw new HttpException(500, SOMETHING_WENT_WRONG);
        }
    }

    /**
     * @param  array<int, int|string>  $productIds
     */
    public function setProductInFlashSale(array $productIds): void
    {
        foreach ($productIds as $productId) {
            $product = Product::query()->findOrFail($productId);
            $product->setAttribute('has_flash_sale', true);
            $product->save();
        }
    }

    /**
     * @param  array<int, int|string>  $previousList
     * @param  array<int, int|string>  $newList
     */
    public function unsetProductFromFlashSale(array $previousList, array $newList): void
    {
        $finalList = array_diff($previousList, $newList);

        foreach ($finalList as $productId) {
            $product = Product::query()->findOrFail($productId);
            $product->setAttribute('has_flash_sale', false);
            $product->save();
        }
    }

    /**
     * @param  array<int, int|string>  $flashSales
     */
    public function reorder(array $flashSales): void
    {
        try {
            FlashSale::setNewOrder($flashSales);
        } catch (Exception $e) {
            throw new HttpException(500, $e->getMessage());
        }
    }

    private function updateFlashSaleProductPrices(FlashSale $flashSale): void
    {
        $flashSale->load('products');
        $now = now();
        $isActive = $flashSale->status
            && $flashSale->start_date
            && $flashSale->end_date
            && $now->between($flashSale->start_date, $flashSale->end_date);

        foreach ($flashSale->products as $product) {
            if (! $isActive) {
                $product->price_after_flash_sale = null;
                $product->save();

                continue;
            }

            $basePrice = $product->getDiscountedPrice() ?? $product->getAttribute('price');
            $product->price_after_flash_sale = $flashSale->calcPrice($basePrice);
            $product->save();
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
            return Slug::make(slugText: (string) $slugText, model: FlashSale::class, update: $update);
        }

        return Slug::make(slugText: (string) $slugText, model: FlashSale::class, key: $key, update: $update);
    }
}
