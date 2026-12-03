<?php

namespace Modules\Shipping\Providers;

use Nwidart\Modules\Support\ModuleServiceProvider;

class ShippingServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Shipping';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'shipping';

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
