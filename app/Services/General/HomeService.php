<?php

namespace App\Services\General;

use App\Contexts\ChannelContext;
use App\Enums\Channel;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Modules\Catalog\Http\Resources\General\CategoryNavbarResource;
use Modules\Catalog\Models\Category;
use Modules\Currency\Models\Currency;
use Modules\Currency\Services\CurrencyService;

// Parity port of App\Services\General\HomeService (legacy app/Services/General/HomeService.php).
// Ported: cache key logic (lines 40-49), getNavData (51-61), getCategoryWithChildren and
// categoryChildrenWith (407-436), CACHE_KEYS, clearCache and activeCurrencyCodes (438-496).
// The `getHomeData` family is not ported: no live legacy route reaches it (see M10 ticket, deviation 1).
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

    public function __construct(
        private readonly ChannelContext $channelContext,
    ) {}

    private function cacheKey(string $key): string
    {
        $cacheKey = $this->channelContext->getChannel()->value.':'.$key;

        if (in_array($key, self::CURRENCY_AWARE_CACHE_KEYS, true)) {
            $cacheKey .= ':'.strtoupper(app(CurrencyService::class)->getEffectiveCode());
        }

        return $cacheKey;
    }

    public function getNavData(?int $level = null): mixed
    {
        $depth = $level !== null ? max(1, min($level, 3)) : 3;

        $cacheKey = $level !== null
            ? $this->cacheKey("home-nav-bar:level:{$depth}")
            : $this->cacheKey('home-nav-bar');

        return Cache::remember($cacheKey, 120, function () use ($depth): AnonymousResourceCollection {
            return CategoryNavbarResource::collection($this->getCategoryWithChildren($depth));
        });
    }

    /**
     * @return Collection<int, Category>
     */
    private function getCategoryWithChildren(int $maxDepth): Collection
    {
        return Category::query()
            ->active()
            ->whereNull('parent_id')
            ->withCount(['products' => fn ($q) => $q->active()])
            ->with($this->categoryChildrenWith($maxDepth))
            ->orderByDesc('products_count')
            ->get();
    }

    /**
     * @return array<string, Closure>
     */
    private function categoryChildrenWith(int $remainingDepth): array
    {
        if ($remainingDepth <= 1) {
            return [];
        }

        return [
            'children' => function ($query) use ($remainingDepth) {
                $query->active()->withCount(['products' => fn ($q) => $q->active()]);
                $query->with($this->categoryChildrenWith($remainingDepth - 1));
            },
        ];
    }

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

    /**
     * @return array<int, string>
     */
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
