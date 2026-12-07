<?php

declare(strict_types=1);

namespace Modules\Order\Services\Shipment\Outbox;

use Modules\Order\Models\ShippingOutbox;

final class DefaultShippingOutboxProcessor implements ShippingOutboxProcessor
{
    public function process(ShippingOutbox $outbox): ShippingOutboxResult
    {
        return ShippingOutboxResult::unknown('shipping.outbox.processor_unconfigured');
    }
}
