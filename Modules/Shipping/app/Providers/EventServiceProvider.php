<?php

namespace Modules\Shipping\Providers;

use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Modules\Shipping\Models\PickupLocation;
use Modules\Shipping\Observers\PickupLocationObserver;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event handler mappings for the module.
     *
     * Laravel discovers listeners only in the application's own event service provider, not in this one.
     * List the module's listeners here, or add the module's Listeners directory to the application's
     * discovery paths with withEvents(discover: [...]) in bootstrap/app.php.
     *
     * @var array<string, array<int, string>>
     */
    protected $listen = [];

    /**
     * Model observers (legacy app/Providers/EventServiceProvider.php line 294).
     *
     * @var array<class-string, array<int, class-string>|class-string>
     */
    protected $observers = [
        PickupLocation::class => [PickupLocationObserver::class],
    ];

    /**
     * Keep Laravel's email verification listener from being registered once more for this module.
     *
     * The application's event service provider already registers it; without this override,
     * each module would send the verification email again.
     */
    protected function configureEmailVerification(): void {}
}
