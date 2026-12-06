<?php

declare(strict_types=1);

namespace Modules\Marketing\Services\Coupon;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Marketing\Events\AssignedCouponConsumed;
use Modules\Marketing\Exceptions\CouponConsumptionException;
use Modules\Marketing\Models\Coupon;
use Modules\Marketing\Models\CouponAssignment;
use Modules\Marketing\Models\CouponAssignmentUsage;
use Modules\Marketing\Models\CouponReservation;
use Modules\Marketing\Models\CouponUsage;
use Modules\Marketing\Services\Coupon\Discovery\CouponDiscoveryCache;
use Modules\Order\Models\Order;
use RuntimeException;

/**
 * Coupon usage committed at order completion — parity port of the two legacy private helpers
 * OrderTransitionService::recordCouponUsage() and ::revalidateAndReacquireReservation()
 * (legacy app/Services/Order/OrderTransitionService.php lines 787-1027).
 *
 * They live here, not on the executor, because the v2 executor keeps every domain side effect behind the
 * OrderTransitionConsequences seam (see the B8i4b2 ticket doc, deviation 1). The contracts are unchanged:
 *
 * Fail-closed (INV-03, CP-04): an order carrying a coupon discount MUST NOT complete unless usage is
 * committed here. Any policy failure throws CouponConsumptionException so the surrounding transaction rolls
 * back and the order stays non-completed.
 *
 * Idempotency (INV-02): same-order repeats are no-ops via the `coupon_consumed` flag + unique-keyed usage
 * rows. Policy: quota is consumed at payment success and NEVER automatically returned on
 * cancellation/refund (POLICY 5, anti-abuse).
 *
 * Assigned coupons record coupon_assignment_usages + assignments.used + coupons.used. Public coupons record
 * coupon_usages (firstOrCreate) + coupons.used. Coupon / assignment rows are locked before incrementing, so
 * concurrent completions cannot over-consume.
 */
class CouponConsumptionService
{
    public function __construct(
        private readonly CouponReservationService $couponReservationService,
    ) {}

    /**
     * @throws CouponConsumptionException
     */
    public function consumeForOrder(Order $order): void
    {
        if (! $order->coupon || $order->coupon_consumed) {
            return;
        }

        // CP-09: canonical lookup (case-insensitive, trimmed).
        $coupon = Coupon::query()->byCode($order->coupon)->lockForUpdate()->first();

        if (! $coupon) {
            throw new CouponConsumptionException(
                CouponConsumptionException::REASON_COUPON_MISSING,
                __('coupon.not_found'),
                ['order_id' => $order->getKey(), 'code' => $order->coupon],
            );
        }

        // POLICY 4: a missing or expired reservation is revalidated and reacquired before consumption.
        $this->revalidateAndReacquireReservation($order, $coupon);

        // Consumption path follows the ORDER's user grant, not the coupon's global assignment population:
        // assignment-family modes gate unassigned users earlier (NOT_ASSIGNED preserved below), while
        // dynamic / assignment_or_dynamic coupons complete unassigned users via the public single-use path.
        $targetingMode = 'assignment';

        if (Schema::hasTable('coupon_targetings')) {
            // Read through the relation query: the targeting row is optional and the property is typed
            // non-nullable on the model, so `->value()` keeps the legacy "no row means assignment" default
            // without a null-safe chain static analysis rejects (deviation 4, ticket doc).
            $targetingMode = $coupon->targeting()->value('mode') ?? 'assignment';
        }

        $assignment = null;

        if (Schema::hasTable('coupon_assignments')) {
            $assignment = CouponAssignment::query()
                ->where('coupon_id', $coupon->getKey())
                ->where('user_id', $order->user_id)
                ->lockForUpdate()
                ->first();
        }

        if ($assignment) {
            if ($assignment->used >= $assignment->max_uses) {
                throw new CouponConsumptionException(
                    CouponConsumptionException::REASON_QUOTA_EXHAUSTED,
                    __('coupon.usage_quota_exceeded'),
                    ['order_id' => $order->getKey(), 'assignment_id' => $assignment->getKey()],
                );
            }

            // POLICY 1: prior public consumption blocks assigned-path reuse.
            $publiclyUsed = CouponUsage::query()
                ->where('coupon_id', $coupon->getKey())
                ->where('user_id', $order->user_id)
                ->whereNotNull('used_at')
                ->exists();

            if ($publiclyUsed) {
                throw new CouponConsumptionException(
                    CouponConsumptionException::REASON_ALREADY_USED,
                    __('coupon.already_used'),
                    ['order_id' => $order->getKey(), 'coupon_id' => $coupon->getKey()],
                );
            }

            if (CouponAssignmentUsage::query()
                ->where('coupon_assignment_id', $assignment->getKey())
                ->where('order_id', $order->getKey())
                ->lockForUpdate()
                ->exists()) {
                // S2: idempotent repeat — usage already committed, but make sure the flag reflects it for
                // future fast-path exits.
                if (Schema::hasColumn('orders', 'coupon_consumed') && ! $order->coupon_consumed) {
                    $order->update(['coupon_consumed' => true]);
                }

                return;
            }

            $coupon->increment('used');

            $assignment->increment('used');

            CouponAssignmentUsage::create([
                'coupon_assignment_id' => $assignment->getKey(),
                'order_id' => $order->getKey(),
                'used_at' => now(),
            ]);

            // Consume reservation AFTER successful redemption
            $this->couponReservationService->consume($order);

            DB::afterCommit(function () use ($coupon, $assignment, $order): void {
                $remainingUses = max(0, $assignment->max_uses - (int) $assignment->fresh()?->used);

                event(new AssignedCouponConsumed(
                    coupon: $coupon,
                    couponAssignment: $assignment,
                    user: $order->user,
                    order: $order,
                    remainingUses: $remainingUses,
                    consumedAt: now(),
                ));
            });
        } else {
            // Assignment-family modes fail closed here (defense in depth — apply/checkout already reject
            // unassigned users). Dynamic and assignment_or_dynamic fall through to the public single-use path.
            if ($targetingMode !== 'dynamic' && $targetingMode !== 'assignment_or_dynamic'
                && Schema::hasTable('coupon_assignments') && $coupon->assignments()->exists()) {
                throw new CouponConsumptionException(
                    CouponConsumptionException::REASON_NOT_ASSIGNED,
                    __('coupon.not_assigned'),
                    ['order_id' => $order->getKey(), 'coupon_id' => $coupon->getKey()],
                );
            }

            $couponUsage = CouponUsage::firstOrCreate(
                [
                    'coupon_id' => $coupon->getKey(),
                    'user_id' => $order->user_id,
                ],
                [
                    'order_id' => $order->getKey(),
                    'used_at' => now(),
                ]
            );

            if (! $couponUsage->wasRecentlyCreated) {
                // Single-use public coupon already consumed by another order: completing this order would
                // grant a free second discount.
                throw new CouponConsumptionException(
                    CouponConsumptionException::REASON_ALREADY_USED,
                    __('coupon.already_used'),
                    ['order_id' => $order->getKey(), 'coupon_id' => $coupon->getKey()],
                );
            }

            $coupon->increment('used');

            // Consume reservation AFTER successful redemption
            $this->couponReservationService->consume($order);
        }

        if (Schema::hasColumn('orders', 'coupon_consumed')) {
            $order->update(['coupon_consumed' => true]);
        }

        // Consumption moves quotas/validity: retire discovery caches so the catalog stops advertising
        // exhausted coupons.
        CouponDiscoveryCache::invalidate();
    }

    /**
     * POLICY 4: ensure a live reservation exists at completion.
     *
     * A stale (expired) or missing reservation is dropped, eligibility + capacity are revalidated, and a
     * fresh reservation is acquired. Any failure throws so completion cannot proceed fail-open.
     *
     * @throws CouponConsumptionException
     */
    private function revalidateAndReacquireReservation(Order $order, Coupon $coupon): void
    {
        $reservation = CouponReservation::query()->where('order_id', $order->getKey())->first();

        if ($reservation && $reservation->expires_at && $reservation->expires_at->isFuture()) {
            // Live reservation = commitment made at checkout with full validation (≤30min old). Completion
            // proceeds on that hold; only a stale/missing reservation triggers full revalidation below.
            return;
        }

        $user = $order->user;

        if (! $user) {
            // Fail closed: no identity means no eligibility (dynamic rules, assignment checks, and per-user
            // limits cannot be evaluated). Occurs when the account was deleted after checkout.
            throw new CouponConsumptionException(
                CouponConsumptionException::REASON_NOT_ELIGIBLE,
                __('coupon.not_eligible'),
                ['order_id' => $order->getKey(), 'coupon_id' => $coupon->getKey(), 'reason' => 'missing_user'],
            );
        }

        if ($reservation) {
            $reservation->delete();
        }

        // Revalidate against the ORDER's own items (M7: the product gate must hold at completion too —
        // pending-order reuse can edit items between checkout and payment). Orders without items skip the
        // gate exactly as the checkout-time validator does for empty item sets.
        $orderItems = $order->orderItems()->get()->map(
            fn ($item) => ['product_id' => $item->product_id]
        );

        // AREA_IN saved-address remediation: payment-time revalidation evaluates the order user's CURRENT
        // saved addresses (same rule as claim/apply/checkout). The ORDER's persisted delivery area snapshot
        // drives shipping only, never coupon eligibility.
        $validation = CouponOrchestrator::validate($coupon, $user, $orderItems);

        if (! $validation['valid']) {
            throw new CouponConsumptionException(
                CouponConsumptionException::REASON_NOT_ELIGIBLE,
                $validation['message'] ?? __('coupon.not_eligible'),
                ['order_id' => $order->getKey(), 'coupon_id' => $coupon->getKey(), 'reason' => $validation['reason']],
            );
        }

        try {
            $this->couponReservationService->reserve($order, $coupon);
        } catch (RuntimeException $exception) {
            throw new CouponConsumptionException(
                CouponConsumptionException::REASON_NO_CAPACITY,
                $exception->getMessage(),
                ['order_id' => $order->getKey(), 'coupon_id' => $coupon->getKey()],
                $exception,
            );
        }
    }
}
