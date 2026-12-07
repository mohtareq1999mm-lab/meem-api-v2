<?php

declare(strict_types=1);

namespace Modules\Order\Services\Shipment\Contracts;

use Modules\Order\DTOs\Shipping\CarrierBulkResult;

interface ProcessesCarrierBulk
{
    /** @param array<string,mixed> $parameters */
    public function processBulk(array $parameters): CarrierBulkResult;
}
