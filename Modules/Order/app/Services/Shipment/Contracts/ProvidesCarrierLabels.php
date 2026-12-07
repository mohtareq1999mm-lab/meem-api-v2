<?php

declare(strict_types=1);

namespace Modules\Order\Services\Shipment\Contracts;

use Modules\Order\DTOs\Shipping\CarrierLabel;

interface ProvidesCarrierLabels
{
    public function label(string $externalShipmentId): CarrierLabel;
}
