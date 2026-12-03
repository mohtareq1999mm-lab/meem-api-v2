<?php

namespace Modules\Geo\Providers;

use Nwidart\Modules\Support\ModuleServiceProvider;

class GeoServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Geo';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'geo';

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
