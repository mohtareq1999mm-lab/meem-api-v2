<?php

declare(strict_types=1);

namespace Modules\Order\Http\Controllers;

use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Modules\Order\Http\Requests\OrderStatusUpdateRequest;
use Modules\Order\Services\OrderStatusBatchService;

/**
 * Single-order status mutation: PATCH api/v1/admin/orders/{id}/status — parity port of the
 * `updateStatus` adapter in legacy packages/marvel/src/Http/Controllers/Order/OrderController.php.
 *
 * No independent mutation logic lives here: authorization, flow, inputs, payment guards, persistence and
 * consequences all run inside the shared orchestrator, and this adapter only translates the single result
 * back to the historical response contract (messages and HTTP codes unchanged).
 */
class AdminOrderStatusController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly OrderStatusBatchService $batchService) {}

    public function update(OrderStatusUpdateRequest $request, int $id): JsonResponse
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        $outcome = $this->batchService->updateStatuses(
            $request->user(),
            [$id],
            (string) $validated['status'],
            (array) ($validated['flow_values'] ?? [])
        );

        $result = $outcome['results'][0];

        if (! $result['success']) {
            /** @var array<string, mixed> $error */
            $error = $result['error'];

            return match ($error['code']) {
                'order_not_found' => $this->apiResponse(NOT_FOUND, 404, false),
                'missing_permission' => $this->apiResponse((string) $error['message'], 403, false),
                'missing_flow_input', 'unknown_flow_input', 'invalid_flow_input' => $this->apiResponse(
                    (string) $error['message'],
                    422,
                    false,
                    ['errors' => $error['details']['errors'] ?? []]
                ),
                // Transition and payment-authority failures keep the legacy 422 contract.
                default => $this->apiResponse((string) $error['message'], 422, false),
            };
        }

        return $this->apiResponse(
            ORDER_STATUS_UPDATED_SUCCESSFULLY,
            200,
            true,
            [
                'order_id' => $result['order_id'],
                'status' => $result['status'],
                'current_status' => $result['current_status'],
            ]
        );
    }
}
