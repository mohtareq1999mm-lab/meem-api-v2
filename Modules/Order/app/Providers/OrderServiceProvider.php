<?php

namespace Modules\Order\Providers;

use Modules\Order\Services\OrderDomainConsequences;
use Modules\Order\Services\OrderTransitionConsequences;
use Modules\Order\Services\Shipment\Outbox\CarrierCancellationOutboxProcessor;
use Modules\Order\Services\Shipment\Outbox\CarrierCancellationOutboxReconciler;
use Modules\Order\Services\Shipment\Outbox\ShippingOutboxProcessor;
use Modules\Order\Services\Shipment\Outbox\ShippingOutboxReconciler;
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

        // The transition executor's domain consequences: invoice, coupon consumption, promotion usage,
        // inventory restore, coupon reservation release, customer metrics and the lifecycle events, all ported
        // from the legacy executor's inline branches (B8i4b2). The fulfillment cascade stays a documented seam
        // until the fulfillment domain lands.
        $this->app->bind(OrderTransitionConsequences::class, OrderDomainConsequences::class);

        // The durable shipping outbox has exactly one production processor pair (legacy AppServiceProvider
        // bound the same two classes): provider cancellation intents and their provider-lookup reconciliation.
        $this->app->bind(ShippingOutboxProcessor::class, CarrierCancellationOutboxProcessor::class);
        $this->app->bind(ShippingOutboxReconciler::class, CarrierCancellationOutboxReconciler::class);
    }
}
