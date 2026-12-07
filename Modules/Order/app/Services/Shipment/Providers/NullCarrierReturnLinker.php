<?php

declare(strict_types=1);

namespace Modules\Order\Services\Shipment\Providers;

use Modules\Order\DTOs\Shipping\CarrierReturnLink;
use Modules\Order\Exceptions\CarrierReturnLinkSkipped;
use Modules\Order\Services\Shipment\Contracts\LinksCarrierReturns;

/**
 * Inert default until the returns domain is ported. Legacy semantics for "no
 * suitable return request" are preserved: the caller skips the link and the
 * canonical shipment status stays authoritative.
 */
final class NullCarrierReturnLinker implements LinksCarrierReturns
{
    public function linkReturn(array $parameters): CarrierReturnLink
    {
        throw new CarrierReturnLinkSkipped('Carrier return linking is not ported yet.');
    }
}
