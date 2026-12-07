<?php

declare(strict_types=1);

namespace Modules\Order\Services\Shipment\Providers;

use Modules\Order\Models\ShippingProviderEvent;
use Modules\Order\Models\ShippingWebhookEvent;
use Modules\Order\Services\Shipment\Contracts\RecordsCarrierEvidence;

/**
 * Inert default: no evidence domain is ported yet, so there is nothing to
 * record. Bound until CarrierEvidenceRecorder arrives with the returns and COD
 * tickets, exactly like UnboundShippingProviderPoller for polling.
 */
final class NullCarrierEvidenceRecorder implements RecordsCarrierEvidence
{
    public function record(ShippingWebhookEvent $webhook, ShippingProviderEvent $event): void
    {
        // No evidence domain yet: recording is a deliberate no-op.
    }
}
