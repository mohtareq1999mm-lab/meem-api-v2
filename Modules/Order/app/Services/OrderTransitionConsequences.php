<?php

declare(strict_types=1);

namespace Modules\Order\Services;

use Modules\Order\Models\Order;

/**
 * Everything a status transition does OUTSIDE the order row itself: the domain side effects and the
 * lifecycle events.
 *
 * The executor is the single transition writer (ADR 0004) and owns the gates, the order mirrors, the
 * status history and the audit trail. The domains behind these hooks are ported on their own tickets
 * (invoices B8f, inventory B9, coupons B2, fulfillments/shipments, customer metrics), so each hook is a
 * documented seam instead of a silently missing side effect: the default binding in OrderServiceProvider is
 * a no-op, and each domain ticket replaces one hook without touching the executor.
 *
 * Every hook runs inside the caller's order transaction unless stated otherwise, so an implementation may
 * throw to roll the whole transition back (the legacy coupon-consumption contract does exactly that).
 */
interface OrderTransitionConsequences
{
    /** The order left `pending` for the first time: generate its invoice once. */
    public function invoiceGenerated(Order $order, string $previousStatus): void;

    /** `completed`: commit coupon usage (fail-closed) and finalize promotion usage. */
    public function couponUsageCommitted(Order $order): void;

    public function promotionUsageFinalized(Order $order): void;

    /** `completed`: commit the inventory reservation. */
    public function inventoryCommitted(Order $order): void;

    /** `cancelled`: restore committed stock, or release an active reservation. */
    public function inventoryReleasedOrRestored(Order $order, bool $wasCommitted): void;

    /** `cancelled` on an unpaid order: return the promotion usage (legacy Rule 17). */
    public function promotionUsageDecremented(Order $order): void;

    /** `cancelled`: release the coupon reservation. */
    public function couponReservationReleased(Order $order): void;

    /** `cancelled`: cascade the cancellation to open fulfillments. */
    public function fulfillmentsCancelled(Order $order, ?string $reason): void;

    /** `completed`: rebuild the customer metrics (deferred to afterCommit). */
    public function metricsRebuilt(Order $order): void;

    /** Every transition, after the order row is written. */
    public function statusChanged(Order $order, string $previousStatus, string $status, ?int $actorId, string $actorType): void;

    public function orderCancelled(Order $order): void;

    public function orderDelivered(Order $order): void;

    public function paymentSucceeded(Order $order): void;
}
