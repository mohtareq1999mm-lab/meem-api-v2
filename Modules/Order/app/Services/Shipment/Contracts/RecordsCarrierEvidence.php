<?php

declare(strict_types=1);

namespace Modules\Order\Services\Shipment\Contracts;

use Modules\Order\Models\ShippingProviderEvent;
use Modules\Order\Models\ShippingWebhookEvent;

/**
 * #181: application seam between normalized provider events and the
 * evidence-only recorders (carrier returns, COD cash). It never creates a
 * return request, mutates payment, order, fulfillment or inventory state, or
 * dispatches an event.
 *
 * The legacy processor depended on the concrete CarrierEvidenceRecorder; this
 * port depends on the seam so the recorder can arrive with the domains it
 * reads (returns, delivery attempts, PODs, COD cash) without changing the
 * processor.
 */
interface RecordsCarrierEvidence
{
    public function record(ShippingWebhookEvent $webhook, ShippingProviderEvent $event): void;
}
