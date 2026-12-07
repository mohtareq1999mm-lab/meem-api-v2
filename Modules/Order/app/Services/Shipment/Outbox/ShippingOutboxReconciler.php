<?php

declare(strict_types=1);

namespace Modules\Order\Services\Shipment\Outbox;

use Modules\Order\Models\ShippingOutbox;

interface ShippingOutboxReconciler
{
    public function reconcile(ShippingOutbox $outbox): ShippingOutboxResult;
}
