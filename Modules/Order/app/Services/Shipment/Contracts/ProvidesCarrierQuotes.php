<?php

declare(strict_types=1);

namespace Modules\Order\Services\Shipment\Contracts;

use Modules\Order\DTOs\Shipping\CarrierQuote;

interface ProvidesCarrierQuotes
{
    /** @param array<string,mixed> $parameters */
    public function quote(array $parameters): CarrierQuote;
}
