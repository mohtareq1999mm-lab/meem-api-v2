<?php

namespace App\Providers;

use App\Services\Guest\GuestIdentityService;
use App\Services\Guest\GuestOrderTokenService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class RateLimitServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap services.
     *
     * Only guest-checkout public surfaces are registered here. They are
     * consumed by the dedicated `guest.throttle` middleware, which does NOT
     * inherit the project-wide disable_rate_limiting bypass: protected public
     * guest endpoints must fail closed.
     */
    public function boot(): void
    {
        foreach ((array) config('guest_checkout.throttle', []) as $name => $settings) {
            if (! is_array($settings)) {
                continue;
            }

            $max = max(1, (int) ($settings['max'] ?? 60));
            $decay = max(1, (int) ($settings['decay'] ?? 1));

            RateLimiter::for($name, function (Request $request) use ($max, $decay, $name) {
                $limits = [
                    Limit::perMinutes($decay, $max)->by($this->guestKey($request)),
                ];

                // High-value surfaces also get an IP-scoped ceiling so that
                // rotating guest identities cannot multiply the budget.
                // guest_session joins it per D8: session-creation identity
                // farming from one IP is capped at the same 3x ceiling.
                // The key is namespaced differently from guestKey()'s
                // anonymous fallback ('ip:…'); sharing that string made both
                // limits hit ONE counter, silently halving the budget.
                if (in_array($name, ['guest_checkout', 'guest_payment', 'guest_session'], true)) {
                    $limits[] = Limit::perMinutes($decay, $max * 3)->by('ceiling:ip:'.(string) $request->ip());
                }

                // #81: the cancellation OTP budget is ALSO counted per token
                // hash, so rotating client IPs cannot multiply the send
                // budget of one cancellation link. The raw token never
                // becomes part of a cache key.
                if ($name === 'guest_cancel_otp') {
                    $token = $request->input('token');

                    if (is_string($token) && $token !== '') {
                        $limits[] = Limit::perMinutes($decay, $max)->by(
                            'token:'.app(GuestOrderTokenService::class)->hash($token)
                        );
                    }
                }

                return $limits;
            });
        }
        // B8i6e3: provider-facing payment endpoints (legacy routes/api.php lines 146-162). Legacy left these two
        // limiter definitions commented out in AppServiceProvider, so the route middleware names resolved to
        // nothing; the documented 20/minute per-IP budget is registered here so the endpoints actually throttle.
        RateLimiter::for('payment-callback', function (Request $request) {
            return Limit::perMinute(20)->by((string) $request->ip());
        });

        // B7a: legacy AppServiceProvider documented this budget (60/minute per user, IP fallback) but left the
        // definition commented out, so `throttle:analytics` resolved to nothing. Registered here so the
        // dashboard endpoints actually throttle; the JSON 429 body matches the legacy commented definition.
        RateLimiter::for('analytics', function (Request $request) {
            return Limit::perMinute(60)
                ->by((string) ($request->user()?->id ?: $request->ip()))
                ->response(function (Request $request, array $headers) {
                    return response()->json(['success' => false, 'message' => __('message.too_many_requests'), 'data' => null], 429, $headers);
                });
        });

        RateLimiter::for('payment-webhook', function (Request $request) {
            return Limit::perMinute(20)->by((string) $request->ip());
        });
    }

    /**
     * Per-guest identity when the verified credential is present, otherwise
     * per client IP. Never trusts a client-supplied identifier.
     */
    private function guestKey(Request $request): string
    {
        try {
            $identity = app(GuestIdentityService::class)->current($request);

            if ($identity) {
                return 'guest:'.$identity->id;
            }
        } catch (\Throwable $e) {
            // Lookup failure must not silently fall back to a weaker key when
            // the backend is broken; the middleware turns the throw into a
            // fail-closed 429. Re-throw here.
            throw $e;
        }

        return 'ip:'.(string) $request->ip();
    }
}
