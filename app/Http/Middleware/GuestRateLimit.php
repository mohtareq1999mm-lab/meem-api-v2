<?php

namespace App\Http\Middleware;

use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Fail-closed throttle, used through the `throttle.failclosed` alias.
 * Parity port of legacy app/Http/Middleware/GuestRateLimit.php lines 38-75.
 */
class GuestRateLimit extends PolicyThrottle
{
    public function __construct(RateLimiter $limiter)
    {
        parent::__construct($limiter, failClosed: true);
    }

    protected function enforce($request, \Closure $next, ...$args)
    {
        try {
            return parent::enforce($request, $next, ...$args);
        } catch (ThrottleRequestsException $e) {
            $headers = $e->getHeaders();

            return response()->json([
                'status' => 429,
                'message' => __('guest_checkout.rate_limited'),
                'success' => false,
                'retry_after' => (int) ($headers['Retry-After'] ?? 60),
            ], 429, $headers);
        } catch (HttpException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'status' => 429,
                'message' => __('guest_checkout.rate_limited'),
                'success' => false,
                'retry_after' => 60,
            ], 429)->header('Retry-After', '60');
        }
    }
}
