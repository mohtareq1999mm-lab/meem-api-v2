<?php

declare(strict_types=1);

namespace Modules\Order\Services;

use App\Services\Customer\CustomerMetricsService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\Invoice\Services\InvoiceService;
use Modules\Marketing\Events\Coupons\CustomerMetricsUpdated;
use Modules\Marketing\Models\Promotion;
use Modules\Marketing\Services\Coupon\CouponConsumptionService;
use Modules\Marketing\Services\Coupon\CouponReservationService;
use Modules\Marketing\Services\PromotionService;
use Modules\Order\Events\OrderCancelled;
use Modules\Order\Events\OrderDelivered;
use Modules\Order\Events\OrderStatusChanged;
use Modules\Order\Events\PaymentSucceeded;
use Modules\Order\Models\Order;
use Throwable;

/**
 * The production wiring for OrderTransitionConsequences: the domain side effects and lifecycle events the
 * legacy executor (app/Services/Order/OrderTransitionService.php) ran inline, each hook ported verbatim from
 * that file (see the B8i4b2 ticket doc for the line ranges and the numbered deviations).
 *
 * Bound in OrderServiceProvider in place of NullOrderTransitionConsequences. Every hook runs inside the
 * caller's order transaction unless it says otherwise; coupon consumption may throw to roll the completion
 * back (legacy fail-closed contract).
 */
class OrderDomainConsequences implements OrderTransitionConsequences
{
    public function __construct(
        private readonly InvoiceService $invoiceService,
        private readonly PromotionService $promotionService,
        private readonly OrderReservationService $orderReservationService,
        private readonly InventoryRestoreService $inventoryRestoreService,
        private readonly CouponReservationService $couponReservationService,
        private readonly CouponConsumptionService $couponConsumptionService,
        private readonly ?CustomerMetricsService $customerMetricsService = null,
    ) {}

    /**
     * Legacy lines 552-567: an Invoice is generated exactly once, when the Order performs its FIRST VALID
     * transition AWAY from `pending` — regardless of the target status. Reuses the idempotent InvoiceService
     * (existing-invoice lock), so completion paths that also fire PaymentSucceeded still end with ONE invoice.
     * Failures never block the operational status.
     */
    public function invoiceGenerated(Order $order, string $previousStatus): void
    {
        if (! Schema::hasTable('invoices')) {
            return;
        }

        try {
            $this->invoiceService->generateFromOrder($order);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * Legacy recordCouponUsage() (lines 787-955): fail-closed coupon consumption.
     */
    public function couponUsageCommitted(Order $order): void
    {
        $this->couponConsumptionService->consumeForOrder($order);
    }

    /**
     * Legacy finalizePromotionUsageAfterPayment() (lines 236-265): count the promotion once and stamp
     * `promotion_consumed`.
     */
    public function promotionUsageFinalized(Order $order): void
    {
        if ($order->promotion_consumed) {
            return;
        }

        $promotionId = $order->promotion_id ? (int) $order->promotion_id : null;

        if ($promotionId) {
            $counted = $this->promotionService->incrementUsage($promotionId);

            if (! $counted) {
                // F-06: the limiter filled between apply and completion, so the guarded increment matched no
                // row. The approved customer-favoring contract holds — the order keeps its discount,
                // promotion_consumed still sets below — but the uncounted grant must be observable.
                $snapshot = Promotion::query()->whereKey($promotionId)->first(['id', 'usage', 'limiter']);

                Log::warning('promotion.usage.limiter_blocked', [
                    'promotion_id' => $promotionId,
                    'order_id' => $order->getKey(),
                    'usage' => $snapshot?->usage,
                    'limiter' => $snapshot?->limiter,
                ]);
            }
        }

        if (Schema::hasColumn('orders', 'promotion_consumed')) {
            $order->update(['promotion_consumed' => true]);
        }
    }

    /**
     * Legacy lines 569-577: committing inventory is an idempotent no-op when the payment callback already
     * did it.
     */
    public function inventoryCommitted(Order $order): void
    {
        $this->orderReservationService->commit($order);
    }

    /**
     * Legacy lines 619-642: the restore-vs-release decision is keyed on INVENTORY STATE, not payment.
     *
     * COD/cashier commit at creation while still unpaid — a committed-but-unpaid cancel must restore
     * (committed→restored claim) or its stock leaks: release() only claims active→released and would no-op.
     * The two claims are mutually exclusive by state, so exactly one fires and duplicate cancels converge.
     */
    public function inventoryReleasedOrRestored(Order $order, bool $wasCommitted): void
    {
        if ($wasCommitted) {
            // P7-2: the state claim inside restore() is the single exactly-once authority; the legacy column
            // below is stamped as an observability marker only, never a guard.
            $restored = $this->inventoryRestoreService->restore($order);

            if ($restored) {
                Order::query()
                    ->whereKey($order->getKey())
                    ->whereNull('inventory_restored_at')
                    ->update(['inventory_restored_at' => now()]);
            }

            return;
        }

        // Uncommitted cancellation: release the active reservation (no-op unless currently active — never
        // double-release).
        $this->orderReservationService->release($order);
    }

    /**
     * Legacy lines 650-652: only unpaid cancellations return promotion usage (Rule 17). Paid orders that are
     * cancelled must NOT decrement: the promotion benefit was already delivered and consumed.
     */
    public function promotionUsageDecremented(Order $order): void
    {
        $this->promotionService->decrementUsage($order->promotion_id ? (int) $order->promotion_id : null);
    }

    /**
     * Legacy CP-08 (INV-04): every pre-payment cancellation path releases the coupon reservation exactly
     * once. Delete-by-order is structurally idempotent (post-payment cancels find no row).
     */
    public function couponReservationReleased(Order $order): void
    {
        $this->couponReservationService->release($order);
    }

    /**
     * Legacy cancelOpenFulfillmentsForOrder() (lines 713-763) cascades the cancellation to every cancellable
     * fulfillment through FulfillmentService.
     *
     * The fulfillment domain (models, statuses, service) is not ported yet, so this hook is the documented
     * seam: table-guarded and inert until that ticket lands, exactly like
     * DeliveryCompletionInvariant::mayComplete(). Nothing is silently claimed — the order cancel still commits
     * and the warning makes an existing fulfillment row visible until the cascade is wired.
     */
    public function fulfillmentsCancelled(Order $order, ?string $reason): void
    {
        if (! Schema::hasTable('fulfillments')) {
            return;
        }

        Log::warning('Order cancelled with the fulfillment cascade not yet ported', [
            'order_id' => $order->getKey(),
            'reason' => $reason,
        ]);
    }

    /**
     * Legacy lines 578-601 (P1-3): refresh customer metrics on qualifying completion only (status=completed
     * AND payment_status=payment-success). Deferred to afterCommit so the metrics scan/upsert never extends
     * the Order FOR UPDATE lock hold. Idempotent; never blocks completion on failure.
     */
    public function metricsRebuilt(Order $order): void
    {
        $orderId = $order->getKey();

        DB::afterCommit(function () use ($orderId): void {
            try {
                $fresh = Order::query()->find($orderId);

                if ($fresh && $fresh->status === Order::ORDER_STATUS_COMPLETED
                    && $fresh->payment_status === Order::PAYMENT_STATUS_SUCCESS
                    && $fresh->user) {
                    $metricsService = $this->customerMetricsService ?? app(CustomerMetricsService::class);
                    $metricsService->rebuildForUser($fresh->user);

                    // Coupon distribution: metrics-family trees may now evaluate differently for this user.
                    event(new CustomerMetricsUpdated($fresh->user, $fresh->getKey()));
                }
            } catch (Throwable $exception) {
                report($exception);
            }
        });
    }

    /**
     * Legacy line 665: every transition emits OrderStatusChanged (transactional + broadcast).
     */
    public function statusChanged(Order $order, string $previousStatus, string $status, ?int $actorId, string $actorType): void
    {
        event(new OrderStatusChanged($order, $previousStatus, $status, $actorId, $actorType));
    }

    public function orderCancelled(Order $order): void
    {
        event(new OrderCancelled($order));
    }

    public function orderDelivered(Order $order): void
    {
        event(new OrderDelivered($order));
    }

    public function paymentSucceeded(Order $order): void
    {
        event(new PaymentSucceeded($order));
    }
}
