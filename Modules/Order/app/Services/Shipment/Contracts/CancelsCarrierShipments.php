<?php

declare(strict_types=1);

namespace Modules\Order\Services\Shipment\Contracts;

use Modules\Order\DTOs\Shipping\CarrierShipment;

interface CancelsCarrierShipments
{
    public function cancelShipment(string $externalShipmentId): CarrierShipment;
}
