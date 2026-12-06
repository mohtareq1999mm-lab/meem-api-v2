<?php

namespace Modules\Warehouse\Providers;

use Illuminate\Support\Facades\Event;
use Modules\Warehouse\Events\FulfillmentProgressed;
use Modules\Warehouse\Listeners\SyncOrderWithFulfillmentProgress;
use Nwidart\Modules\Support\ModuleServiceProvider;

class WarehouseServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Warehouse';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'warehouse';

    /**
     * Provider classes to register.
     *
     * @var string[]
     */
    protected array $providers = [
        RouteServiceProvider::class,
    ];

    public function boot(): void
    {
        parent::boot();

        // Fulfillment milestones converge the order through the authoritative Order Flow service
        // (convergent nudges; illegal steps are logged skips, never forced).
        // See FulfillmentOrderSyncService for the transition matrix.
        Event::listen(FulfillmentProgressed::class, SyncOrderWithFulfillmentProgress::class);
    }
}
