<?php

namespace Modules\Invoice\Providers;

use Nwidart\Modules\Support\ModuleServiceProvider;

class InvoiceServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Invoice';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'invoice';

    /**
     * Provider classes to register.
     *
     * @var string[]
     */
    protected array $providers = [
        RouteServiceProvider::class,
    ];
}
