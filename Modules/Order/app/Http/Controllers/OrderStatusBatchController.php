<?php

declare(strict_types=1);

namespace Modules\Order\Http\Controllers;

use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Modules\Order\Http\Requests\OrderStatusBatchRequest;
use Modules\Order\Services\OrderStatusBatchService;

/**
 * Unified order-status mutation: PATCH api/v1/admin/orders/status — parity port of legacy
 * app/Http/Controllers/Api/General/OrderStatusBatchController.php (all lines).
 *
 * ONE endpoint for ONE order ([id]) or MANY orders ([id, ...]) — the same orchestrator and the same business
 * pipeline either way. Each order is mutated independently (own transaction, own result); one failure never
 * rolls back the batch. Processed batches always return HTTP 200 with a summary plus per-order results; only
 * malformed requests are 422 and only unauthenticated/unauthorized callers are 401/403.
 */
class OrderStatusBatchController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly OrderStatusBatchService $batchService) {}

    public function update(OrderStatusBatchRequest $request): JsonResponse
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        $outcome = $this->batchService->updateStatuses(
            $request->user(),
            (array) $validated['order_ids'],
            (string) $validated['status'],
            (array) ($validated['flow_values'] ?? []),
            (array) ($validated['flow_values_by_order'] ?? [])
        );

        return $this->apiResponse(
            $outcome['summary']['failed'] === 0
                ? __('checkout.status_batch_updated')
                : __('checkout.status_batch_partial', [
                    'succeeded' => $outcome['summary']['succeeded'],
                    'total' => $outcome['summary']['total'],
                ]),
            200,
            $outcome['summary']['succeeded'] > 0,
            $outcome
        );
    }
}
