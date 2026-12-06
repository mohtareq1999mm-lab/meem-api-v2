<?php

declare(strict_types=1);

namespace Modules\Order\Enums;

use BenSampo\Enum\Enum;

/**
 * Legacy prefixed order-status vocabulary — parity port of Marvel\Enums\OrderStatus
 * (legacy packages/marvel/src/Enums/OrderStatus.php, all lines).
 *
 * v2's canonical lifecycle codes live in OrderFlowService::ALL_STATUS_CODES. This enum exists only for the
 * `orders.order_status` mirror that legacy readers (tracking timeline, admin views) still consume
 * (ADR 0004, deviation D4). BenSampo stays for enum parity (ADR 0025).
 */
final class LegacyOrderStatus extends Enum
{
    public const PENDING = 'order-pending';

    public const PROCESSING = 'order-processing';

    public const COMPLETED = 'order-completed';

    public const CANCELLED = 'order-cancelled';

    public const REFUNDED = 'order-refunded';

    public const FAILED = 'order-failed';

    public const AT_LOCAL_FACILITY = 'order-at-local-facility';

    public const OUT_FOR_DELIVERY = 'order-out-for-delivery';

    public const READY_FOR_PICKUP = 'order-ready-for-pickup';
}
