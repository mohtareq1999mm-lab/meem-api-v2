<?php

namespace App\Http\Middleware;

use Illuminate\Cache\RateLimiter;
use Illuminate\Routing\Middleware\ThrottleRequests;

/**
 * Parity port of legacy app/Http/Middleware/PolicyThrottle.php lines 99-130.
 *
 * Subclasses choose the policy in their constructor:
 *  - failClosed (GuestRateLimit): enforces even when rate limiting is disabled globally.
 *  - bypassable (BypassThrottle): passes through when rate limiting is disabled via config.
 */
abstract class PolicyThrottle extends ThrottleRequests
{
    public function __construct(RateLimiter $limiter, private readonly bool $failClosed)
    {
        parent::__construct($limiter);
    }

    public function handle($request, \Closure $next, $maxAttempts = 60, $decayMinutes = 1, $prefix = '')
    {
        if (! $this->failClosed && config('app.disable_rate_limiting', true)) {
            return $next($request);
        }

        // A non-numeric string is a limiter NAME: it must reach the parent
        // with exactly three arguments.
        if (is_string($maxAttempts) && ! ctype_digit($maxAttempts)) {
            return $this->enforce($request, $next, $maxAttempts);
        }

        return $this->enforce($request, $next, $maxAttempts, $decayMinutes, $prefix);
    }

    protected function enforce($request, \Closure $next, ...$args)
    {
        return parent::handle($request, $next, ...$args);
    }
}
