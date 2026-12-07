<?php

declare(strict_types=1);

namespace Modules\Order\DTOs\Shipping;

use Modules\Order\Enums\Shipping\ShippingWebhookIngestOutcome;

/** Result of one webhook ingest attempt; no lifecycle authority. */
final class ShippingWebhookIngestResult
{
    public function __construct(
        public readonly ShippingWebhookIngestOutcome $outcome,
        public readonly ?string $eventKey = null,
        public readonly ?int $retryAfter = null,
    ) {}
}
