<?php

use App\Exceptions\Handler;
use App\Http\Middleware\BypassThrottle;
use App\Http\Middleware\ChannelMiddleware;
use App\Http\Middleware\CheckLangMiddleware;
use App\Http\Middleware\EncryptCookies;
use App\Http\Middleware\GuestCookieRefresh;
use App\Http\Middleware\GuestCsrf;
use App\Http\Middleware\GuestOrigin;
use App\Http\Middleware\GuestRateLimit;
use App\Http\Middleware\GuestSession;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withSingletons([
        ExceptionHandler::class => Handler::class,
    ])
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Legacy Kernel 'api' group (line 48): resolve X-Channel before the route runs.
        // Legacy Kernel 'api' group (lines 42-49): cookie transport on API routes, then the channel resolver.
        $middleware->prependToGroup('api', EncryptCookies::class);
        $middleware->appendToGroup('api', AddQueuedCookiesToResponse::class);
        $middleware->appendToGroup('api', ChannelMiddleware::class);
        $middleware->alias([
            'throttle' => BypassThrottle::class,
            'throttle.failclosed' => GuestRateLimit::class,
            'lang' => CheckLangMiddleware::class,
            // B8h1 guest surfaces: one Origin guard on the group, then the derived per-route stack.
            'guest.throttle' => GuestRateLimit::class,
            'guest.csrf' => GuestCsrf::class,
            'guest.origin' => GuestOrigin::class,
            'guest.session' => GuestSession::class,
            'guest.cookie_refresh' => GuestCookieRefresh::class,
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
