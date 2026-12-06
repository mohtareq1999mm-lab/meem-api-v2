<?php

declare(strict_types=1);

namespace Modules\Order\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Parity port of legacy app/Events/PaymentSucceeded.php (all 28 lines).
 *
 * Emitted inside payment-completion transactions on the COD/Cashier paths. Event-level
 * ShouldDispatchAfterCommit is the supported deferral mechanism: a rollback discards the whole fan-out.
 *
 * F-14 contract: $order MUST be a valid persisted Order model, never null. Producers guard before
 * dispatch; consumers still return early on an invalid order.
 */
class PaymentSucceeded implements ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public $order,
    ) {}
}
