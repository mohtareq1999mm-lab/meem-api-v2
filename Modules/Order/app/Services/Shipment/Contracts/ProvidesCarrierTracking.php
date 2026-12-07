<?php

declare(strict_types=1);

namespace Modules\Order\Services\Shipment\Contracts;

use Modules\Order\DTOs\Shipping\CarrierTrackingSnapshot;

interface ProvidesCarrierTracking
{
    public function tracking(string $externalShipmentId): CarrierTrackingSnapshot;
}
