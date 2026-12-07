<?php

declare(strict_types=1);

namespace Modules\Order\Services\Shipment\Outbox;

use Modules\Order\Models\ShippingOutbox;

interface ShippingOutboxProcessor
{
    public function process(ShippingOutbox $outbox): ShippingOutboxResult;
}
