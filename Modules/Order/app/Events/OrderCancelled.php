<?php

declare(strict_types=1);

namespace Modules\Order\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Parity port of legacy app/Events/OrderCancelled.php (all 21 lines).
 *
 * Emitted inside the order transition transaction. Event-level deferral guarantees inventory-restore +
 * notifications only fire on commit.
 */
class OrderCancelled implements ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public $order,
    ) {}
}
