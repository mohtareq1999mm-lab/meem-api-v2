<?php

namespace Modules\Order\Http\Controllers\Guest;

use App\Http\Controllers\CoreController;
use App\Models\GuestIdentity;
use App\Services\Guest\GuestOrderTokenService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Order\Http\Resources\Order\OrderResource;
use Modules\Order\Models\Order;

/**
 * Guest order confirmation / payment initiation / credential re-issue.
 * Every lookup is scoped to the verified guest identity (no order IDOR).
 */
class GuestOrderController extends CoreController
{
    use ApiResponse;

    public function __construct(private GuestOrderTokenService $tokens) {}

    public function show(Request $request, GuestIdentity $identity, int $orderId): JsonResponse
    {
        $order = $this->ownedOrder($identity->id, $orderId);

        if (! $order) {
            return $this->apiResponse(__('guest_checkout.order_not_found'), 404, false);
        }

        $order->load(['orderItems.product', 'orderItems.productVariant']);

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, [
            'order' => OrderResource::make($order),
            'can_cancel' => $this->tokens->isOrderCancellable($order),
        ]);
    }

    /**
     * Re-issue public credentials to the OWNING browser only (confirmation
     * page refresh). Admin-revoked tracking is never resurrected.
     */
    public function accessTokens(Request $request, GuestIdentity $identity, int $orderId): JsonResponse
    {
        $order = $this->ownedOrder($identity->id, $orderId);

        if (! $order) {
            return $this->apiResponse(__('guest_checkout.order_not_found'), 404, false);
        }

        $trackingToken = $this->tokens->issueTrackingToken($order);
        $cancellationToken = $this->tokens->issueCancellationToken($order->refresh());

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, [
            'order_id' => $order->id,
            'tracking_token' => $trackingToken,
            'tracking_revoked' => $order->guest_tracking_revoked_at !== null,
            'cancellation_token' => $cancellationToken,
            'tracking_expires_at' => $this->tokens->trackingExpiresAt($order)?->toIso8601String(),
        ]);
    }

    private function ownedOrder(int $guestId, int $orderId): ?Order
    {
        return Order::query()
            ->whereKey($orderId)
            ->where('guest_id', $guestId)
            // A claimed order belongs to the registered account now; the
            // former guest cookie must no longer reach it.
            ->whereNull('user_id')
            ->first();
    }
}
