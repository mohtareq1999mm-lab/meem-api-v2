<?php

declare(strict_types=1);

namespace Modules\Order\Services\Shipment\Contracts;

use Modules\Order\DTOs\Shipping\CarrierWebhookEvent;

interface VerifiesCarrierWebhooks
{
    public function verifyWebhook(string $payload, string $signature): CarrierWebhookEvent;
}
