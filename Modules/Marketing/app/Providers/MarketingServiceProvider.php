<?php

namespace Modules\Marketing\Providers;

use Nwidart\Modules\Support\ModuleServiceProvider;

class MarketingServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Marketing';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'marketing';

    /**
     * Provider classes to register.
     *
     * @var string[]
     */
    protected array $providers = [
        RouteServiceProvider::class,
    ];
}
