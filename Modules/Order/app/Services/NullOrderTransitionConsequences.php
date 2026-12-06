<?php

declare(strict_types=1);

namespace Modules\Order\Services;

use Modules\Order\Models\Order;

/**
 * Default binding: the transition executor runs with no domain consequences attached.
 *
 * This is the state of the port while the invoice, inventory, coupon, fulfillment and metrics domains are
 * still unported (see the OrderTransitionConsequences docblock and the B8d2b2 ticket deviations). Each
 * domain ticket swaps in a real implementation through the container binding, so the executor never changes.
 */
class NullOrderTransitionConsequences implements OrderTransitionConsequences
{
    public function invoiceGenerated(Order $order, string $previousStatus): void {}

    public function couponUsageCommitted(Order $order): void {}

    public function promotionUsageFinalized(Order $order): void {}

    public function inventoryCommitted(Order $order): void {}

    public function inventoryReleasedOrRestored(Order $order, bool $wasCommitted): void {}

    public function promotionUsageDecremented(Order $order): void {}

    public function couponReservationReleased(Order $order): void {}

    public function fulfillmentsCancelled(Order $order, ?string $reason): void {}

    public function metricsRebuilt(Order $order): void {}

    public function statusChanged(Order $order, string $previousStatus, string $status, ?int $actorId, string $actorType): void {}

    public function orderCancelled(Order $order): void {}

    public function orderDelivered(Order $order): void {}

    public function paymentSucceeded(Order $order): void {}
}
