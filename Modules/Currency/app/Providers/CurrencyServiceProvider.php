<?php

namespace Modules\Currency\Providers;

use Nwidart\Modules\Support\ModuleServiceProvider;

class CurrencyServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Currency';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'currency';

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
