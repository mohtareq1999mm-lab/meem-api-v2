<?php

declare(strict_types=1);

namespace Modules\Marketing\Events\Coupons;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Modules\Users\Models\User;

/**
 * Fired after customer metrics are rebuilt post order completion — parity port of legacy
 * app/Events/Coupons/CustomerMetricsUpdated.php (all 21 lines).
 *
 * Distribution listener fans out ONLY to coupons whose trees read metrics.
 */
class CustomerMetricsUpdated implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly User $user,
        public readonly ?int $orderId = null,
    ) {}
}
