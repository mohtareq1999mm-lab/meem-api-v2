<?php

declare(strict_types=1);

namespace Modules\Order\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Order\Models\Order;

/**
 * ADR 0004: the single statement of "may this order be marked delivered?" — parity port of legacy
 * app/Services/Order/DeliveryCompletionInvariant.php (all 59 lines).
 *
 * Two callers ask this question with different failure shapes:
 *  - the shipment completion path (`maybeCompleteOrder()`): `false` means "stay as-is";
 *  - `OrderTransitionService`: the normal `delivered` transition, where `false` maps to
 *    DELIVER_TRANSITION_BLOCKED and the audited force path bypasses it.
 *
 * Neither caller may restate the payment / fulfillment / delivered rule. This class is a pure read-only
 * predicate: no writes, no exceptions, no events.
 */
class DeliveryCompletionInvariant
{
    /**
     * "Paid" = the order's lifecycle payment status is success, or at least one transaction settled as
     * paid. The transaction arm covers orders whose payment_status mirror lags a verified gateway
     * transaction.
     */
    public function isPaid(Order $order): bool
    {
        if (($order->payment_status ?? null) === Order::PAYMENT_STATUS_SUCCESS) {
            return true;
        }

        return $order->transactions()->where('status', 'paid')->exists();
    }

    /**
     * Paid + at least one fulfillment + every fulfillment delivered.
     *
     * The fulfillment set is queried here rather than accepted as a parameter so both callers share one
     * definition and one query shape. The fulfillment domain is not ported yet, so the check is
     * table-guarded and fails closed (see the ticket doc, deviation 1).
     */
    public function mayComplete(Order $order): bool
    {
        if (! $this->isPaid($order)) {
            return false;
        }

        if (! Schema::hasTable('fulfillments')) {
            return false;
        }

        // Queried through the query builder, not the model: the fulfillment domain (legacy
        // App\Models\Fulfillment) is not ported yet, so there is no model class to reference. The table
        // guard above keeps this arm inert until that ticket lands, which is exactly the fail-closed
        // behaviour legacy had for an order with no fulfillments.
        $fulfillments = DB::table('fulfillments')->where('order_id', $order->getKey());

        if (! (clone $fulfillments)->exists()) {
            return false;
        }

        return ! (clone $fulfillments)->where('status', '!=', 'delivered')->exists();
    }
}
