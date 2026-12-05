<?php

namespace App\Providers;

use App\Contexts\ChannelContext;
use App\Models\Import;
use App\Notifications\Channels\NullFcmChannel;
use App\Otp\FailingGateway;
use App\Otp\Gateways\LocalGateway;
use App\Otp\OtpInterface;
use App\Policies\ImportPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Legacy loads packages/marvel/config/constants.php through ShopServiceProvider (line 230).
        require_once __DIR__.'/../Support/constants.php';

        // Legacy AppServiceProvider line 32: one channel context per request.
        $this->app->singleton(ChannelContext::class);

        // Parity port of legacy AppServiceProvider lines 77-106 (ADR 0003): one resolution for every OTP consumer.
        // A configured-but-broken gateway fails loud in production (FailingGateway) and falls back to the local
        // gateway outside production. Throwing at call time keeps the failure inside the endpoint's handling.
        $this->app->bind(OtpInterface::class, function () {
            $name = (string) config('auth.active_otp_gateway', 'twilio');
            $class = 'App\\Otp\\Gateways\\'.ucfirst($name).'Gateway';

            $notProduction = ! app()->environment('production');

            if (! class_exists($class)) {
                $message = "OTP gateway [{$name}] is not implemented.";

                if ($notProduction) {
                    report(new \RuntimeException($message));

                    return new LocalGateway;
                }

                return new FailingGateway($message);
            }

            try {
                return new $class;
            } catch (\Throwable $e) {
                report($e);

                if ($notProduction) {
                    return new LocalGateway;
                }

                return new FailingGateway('OTP gateway unavailable: '.$e->getMessage());
            }
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Parity: legacy AppServiceProvider lines 266-268. `login`, `sensitive`, `authenticated` and
        // `admin` limiters are commented out in legacy, so they are intentionally NOT defined here.
        // An undefined named limiter lets the request through, exactly as in legacy.
        RateLimiter::for('otp', function (Request $request) {
            return Limit::perMinute(3)->by((string) $request->ip());
        });

        // Parity: legacy RouteServiceProvider lines 108-114 register the `cart` limiter (active there,
        // unlike the commented-out ones above). Cart mutations lock rows, so 20/min per user or IP.
        RateLimiter::for('cart', function (Request $request) {
            return Limit::perMinute(20)->by(optional($request->user())->id ?: $request->ip());
        });

        // T7 (owner decision, option أ): legacy notifications use the `fcm` channel, which belongs to the
        // Notifications module. Until it lands the channel is a no-op so admin notifications never fail.
        Notification::extend('fcm', fn () => new NullFcmChannel);

        // Parity: legacy AuthServiceProvider registers the import/file-operation policy.
        // Super admins see every operation, everyone else only their own (K6c).
        Gate::policy(Import::class, ImportPolicy::class);
    }
}
