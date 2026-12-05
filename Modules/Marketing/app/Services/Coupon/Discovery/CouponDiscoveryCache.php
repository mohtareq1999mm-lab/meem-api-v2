<?php

namespace Modules\Marketing\Services\Coupon\Discovery;

use App\Enums\FrontendResource;
use BadMethodCallException;
use Illuminate\Support\Facades\Cache;
use Throwable;

// Parity port of legacy app/Services/Coupon/Discovery/CouponDiscoveryCache.php (all lines).
// Targeted invalidation for customer coupon discovery caches: a version counter (works on any
// store) plus a tag flush (promptly drops tagged index entries where supported).
class CouponDiscoveryCache
{
    public const VERSION_KEY = 'coupon:discovery:version';

    public static function version(): int
    {
        try {
            return (int) Cache::get(self::VERSION_KEY, 0);
        } catch (Throwable) {
            return 0;
        }
    }

    public static function invalidate(): void
    {
        try {
            Cache::increment(self::VERSION_KEY);
        } catch (Throwable $e) {
            report($e);
        }

        try {
            Cache::tags([FrontendResource::COUPONS->value])->flush();
        } catch (BadMethodCallException) {
            // Store lacks tagging; version-keyed keys already bust.
        } catch (Throwable $e) {
            report($e);
        }
    }
}
