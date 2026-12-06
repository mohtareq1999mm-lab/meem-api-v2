<?php

namespace Modules\Order\Providers;

use Modules\Order\Services\NullOrderTransitionConsequences;
use Modules\Order\Services\OrderTransitionConsequences;
use Nwidart\Modules\Support\ModuleServiceProvider;

class OrderServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Order';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'order';

    /**
     * Provider classes to register.
     *
     * @var string[]
     */
    protected array $providers = [
        RouteServiceProvider::class,
    ];

    public function register(): void
    {
        parent::register();

        // The transition executor's domain consequences. No-op until the invoice, inventory, coupon,
        // fulfillment and metrics domains are ported; each of those tickets swaps in its own binding.
        $this->app->bind(OrderTransitionConsequences::class, NullOrderTransitionConsequences::class);
    }
}
