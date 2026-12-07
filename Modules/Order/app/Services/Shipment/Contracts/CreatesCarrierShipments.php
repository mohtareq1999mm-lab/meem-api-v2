<?php

declare(strict_types=1);

namespace Modules\Order\Services\Shipment\Contracts;

use Modules\Order\DTOs\Shipping\CarrierShipment;

interface CreatesCarrierShipments
{
    /** @param array<string,mixed> $parameters */
    public function createShipment(array $parameters): CarrierShipment;
}
