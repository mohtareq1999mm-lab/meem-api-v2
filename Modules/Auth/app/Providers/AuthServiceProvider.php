<?php

namespace Modules\Auth\Providers;

use Modules\Auth\Contracts\PostAuthentication;
use Modules\Auth\Services\NullPostAuthentication;
use Nwidart\Modules\Support\ModuleServiceProvider;

class AuthServiceProvider extends ModuleServiceProvider
{
    /**
     * Register the module's container bindings.
     */
    public function register(): void
    {
        parent::register();

        // ADR 0029: the Cart and Currency modules do not exist yet, so the post-authentication seam is bound
        // to the no-op implementation: legacy eligibility, no guest cart merge payload. Those modules rebind it.
        $this->app->singleton(PostAuthentication::class, NullPostAuthentication::class);
    }

    /**
     * The name of the module.
     */
    protected string $name = 'Auth';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'auth';

    /**
     * Command classes to register.
     *
     * @var string[]
     */
    // protected array $commands = [];

    /**
     * Provider classes to register.
     *
     * @var string[]
     */
    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];
}
