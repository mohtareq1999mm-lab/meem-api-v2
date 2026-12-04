<?php

namespace App\Services\Pricing;

use App\Enums\DiscountType;
use Carbon\Carbon;
use Modules\Product\Models\Product;
use Modules\Product\Models\ProductVariant;

/**
 * Service responsible for all product pricing calculations including discounts, flash sales, and coupon pricing.
 *
 * All monetary arithmetic uses integer cents to avoid floating-point precision errors.
 */
class ProductPricingService
{
    /**
     * Calculate full pricing for a product including discount and flash sale adjustments.
     *
     * @param  mixed  $flashSale
     */
    public function calculateProductPricing(Product $product, $flashSale = null): array
    {
        return $this->runSafely(function () use ($product, $flashSale): array {
            $basePrice = $this->normalizeMoney($product->price);
            $resolvedFlashSale = $flashSale ?? $this->resolveActiveFlashSale($product);
            $flashSalePrice = $this->calculateFlashSalePrice($resolvedFlashSale, $basePrice);
            $discountPrice = $flashSalePrice === null && $this->isDiscountActive($product)
                ? $this->calculateDiscountedPrice($basePrice, $product->discount_type ?? DiscountType::PERCENTAGE, $product->discount_amount ?? 0)
                : null;

            return [
                'base_price' => $basePrice,
                'price_after_discount' => $discountPrice,
                'price_after_flash_sale' => $flashSalePrice,
                'final_price' => $flashSalePrice ?? $discountPrice ?? $basePrice,
            ];
        }, [
            'base_price' => $this->normalizeMoney($product->price),
            'price_after_discount' => null,
            'price_after_flash_sale' => null,
            'final_price' => $this->normalizeMoney($product->price),
        ]);
    }

    /**
     * Calculate product pricing from raw array data (used during create/update before model persistence).
     *
     * @param  mixed  $flashSale
     */
    public function calculateProductPricingFromData(array $data, $flashSale = null): array
    {
        return $this->runSafely(function () use ($data, $flashSale): array {
            $basePrice = $this->normalizeMoney($data['price'] ?? null);
            $flashSalePrice = $this->calculateFlashSalePrice($flashSale, $basePrice);
            $discountPrice = $flashSalePrice === null && $this->isDiscountActiveFromData($data)
                ? $this->calculateDiscountedPrice($basePrice, $data['discount_type'] ?? DiscountType::PERCENTAGE, $data['discount_amount'] ?? 0)
                : null;

            return [
                'base_price' => $basePrice,
                'price_after_discount' => $discountPrice,
                'price_after_flash_sale' => $flashSalePrice,
                'final_price' => $flashSalePrice ?? $discountPrice ?? $basePrice,
            ];
        }, [
            'base_price' => $this->normalizeMoney($data['price'] ?? null),
            'price_after_discount' => null,
            'price_after_flash_sale' => null,
            'final_price' => $this->normalizeMoney($data['price'] ?? null),
        ]);
    }

    /**
     * Calculate the sale price for a product variant considering parent product discount and flash sale.
     *
     * @param  mixed  $flashSale
     */
    public function calculateVariantSalePrice(Product $product, ProductVariant|array $variation, $flashSale = null): ?float
    {
        return $this->runSafely(function () use ($product, $variation, $flashSale): ?float {
            $basePrice = $this->normalizeMoney($variation instanceof ProductVariant ? $variation->price : ($variation['price'] ?? null));

            if ($basePrice === null) {
                return null;
            }

            $pricing = $this->calculateVariantPricingFromBase(
                $basePrice,
                $product->has_discount,
                $product->discount_type ?? DiscountType::PERCENTAGE,
                $product->discount_amount ?? 0,
                $this->isDiscountActive($product),
                $flashSale ?? $this->resolveActiveFlashSale($product)
            );

            return $pricing['final_price'];
        }, null);
    }

    /**
     * Calculate variant pricing from raw array data for both the variant and its parent product.
     *
     * @param  mixed  $flashSale
     */
    public function calculateVariantPricingFromData(array $variant, array $productData, $flashSale = null): array
    {
        return $this->runSafely(function () use ($variant, $productData, $flashSale): array {
            $basePrice = $this->normalizeMoney($variant['price'] ?? null);

            if ($basePrice === null) {
                return [
                    'base_price' => null,
                    'price_after_discount' => null,
                    'price_after_flash_sale' => null,
                    'final_price' => null,
                ];
            }

            return $this->calculateVariantPricingFromBase(
                $basePrice,
                ! empty($productData['has_discount']),
                $productData['discount_type'] ?? DiscountType::PERCENTAGE,
                $productData['discount_amount'] ?? 0,
                $this->isDiscountActiveFromData($productData),
                $flashSale
            );
        }, [
            'base_price' => null,
            'price_after_discount' => null,
            'price_after_flash_sale' => null,
            'final_price' => null,
        ]);
    }

    /**
     * Get the current effective price for a product.
     */
    public function calculateProductCurrentPrice(Product $product): ?float
    {
        return $this->runSafely(fn (): ?float => $this->calculateProductPricing($product)['final_price'], $this->normalizeMoney($product->price));
    }

    /**
     * Calculate the current price for a product variant considering active discounts and flash sales.
     *
     * @param  mixed  $flashSale
     */
    public function calculateVariantCurrentPrice(Product $product, ProductVariant|array $variation, $flashSale = null): ?float
    {
        return $this->runSafely(fn (): ?float => $this->calculateVariantSalePrice($product, $variation, $flashSale), null);
    }

    /**
     * Resolve the active flash sale for a product, optionally filtering by a specific flash sale ID.
     */
    public function resolveActiveFlashSale(Product $product, ?int $flashSaleId = null): mixed
    {
        // K6a deviation S16: flash sales are stripped until the flash-sale module lands.
        return null;
    }

    /**
     * Calculate the discounted price given a base price, discount type, and amount.
     *
     * @param  mixed  $price
     * @param  string  $discountType
     * @param  float  $amount
     */
    public function calculateDiscountedPrice($price, $discountType, $amount): ?float
    {
        return $this->runSafely(function () use ($price, $discountType, $amount): ?float {
            $normalizedPrice = $this->normalizeMoney($price);

            if ($normalizedPrice === null) {
                return null;
            }

            $discountType = $discountType ?: DiscountType::PERCENTAGE;
            $amount = max(0, (float) $amount);
            $priceCents = $this->toCents($normalizedPrice);

            if ($discountType === DiscountType::PERCENTAGE) {
                $amount = min($amount, 100);
                $discountCents = (int) round($priceCents * $amount / 100);

                return $this->fromCents(max(0, $priceCents - $discountCents));
            }

            if ($discountType === DiscountType::FIXED_RATE || $discountType === 'fixed') {
                $discountCents = $this->toCents($amount);

                return $this->fromCents(max(0, $priceCents - $discountCents));
            }

            return $this->fromCents($priceCents);
        }, null);
    }

    /**
     * Calculate the flash sale discounted price for a given base price.
     *
     * @param  mixed  $flashSale
     * @param  mixed  $basePrice
     */
    public function calculateFlashSalePrice($flashSale, $basePrice): ?float
    {
        // K6a deviation S16: flash sales are stripped until the flash-sale module lands.
        return null;
    }

    /**
     * Calculate variant pricing from a base price using product-level discount and flash sale information.
     *
     * @param  mixed  $hasDiscount
     * @param  mixed  $discountType
     * @param  mixed  $discountAmount
     * @param  mixed  $flashSale
     */
    private function calculateVariantPricingFromBase(
        float $basePrice,
        $hasDiscount,
        $discountType,
        $discountAmount,
        bool $discountActive,
        $flashSale
    ): array {
        $flashSalePrice = $this->calculateFlashSalePrice($flashSale, $basePrice);
        $discountPrice = $flashSalePrice === null && $discountActive && $hasDiscount
            ? $this->calculateDiscountedPrice($basePrice, $discountType, $discountAmount)
            : null;

        return [
            'base_price' => $basePrice,
            'price_after_discount' => $discountPrice,
            'price_after_flash_sale' => $flashSalePrice,
            'final_price' => $flashSalePrice ?? $discountPrice ?? $basePrice,
        ];
    }

    /**
     * Check whether a product's discount is currently active based on its status and date range.
     *
     * @param  Product  $product
     */
    public function isDiscountActive($product): bool
    {
        if (! $product || empty($product->has_discount)) {
            return false;
        }

        if (isset($product->discount_status) && $product->discount_status === false) {
            return false;
        }

        $today = Carbon::now();

        if (! empty($product->start_date) && Carbon::parse($product->start_date)->gt($today)) {
            return false;
        }

        if (! empty($product->end_date) && Carbon::parse($product->end_date)->lt($today)) {
            return false;
        }

        return true;
    }

    /**
     * Check whether a discount is active based on raw array data (used before model persistence).
     */
    private function isDiscountActiveFromData(array $data): bool
    {
        if (empty($data['has_discount'])) {
            return false;
        }

        if (array_key_exists('discount_status', $data)) {
            $discountStatus = $data['discount_status'];
            if ($discountStatus === null) {
                // null means not explicitly set - proceed normally
            } elseif (is_string($discountStatus)) {
                $discountStatus = filter_var($discountStatus, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            } elseif (is_numeric($discountStatus)) {
                $discountStatus = (bool) $discountStatus;
            }
            if ($discountStatus === false) {
                return false;
            }
        }

        $today = Carbon::now();

        if (! empty($data['start_date']) && Carbon::parse($data['start_date'])->gt($today)) {
            return false;
        }

        if (! empty($data['end_date']) && Carbon::parse($data['end_date'])->lt($today)) {
            return false;
        }

        return true;
    }

    /**
     * Normalize a monetary value to a float with 2 decimal places, returning null for empty values.
     *
     * @param  mixed  $amount
     */
    private function normalizeMoney($amount): ?float
    {
        if ($amount === null || $amount === '') {
            return null;
        }

        return round((float) $amount, 2);
    }

    /**
     * Execute a callback safely, returning a fallback value on exception.
     *
     * @param  mixed  $fallback
     * @return mixed
     */
    private function runSafely(callable $callback, $fallback)
    {
        try {
            return $callback();
        } catch (\Throwable $throwable) {
            report($throwable);

            return $fallback;
        }
    }

    /**
     * Convert a monetary value to its cent (integer) representation.
     *
     * @param  mixed  $amount
     */
    private function toCents($amount): int
    {
        return (int) round((float) $amount * 100);
    }

    /**
     * Convert cents back to a float dollar representation rounded to 2 decimal places.
     */
    private function fromCents(int $cents): float
    {
        return round($cents / 100, 2);
    }
}
