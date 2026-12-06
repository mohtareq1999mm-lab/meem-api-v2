<?php

declare(strict_types=1);

namespace Modules\Order\Services;

use App\Services\Logging\OrderTrackingLogger;
use App\Services\Metrics\OrderTrackingMetrics;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Order\Enums\LegacyOrderStatus;
use Modules\Order\Exceptions\FlowInputValidationException;
use Modules\Order\Models\Order;
use Modules\Order\Models\OrderFlow;
use Modules\Order\ValueObjects\TransitionActor;
use RuntimeException;
use Throwable;

/**
 * The single order-status writer (ADR 0004) — parity port of legacy
 * app/Services/Order/OrderTransitionService.php::execute() and its staff intents.
 *
 * Every intent funnels into execute(): one row lock, the flow gate (the flow is the SOLE lifecycle
 * authority), the flow-input gate, the F-1 payment-authority gate, the delivery-completion invariant, then
 * the order mirrors, the immutable history row and the lifecycle consequences.
 *
 * Domain side effects (invoice, coupon usage, promotion usage, inventory, fulfillment cascade, customer
 * metrics) and the lifecycle events live behind OrderTransitionConsequences: those domains are still
 * unported, so the default binding is a no-op and each domain ticket swaps its hook in without touching this
 * class. See the B8d2b2 ticket doc for the numbered deviations.
 */
class OrderTransitionService
{
    /**
     * @var array<string, array<int, string>>
     */
    private const ALLOWED_FULFILLMENT_TRANSITIONS = [
        Order::FULFILLMENT_STATUS_PENDING => [
            Order::FULFILLMENT_STATUS_PENDING,
            Order::FULFILLMENT_STATUS_PROCESSING,
            Order::FULFILLMENT_STATUS_CANCELLED,
        ],
        Order::FULFILLMENT_STATUS_PROCESSING => [
            Order::FULFILLMENT_STATUS_PROCESSING,
            Order::FULFILLMENT_STATUS_READY_FOR_PICKUP,
            Order::FULFILLMENT_STATUS_OUT_FOR_DELIVERY,
            Order::FULFILLMENT_STATUS_CANCELLED,
        ],
        Order::FULFILLMENT_STATUS_READY_FOR_PICKUP => [
            Order::FULFILLMENT_STATUS_READY_FOR_PICKUP,
            Order::FULFILLMENT_STATUS_DELIVERED,
            Order::FULFILLMENT_STATUS_CANCELLED,
        ],
        Order::FULFILLMENT_STATUS_OUT_FOR_DELIVERY => [
            Order::FULFILLMENT_STATUS_OUT_FOR_DELIVERY,
            Order::FULFILLMENT_STATUS_DELIVERED,
            Order::FULFILLMENT_STATUS_CANCELLED,
        ],
        Order::FULFILLMENT_STATUS_DELIVERED => [Order::FULFILLMENT_STATUS_DELIVERED],
        Order::FULFILLMENT_STATUS_CANCELLED => [Order::FULFILLMENT_STATUS_CANCELLED],
    ];

    public function __construct(
        private readonly OrderFlowService $flowService,
        private readonly DeliveryCompletionInvariant $deliveryCompletion,
        private readonly OrderTransitionConsequences $consequences,
    ) {}

    /**
     * Gateway-verified payment completed the order. The provider established payment authority and the
     * callback owns the PaymentSucceeded event.
     */
    public function completeFromGateway(Order $order, TransitionActor $actor): Order|false
    {
        return $this->execute(
            $order,
            Order::ORDER_STATUS_COMPLETED,
            emitPaymentSuccess: false,
            actor: $actor,
        );
    }

    /**
     * A zero-payable order completed without provider verification. There is no payment to assert, so the
     * F-1 gate exempts zero-total completions; the caller still passes the paying actor for the audit trail.
     */
    public function completeZeroValue(Order $order, TransitionActor $actor): Order|false
    {
        return $this->execute(
            $order,
            Order::ORDER_STATUS_COMPLETED,
            actor: $actor,
        );
    }

    /**
     * Staff confirmed a cash/COD payment. The actor must hold payments.mark_paid unless the order is already
     * paid or unpaid-zero.
     */
    public function completeManualPayment(Order $order, TransitionActor $actor, string $method, int $transactionId, ?string $reason = null): Order|false
    {
        return $this->execute(
            $order,
            Order::ORDER_STATUS_COMPLETED,
            actor: $actor,
            auditReason: $reason,
            auditContext: [
                'action' => 'manual_mark_paid',
                'payment_method' => $method,
                'transaction_id' => $transactionId,
            ],
        );
    }

    /**
     * The unpaid-order reaper expired a never-paid order. Promotion usage was never incremented, so it must
     * not be decremented; the pending payment marker becomes failed.
     */
    public function expireUnpaid(Order $order, TransitionActor $actor): Order|false
    {
        return $this->execute(
            $order,
            Order::ORDER_STATUS_CANCELLED,
            actor: $actor,
            auditReason: 'Order cancelled due to reservation expiry',
            auditContext: [
                'reservation_expires_at' => $order->reservation_expires_at?->toIso8601String(),
                'trigger' => 'orders:cancel-unpaid',
            ],
            skipPromotionDecrement: true,
            markPaymentFailed: true,
        );
    }

    /**
     * The guest used the single-use cancellation link. The OTP proof rides along in the audit trail.
     */
    public function cancelByGuest(Order $order, TransitionActor $actor, string $proof): Order|false
    {
        return $this->execute(
            $order,
            Order::ORDER_STATUS_CANCELLED,
            actor: $actor,
            auditReason: 'Guest single-use cancellation link',
            auditContext: [
                'trigger' => 'guest_cancellation_link',
                'possession_proof' => $proof,
            ],
            // ORD-1: never decrement promotion usage for an order whose usage was never incremented
            // (unpaid cancellation).
            skipPromotionDecrement: $order->payment_status !== Order::PAYMENT_STATUS_SUCCESS,
        );
    }

    /**
     * The customer cancelled an unpaid, still-cancellable order.
     */
    public function cancelByCustomer(Order $order, TransitionActor $actor): Order|false
    {
        return $this->execute($order, Order::ORDER_STATUS_CANCELLED, actor: $actor);
    }

    /**
     * Every fulfillment is delivered; the shipment path marks the order delivered. The delivery invariant is
     * enforced by execute().
     */
    public function markDelivered(Order $order, TransitionActor $actor): Order|false
    {
        return $this->execute($order, Order::ORDER_STATUS_DELIVERED, actor: $actor);
    }

    /**
     * Audited escape hatch: bypass the delivery invariant with the legacy update-order-status permission and
     * a reason.
     */
    public function forceDeliver(Order $order, TransitionActor $actor, string $reason): Order|false
    {
        return $this->execute(
            $order,
            Order::ORDER_STATUS_DELIVERED,
            actor: $actor,
            auditReason: $reason,
            forceDelivered: true,
        );
    }

    /**
     * Staff-directed cancellation (legacy cancelByStaff: the same executor with an audit reason). Used by the
     * during-fulfillment admin cancel adapter; the fulfillment cascade stays behind
     * OrderTransitionConsequences::fulfillmentsCancelled().
     */
    public function cancelByStaff(Order $order, TransitionActor $actor, string $reason): Order|false
    {
        return $this->execute($order, Order::ORDER_STATUS_CANCELLED, actor: $actor, auditReason: $reason);
    }

    /**
     * A checkout retry replaced a still-pending order with a fresh one.
     */
    public function cancelAsSuperseded(Order $order, TransitionActor $actor, string $reason): Order|false
    {
        return $this->execute(
            $order,
            Order::ORDER_STATUS_CANCELLED,
            actor: $actor,
            auditReason: $reason,
            auditContext: [
                'trigger' => 'checkout-retry-supersede',
                'superseded_order_id' => $order->id,
            ],
            skipPromotionDecrement: true,
        );
    }

    /**
     * Aggregate fulfillment progress legally advanced the order to a logistics milestone.
     */
    public function advanceFulfillment(Order $order, TransitionActor $actor, string $target, string $reason): Order|false
    {
        return $this->execute(
            $order,
            $target,
            actor: $actor,
            auditReason: 'Fulfillment progress: '.$reason,
            auditContext: [
                'trigger' => 'fulfillment-sync',
                'milestone' => $reason,
            ],
        );
    }

    /**
     * Staff-directed transition to an explicit target (single PATCH and batch update). Authorization is
     * asserted by the caller before this intent is reached.
     *
     * @param  array<string, mixed>  $flowValues
     */
    public function transitionTo(Order $order, TransitionActor $actor, string $status, array $flowValues = []): Order|false
    {
        return $this->execute($order, $status, actor: $actor, flowValues: $flowValues);
    }

    /**
     * Legacy public companion writer on the same row: counts the promotion once and stamps
     * `promotion_consumed`.
     *
     * The promotion domain lives behind the consequences seam (the real implementation lands in B8i4b2), so
     * the idempotency guard and the F-06 limiter warning live there.
     */
    public function finalizePromotionUsageAfterPayment(Order $order): void
    {
        $this->consequences->promotionUsageFinalized($order);
    }

    /**
     * @param  array<string, mixed>  $auditContext
     * @param  array<string, mixed>  $flowValues
     *
     * @throws FlowInputValidationException
     */
    private function execute(
        Order $order,
        string $status,
        bool $emitPaymentSuccess = true,
        ?string $auditReason = null,
        ?array $auditContext = null,
        ?TransitionActor $actor = null,
        array $flowValues = [],
        bool $skipPromotionDecrement = false,
        bool $markPaymentFailed = false,
        bool $forceDelivered = false,
    ): Order|false {
        $actor ??= TransitionActor::system();

        return DB::transaction(function () use ($order, $status, $emitPaymentSuccess, $auditReason, $auditContext, $actor, $flowValues, $skipPromotionDecrement, $markPaymentFailed, $forceDelivered): Order|false {
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->first();

            if (! $locked) {
                return false;
            }

            $order = $locked;
            $transaction = $order->transactions()->latest()->first();
            $previousStatus = $order->status;

            // The assigned flow decides every transition: linear successor plus supervised exits. The flow
            // gate fails closed when the order has no flow or the flow tables are absent.
            if (! $this->flowService->allowsFlowTransition($order, $previousStatus, $status)) {
                throw new RuntimeException(
                    __('checkout.invalid_flow_transition', ['from' => $previousStatus, 'to' => $status])
                );
            }

            // Self-transitions are successful no-ops: no markers, no history, no invoice, no cascade,
            // no events — "already in the requested state; acknowledge success without changing anything."
            if ($previousStatus === $status) {
                return $order->fresh() ?? $order;
            }

            // Flow-input gate: an ADDITIONAL gate AFTER transition validation, BEFORE any mutation. Missing
            // or invalid inputs throw before the order status can change.
            $validatedTransitionValues = [];

            if (OrderFlowService::orderFlowColumnsAvailable() && $order->flow_id) {
                $transitionFlow = OrderFlow::query()->find($order->flow_id);

                if ($transitionFlow) {
                    $validatedTransitionValues = $this->flowService->validateFlowValues(
                        $transitionFlow,
                        $flowValues,
                        'transition:'.$status
                    );
                }
            }

            // F-1: completing an UNPAID order is a financial act. An authenticated payer needs
            // payments.mark_paid; gateway/system paths carry authority by construction. A zero-payable order
            // exempts the gate: there is nothing to collect.
            if ($status === Order::ORDER_STATUS_COMPLETED
                && ! $this->deliveryCompletion->isPaid($order)
                && (float) $order->total_price > 0
                && ! $actor->hasPaymentAuthority()
            ) {
                Log::warning('Order completion blocked: missing payments.mark_paid', [
                    'order_id' => $order->id,
                    'actor_id' => $actor->historyActorId(),
                    'actor_type' => $actor->historyActorType(),
                    'previous_status' => $previousStatus,
                ]);

                throw new RuntimeException(__('message.ERROR.PERMISSION_MISSING_PERMISSIONS'));
            }

            // The normal `delivered` transition requires the shipment completion invariant so it cannot
            // bypass the rule the shipment path enforces. The explicit force path is an audited escape hatch
            // needing its own intent flag, the update-order-status permission, a reason and an actor.
            if ($status === Order::ORDER_STATUS_DELIVERED && $previousStatus !== Order::ORDER_STATUS_DELIVERED) {
                if ($forceDelivered) {
                    if (! $actor->canForceDeliver()) {
                        throw new RuntimeException(__('message.ERROR.PERMISSION_MISSING_PERMISSIONS'));
                    }

                    if ($auditReason === null || trim($auditReason) === '') {
                        throw new RuntimeException(__('message.ERROR.FORCE_DELIVER_REASON_REQUIRED'));
                    }

                    $auditContext = array_merge($auditContext ?? [], [
                        'force_delivered' => true,
                        'force_delivered_by' => $actor->historyActorId(),
                    ]);

                    Log::warning('Order force-delivered (completion invariant bypassed)', [
                        'order_id' => $order->id,
                        'actor_id' => $actor->historyActorId(),
                        'previous_status' => $previousStatus,
                        'reason' => trim($auditReason),
                    ]);
                } elseif (! $this->deliveryCompletion->mayComplete($order)) {
                    throw new RuntimeException(__('message.ERROR.DELIVER_TRANSITION_BLOCKED'));
                }
            }

            $updateData = ['status' => $status];

            // Persist validated transition inputs (business copies + audit rows) BEFORE the status mutation,
            // same transaction.
            if (! empty($validatedTransitionValues)) {
                $this->flowService->persistValidatedValues($order, $validatedTransitionValues, 'transition:'.$status);
                $order->refresh();
            }

            // Canonical flow sync: current_status_id mirrors orders.status. Written ONLY here (and at
            // creation) so the two cannot drift.
            if (Schema::hasColumn('orders', 'current_status_id') && OrderFlowService::tablesAvailable()) {
                $flowStatusId = $this->flowService->statusIdForCode($status);

                if ($flowStatusId) {
                    $updateData['current_status_id'] = $flowStatusId;
                }
            }

            if ($status === Order::ORDER_STATUS_COMPLETED) {
                // Business contract: completed => payment succeeded.
                if (Schema::hasColumn('orders', 'payment_status')) {
                    $updateData['payment_status'] = Order::PAYMENT_STATUS_SUCCESS;
                }

                if (Schema::hasColumn('orders', 'paid_at')) {
                    $updateData['paid_at'] = $order->getRawOriginal('paid_at') ?? now();
                }

                if (Schema::hasColumn('orders', 'completed_at')) {
                    $updateData['completed_at'] = now();
                }
            }

            if ($status === Order::ORDER_STATUS_CANCELLED
                && $previousStatus !== Order::ORDER_STATUS_CANCELLED
                && Schema::hasColumn('orders', 'cancelled_at')
            ) {
                $updateData['cancelled_at'] = now();
            }

            // Reaper outcome parity: an explicit opt-in marks never-paid orders payment-failed. Ordinary
            // cancellations never touch the payment marker, and a paid marker is never clobbered.
            if ($status === Order::ORDER_STATUS_CANCELLED && $markPaymentFailed && Schema::hasColumn('orders', 'payment_status')) {
                $currentPayment = $order->getRawOriginal('payment_status');

                if ($currentPayment === null || $currentPayment === Order::PAYMENT_STATUS_PENDING) {
                    $updateData['payment_status'] = Order::PAYMENT_STATUS_FAILED;
                }
            }

            $fulfillmentStatusMap = [
                Order::ORDER_STATUS_PROCESSING => Order::FULFILLMENT_STATUS_PROCESSING,
                Order::ORDER_STATUS_COMPLETED => null,
                Order::ORDER_STATUS_CANCELLED => Order::FULFILLMENT_STATUS_CANCELLED,
                Order::ORDER_STATUS_DELIVERED => Order::FULFILLMENT_STATUS_DELIVERED,
            ];

            if (array_key_exists($status, $fulfillmentStatusMap) && Schema::hasColumn('orders', 'fulfillment_status')) {
                $newFulfillment = $fulfillmentStatusMap[$status];
                $currentFulfillment = $order->getRawOriginal('fulfillment_status') ?? Order::FULFILLMENT_STATUS_PENDING;

                if ($newFulfillment === null) {
                    if ($currentFulfillment === Order::FULFILLMENT_STATUS_PENDING) {
                        $updateData['fulfillment_status'] = Order::FULFILLMENT_STATUS_PROCESSING;
                    }
                } elseif ($this->canTransitionFulfillmentStatus($currentFulfillment, $newFulfillment)) {
                    $updateData['fulfillment_status'] = $newFulfillment;
                }
            }

            if (! $order->update($updateData)) {
                return false;
            }

            // D4: legacy Marvel readers (tracking timeline, admin views) consume the prefixed `order_status`
            // column — keep it synced on every canonical transition so the two can never drift. Modern-only
            // stages (packed/shipped/delivered/...) have no legacy counterpart and leave the column untouched.
            $legacyOrderStatus = self::mapToLegacyOrderStatus($status);

            if ($legacyOrderStatus !== null && Schema::hasColumn('orders', 'order_status')) {
                Order::query()->withoutGlobalScopes()->whereKey($order->getKey())->update(['order_status' => $legacyOrderStatus]);
                $order->setAttribute('order_status', $legacyOrderStatus);
            }

            $actorId = $actor->historyActorId();
            $actorType = $actor->historyActorType();

            $this->recordHistory($order, $previousStatus, $updateData, $auditReason, $auditContext, $actorId, $actorType);

            // Structured logging + metrics for observability. Logging must never break a status transition.
            $this->recordObservability($order, $previousStatus, $status, $actorId, $actorType);

            // An invoice is generated exactly once, when the order performs its first valid transition AWAY
            // from `pending`, regardless of the target status.
            if ($previousStatus === Order::ORDER_STATUS_PENDING && $status !== Order::ORDER_STATUS_PENDING) {
                $this->consequences->invoiceGenerated($order, $previousStatus);
            }

            if ($status === Order::ORDER_STATUS_COMPLETED) {
                // Fail-closed: a coupon failure must roll the completion back (legacy CouponConsumptionException
                // contract), so this hook may throw.
                $this->consequences->couponUsageCommitted($order);
                $this->consequences->promotionUsageFinalized($order);
                $this->consequences->inventoryCommitted($order);
                $this->consequences->metricsRebuilt($order);
            }

            if ($transaction) {
                if ($status === Order::ORDER_STATUS_COMPLETED) {
                    $transaction->update(['status' => 'paid', 'paid_at' => now()]);
                }

                if ($status === Order::ORDER_STATUS_CANCELLED) {
                    $transaction->update(['status' => 'failed']);
                }
            }

            if ($status === Order::ORDER_STATUS_CANCELLED && $previousStatus !== Order::ORDER_STATUS_CANCELLED) {
                // The restore-vs-release decision is keyed on INVENTORY STATE, not payment: a committed but
                // unpaid cancel must restore, or its stock leaks.
                $wasCommitted = $order->inventory_state === Order::INVENTORY_STATE_COMMITTED;
                $this->consequences->inventoryReleasedOrRestored($order, $wasCommitted);

                // Only unpaid cancellations return promotion usage (legacy Rule 17): a paid order's benefit
                // was already delivered and consumed. The reaper's never-paid expiry cancels opt out.
                if (! $skipPromotionDecrement && $order->payment_status !== Order::PAYMENT_STATUS_SUCCESS) {
                    $this->consequences->promotionUsageDecremented($order);
                }

                $this->consequences->couponReservationReleased($order);
                $this->consequences->fulfillmentsCancelled($order, $auditReason);
            }

            $this->consequences->statusChanged($order, $previousStatus, $status, $actorId, $actorType);

            if ($status === Order::ORDER_STATUS_CANCELLED && $previousStatus !== Order::ORDER_STATUS_CANCELLED) {
                $this->consequences->orderCancelled($order);
            }

            if ($status === Order::ORDER_STATUS_DELIVERED && $previousStatus !== Order::ORDER_STATUS_DELIVERED) {
                $this->consequences->orderDelivered($order);
            }

            // completed => payment succeeded: emit the payment-success lifecycle exactly once per completion.
            // Callers that already own the payment event (gateway callback) pass $emitPaymentSuccess = false.
            if ($status === Order::ORDER_STATUS_COMPLETED && $emitPaymentSuccess) {
                try {
                    $this->consequences->paymentSucceeded($order);
                } catch (Throwable $exception) {
                    report($exception);
                }
            }

            return $order;
        });
    }

    /**
     * Immutable history row. Failures never block a valid transition (legacy behaviour).
     *
     * @param  array<string, mixed>  $updateData
     * @param  array<string, mixed>|null  $auditContext
     */
    private function recordHistory(
        Order $order,
        string $previousStatus,
        array $updateData,
        ?string $auditReason,
        ?array $auditContext,
        ?int $actorId,
        string $actorType,
    ): void {
        try {
            if (! Schema::hasTable('order_status_history')) {
                return;
            }

            $oldPaymentStatus = $order->getOriginal('payment_status');
            $oldFulfillmentStatus = $order->getOriginal('fulfillment_status');

            $newPaymentStatus = $updateData['payment_status'] ?? $order->payment_status;
            $newFulfillmentStatus = $updateData['fulfillment_status'] ?? $order->fulfillment_status;

            $shouldRecord = $previousStatus !== $order->status
                || $oldPaymentStatus !== $newPaymentStatus
                || isset($updateData['fulfillment_status']);

            if (! $shouldRecord) {
                return;
            }

            $historyMetadata = [
                'old_payment_status' => $oldPaymentStatus,
                'new_payment_status' => $newPaymentStatus,
                'old_fulfillment_status' => $oldFulfillmentStatus,
                'new_fulfillment_status' => $newFulfillmentStatus,
            ];

            // Flow provenance (no-op when the order has no flow).
            $historyMetadata = array_merge(
                $historyMetadata,
                $this->flowService->flowMetadata($order, $previousStatus, $order->status)
            );

            $historyNotes = "Status changed from {$previousStatus} to {$order->status}";

            $sanitizedReason = $auditReason !== null && trim($auditReason) !== ''
                ? Str::limit(strip_tags($auditReason), 500, '')
                : null;

            if ($sanitizedReason !== null) {
                $historyNotes .= " — Reason: {$sanitizedReason}";
                $historyMetadata['reason'] = $sanitizedReason;
            }

            if (is_array($auditContext)) {
                foreach ($auditContext as $contextKey => $contextValue) {
                    if (! array_key_exists($contextKey, $historyMetadata)) {
                        $historyMetadata[$contextKey] = $contextValue;
                    }
                }
            }

            $order->recordStatusChange(
                oldStatus: $previousStatus,
                newStatus: $order->status,
                changedBy: $actorId,
                changedByType: $actorType,
                notes: $historyNotes,
                metadata: $historyMetadata,
                oldPaymentStatus: $oldPaymentStatus,
                newPaymentStatus: $newPaymentStatus,
                oldFulfillmentStatus: $oldFulfillmentStatus,
                newFulfillmentStatus: $newFulfillmentStatus,
            );
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * Structured status-change log + counter (legacy OrderTrackingLogger/OrderTrackingMetrics). Failures are
     * swallowed: observability never breaks a valid transition.
     */
    private function recordObservability(Order $order, string $previousStatus, string $status, ?int $actorId, string $actorType): void
    {
        try {
            OrderTrackingLogger::logStatusChange($order, $previousStatus, $status, $actorId, $actorType);
            OrderTrackingMetrics::incrementStatusChange($previousStatus, $status);
        } catch (Throwable) {
            // logging must never break status transition
        }
    }

    /**
     * D4: modern catalog code -> legacy prefixed `order_status` counterpart. Only codes the legacy Marvel
     * vocabulary understands are mirrored; modern-only stages return null and leave the column untouched.
     */
    private static function mapToLegacyOrderStatus(string $code): ?string
    {
        return [
            'pending' => LegacyOrderStatus::PENDING,
            'processing' => LegacyOrderStatus::PROCESSING,
            'completed' => LegacyOrderStatus::COMPLETED,
            'cancelled' => LegacyOrderStatus::CANCELLED,
            'out_for_delivery' => LegacyOrderStatus::OUT_FOR_DELIVERY,
            'ready_for_pickup' => LegacyOrderStatus::READY_FOR_PICKUP,
        ][$code] ?? null;
    }

    private function canTransitionFulfillmentStatus(string $from, string $to): bool
    {
        return in_array($to, self::ALLOWED_FULFILLMENT_TRANSITIONS[$from] ?? [], true);
    }
}
