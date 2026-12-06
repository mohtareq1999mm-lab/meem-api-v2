<?php

declare(strict_types=1);

namespace Modules\Order\Enums;

use Modules\Order\Models\Shipment;

/**
 * Shipment lifecycle — parity port of legacy app/Enums/ShipmentStatus.php (all lines).
 *
 * Phase 8 (P8-2 / F8-9): the enum owns no competing DAG; it projects the single authoritative
 * Shipment::allowedTransitions() map. Unknown values yield no transitions (fail-closed).
 */
enum ShipmentStatus: string
{
    case PENDING = 'pending';
    case LABEL_CREATED = 'label_created';
    case PICKED_UP = 'picked_up';
    case IN_TRANSIT = 'in_transit';
    case OUT_FOR_DELIVERY = 'out_for_delivery';
    case DELIVERED = 'delivered';
    case FAILED_DELIVERY = 'failed_delivery';
    case RETURNED = 'returned';
    case DELAYED = 'delayed';
    case CANCELLED = 'cancelled';

    /**
     * @return array<int, self>
     */
    public function allowedTransitions(): array
    {
        $mapped = [];

        foreach (Shipment::allowedTransitions($this->value) as $target) {
            $case = self::tryFrom($target);

            if ($case !== null) {
                $mapped[] = $case;
            }
        }

        return $mapped;
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }
}
