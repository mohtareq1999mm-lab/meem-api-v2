<?php

namespace App\Services\General;

use App\Contexts\ChannelContext;
use App\Enums\Channel;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Cache;
use Modules\Catalog\Http\Resources\General\CategoryNavbarResource;
use Modules\Catalog\Models\Category;

// Nav-bar data for `GET v1/general/nav-data` (legacy HomeController::navData, which calls the nav path of
// legacy app/Services/General/ lines 40-61 and 407-496 of the home service).
// Deliberately not a port of that home service: ADR 0039 deleted it and forbids recreating it.
// Only the nav-bar cache key and the category tree live here; there is no home aggregate payload.
class NavDataService
{
    private const CACHE_KEY = 'home-nav-bar';

    private const NAV_BAR_LEVELS = [1, 2, 3];

    public function __construct(
        private readonly ChannelContext $channelContext,
    ) {}

    private function cacheKey(string $key): string
    {
        $cacheKey = $this->channelContext->getChannel()->value.':'.$key;

        return $cacheKey;
    }

    public function getNavData(?int $level = null): mixed
    {
        $depth = $level !== null ? max(1, min($level, 3)) : 3;

        $cacheKey = $level !== null
            ? $this->cacheKey(self::CACHE_KEY.":level:{$depth}")
            : $this->cacheKey(self::CACHE_KEY);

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
            $cacheKey = $ch.':'.self::CACHE_KEY;
            Cache::forget($cacheKey);

            foreach (self::NAV_BAR_LEVELS as $level) {
                Cache::forget("{$cacheKey}:level:{$level}");
            }
        }
    }
}
