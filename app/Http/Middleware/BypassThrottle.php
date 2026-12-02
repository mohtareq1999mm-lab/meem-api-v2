<?php

namespace App\Http\Middleware;

use Illuminate\Cache\RateLimiter;

/**
 * The `throttle` alias: a BYPASSABLE policy.
 * Parity port of legacy app/Http/Middleware/BypassThrottle.php lines 14-20.
 */
class BypassThrottle extends PolicyThrottle
{
    public function __construct(RateLimiter $limiter)
    {
        parent::__construct($limiter, failClosed: false);
    }
}
