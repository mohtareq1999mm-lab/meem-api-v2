<?php

declare(strict_types=1);

namespace Modules\Order\Enums\Shipping;

/**
 * Discriminator recorded on audit-only shipment override timeline events.
 */
enum ShipmentOverrideKind: string
{
    case PROVIDER = 'provider';
}
