<?php

declare(strict_types=1);

namespace Modules\Order\Http\Controllers\Admin;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Order\Http\Requests\Admin\BatchCommandRequest;
use Modules\Order\Models\Order;
use Modules\Order\Services\OrderTransitionService;
use Modules\Order\ValueObjects\TransitionActor;
use Modules\Warehouse\Http\Controllers\WmsAdminController;
use Modules\Warehouse\Services\WarehouseAccess;
use RuntimeException;

/**
 * P9-7: order-cancellation HTTP adapter for the during-fulfillment case — parity port of legacy
 * app/Http/Controllers/Api/Admin/Wms/OrderCancellationController.php (all lines).
 *
 * The ONLY order writer used here is the OrderTransitionService cancel intent — Order Flow stays the sole
 * lifecycle authority. Cancellation cascades to open fulfillments inside that service (same transaction);
 * shipped / terminal fulfillments are never force-cancelled.
 *
 * Warehouse scope is fail-closed: a non-global actor may cancel an order only when every non-cancelled
 * fulfillment of that order sits in the actor's home warehouse. Orders with no fulfillment context are
 * outside the WMS surface entirely (403 for non-global actors).
 *
 * B8g deviation 8: the fulfillment domain is not ported, so every order has no fulfillment rows; the
 * response's `fulfillments` array is always empty and the cascade stays behind
 * OrderTransitionConsequences::fulfillmentsCancelled().
 */
class OrderCancellationController extends WmsAdminController
{
    public function __construct(
        private readonly OrderTransitionService $orderTransitions,
        private readonly WarehouseAccess $access,
    ) {}

    /**
     * POST /api/v1/admin/orders/{orderId}/cancel
     */
    public function cancel(BatchCommandRequest $request, int $orderId): JsonResponse
    {
        $order = Order::query()->whereKey($orderId)->firstOrFail();

        $this->authorizeOrderScope($order);

        $result = false;

        try {
            $result = $this->orderTransitions->cancelByStaff(
                $order,
                TransitionActor::user($request->user()),
                (string) $request->validated('reason')
            );
        } catch (RuntimeException $e) {
            // Flow-gate refusals and guard refusals from the cascade → 422 with the order untouched by
            // partial state (atomic service transaction).
            $this->unprocessable($e->getMessage());
        }

        if ($result === false) {
            $this->unprocessable(__('wms.order.cancel_current_state'));
        }

        $order = $order->fresh();

        return $this->apiResponse(
            __('wms.order.cancelled'),
            200,
            true,
            [
                'order_id' => $order->getKey(),
                'status' => $order->status,
                'fulfillments' => $this->fulfillments($order),
            ]
        );
    }

    private function authorizeOrderScope(Order $order): void
    {
        if (auth()->user()->can('manage-warehouse')) {
            return;
        }

        $home = $this->access->warehouseIdFor(auth()->user());

        if ($home === null) {
            throw new AuthorizationException('Forbidden warehouse operation.');
        }

        $warehouses = Schema::hasTable('fulfillments')
            ? DB::table('fulfillments')
                ->where('order_id', $order->getKey())
                ->where('status', '!=', 'cancelled')
                ->distinct()
                ->pluck('warehouse_id')
                ->map(fn ($id) => (int) $id)
                ->all()
            : [];

        if ($warehouses === [] || $warehouses !== [$home]) {
            throw new AuthorizationException('Forbidden warehouse operation.');
        }
    }

    /**
     * Legacy reads the order's fulfillment rows for the response. The fulfillment domain is not ported
     * (B8g deviation 8), so the table guard keeps the read inert and the list empty.
     *
     * @return array<int, array{id: int, status: string}>
     */
    private function fulfillments(Order $order): array
    {
        if (! Schema::hasTable('fulfillments')) {
            return [];
        }

        return DB::table('fulfillments')
            ->where('order_id', $order->getKey())
            ->orderBy('id')
            ->get()
            ->map(fn ($fulfillment) => ['id' => (int) $fulfillment->id, 'status' => (string) $fulfillment->status])
            ->all();
    }
}
