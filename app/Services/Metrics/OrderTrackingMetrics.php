<?php

declare(strict_types=1);

namespace App\Services\Metrics;

use Illuminate\Cache\RedisStore;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Order tracking counters — parity port of legacy app/Services/Metrics/OrderTrackingMetrics.php
 * (all 96 lines).
 *
 * Deviation 1 (see the B8i4b1 ticket doc): the legacy listing helpers probed
 * `method_exists(Cache::getStore(), 'getRedis')` and then called `Cache::getRedis()`; the port narrows the
 * store to RedisStore instead — the same behaviour for the redis driver, and array/file stores still report
 * no metrics — without relying on a dynamic method call.
 */
class OrderTrackingMetrics
{
    /**
     * Increment status change counter.
     */
    public static function incrementStatusChange(string $oldStatus, string $newStatus): void
    {
        $key = "metrics:order_status_change:{$oldStatus}_to_{$newStatus}";

        try {
            Cache::increment($key);
        } catch (Throwable) {
            // fallback for array driver
            $current = (int) Cache::get($key, 0);
            Cache::put($key, $current + 1);
        }
    }

    /**
     * Record tracking access.
     */
    public static function incrementTrackingAccess(string $accessType): void
    {
        $key = "metrics:order_tracking_access:{$accessType}";

        try {
            Cache::increment($key);
        } catch (Throwable) {
            $current = (int) Cache::get($key, 0);
            Cache::put($key, $current + 1);
        }
    }

    /**
     * Record payment verification result.
     */
    public static function incrementPaymentVerification(string $result): void
    {
        $key = "metrics:payment_verification:{$result}";

        try {
            Cache::increment($key);
        } catch (Throwable) {
            $current = (int) Cache::get($key, 0);
            Cache::put($key, $current + 1);
        }
    }

    /**
     * Get all metrics (for monitoring dashboard).
     *
     * @return array<string, mixed>
     */
    public static function getAllMetrics(): array
    {
        $store = Cache::getStore();

        if (! $store instanceof RedisStore) {
            return [];
        }

        try {
            $prefix = config('cache.prefix') ? config('cache.prefix').':' : '';
            $keys = $store->connection()->keys($prefix.'metrics:*');
            $metrics = [];

            foreach ($keys as $key) {
                $cleanKey = str_replace($prefix, '', $key);
                $metrics[$cleanKey] = Cache::get($cleanKey, 0);
            }

            return $metrics;
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Reset metrics (daily cron).
     */
    public static function reset(): void
    {
        $store = Cache::getStore();

        if (! $store instanceof RedisStore) {
            return;
        }

        try {
            $prefix = config('cache.prefix') ? config('cache.prefix').':' : '';
            $keys = $store->connection()->keys($prefix.'metrics:*');

            foreach ($keys as $key) {
                Cache::forget(str_replace($prefix, '', $key));
            }
        } catch (Throwable) {
            // ignore
        }
    }
}
