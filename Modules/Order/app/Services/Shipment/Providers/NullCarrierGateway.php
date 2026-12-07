<?php

declare(strict_types=1);

namespace Modules\Order\Services\Shipment\Providers;

use Modules\Order\DTOs\Shipping\CarrierGatewayContext;
use Modules\Order\Enums\Shipping\CarrierCapability;
use Modules\Order\Services\Shipment\Contracts\CarrierGatewayContract;

/**
 * Disabled placeholder adapter. It performs no outbound work and declares no
 * capabilities; real adapters arrive only after capability verification.
 */
class NullCarrierGateway implements CarrierGatewayContract
{
    public function __construct(private readonly CarrierGatewayContext $context) {}

    public function context(): CarrierGatewayContext
    {
        return $this->context;
    }

    /** @return list<CarrierCapability> */
    public function capabilities(): array
    {
        return [];
    }
}
