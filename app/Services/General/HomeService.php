<?php

namespace App\Services\General;

use App\Enums\Channel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Modules\Currency\Models\Currency;

/**
 * Parity port (C1, deviation S10): only the cache-flush surface the currency
 * stack depends on is ported. Legacy App\Services\General\HomeService also
 * renders the home page from product, category, banner and coupon models that
 * do not exist in v2 yet; those methods arrive with their modules.
 *
 * Legacy source: app/Services/General/HomeService.php lines 432-506.
 */
class HomeService
{
    private const CACHE_KEYS = [
        'home-nav-bar',
        'home-data',
        'home-active-sliders',
        'home-flash-sales',
        'home-best-categories',
        'home-discount-products-end-today',
        'home-active-banners',
        'home-brands',
        'home-parent-categories',
        'home-latest-coupons',
        'home-flash-sale-products',
        'home-weekly-parent-categories',
        'home-weekly-products',
        'home-all-discount-products',
        'home-flash-sales-after-9',
    ];

    private const CURRENCY_AWARE_CACHE_KEYS = [
        'home-flash-sales',
        'home-discount-products-end-today',
        'home-flash-sale-products',
        'home-weekly-products',
        'home-all-discount-products',
        'home-flash-sales-after-9',
    ];

    private const NAV_BAR_LEVELS = [1, 2, 3];

    public static function clearCache(?string $channel = null): void
    {
        $channels = $channel !== null ? [$channel] : Channel::values();

        foreach ($channels as $ch) {
            foreach (self::CACHE_KEYS as $key) {
                $cacheKey = $ch.':'.$key;
                Cache::forget($cacheKey);

                if ($key === 'home-nav-bar') {
                    foreach (self::NAV_BAR_LEVELS as $level) {
                        Cache::forget("{$cacheKey}:level:{$level}");
                    }
                }

                if (in_array($key, self::CURRENCY_AWARE_CACHE_KEYS, true)) {
                    foreach (self::activeCurrencyCodes() as $code) {
                        Cache::forget($cacheKey.':'.$code);
                    }
                }
            }
        }
    }

    private static function activeCurrencyCodes(): array
    {
        if (! Schema::hasTable('currencies')) {
            return [];
        }

        return Currency::query()
            ->where('is_active', true)
            ->pluck('code')
            ->map(fn (string $code) => strtoupper($code))
            ->all();
    }
}
