<?php

declare(strict_types=1);

namespace Modules\Order\Services\Shipment\Outbox;

use Modules\Order\Models\ShippingOutbox;

final class DefaultShippingOutboxReconciler implements ShippingOutboxReconciler
{
    public function reconcile(ShippingOutbox $outbox): ShippingOutboxResult
    {
        return ShippingOutboxResult::unknown('shipping.outbox.reconciler_unconfigured');
    }
}
