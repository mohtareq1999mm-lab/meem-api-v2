<?php

declare(strict_types=1);

namespace Modules\Order\Services\Shipment\Contracts;

use Modules\Order\DTOs\Shipping\CarrierCodEvidence;

/**
 * Financial evidence only. COD evidence can never complete a payment or
 * mutate an order, shipment, or fulfillment state.
 */
interface ProvidesCodEvidence
{
    /** @param array<string,mixed> $parameters */
    public function codEvidence(array $parameters): CarrierCodEvidence;
}
