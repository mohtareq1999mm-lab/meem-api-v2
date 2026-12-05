<?php

namespace Modules\Order\Http\Controllers;

use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use InvalidArgumentException;
use Modules\Order\Http\Resources\AvailableOrderFlowResource;
use Modules\Order\Models\OrderFlow;
use Modules\Order\Services\OrderFlowService;

/**
 * Flow Definition endpoints (definitions only, NEVER order values).
 * Parity port of legacy app/Http/Controllers/Api/General/FlowDefinitionController.php (all lines).
 *
 * - GET order-flows/available: canonical guest-safe discovery, every ACTIVE flow.
 * - GET order-flows/by-shipping-type/{type}: the type's DEFAULT flow (D8b).
 */
class FlowDefinitionController extends Controller
{
    use ApiResponse;

    public function __construct(
        private OrderFlowService $flows,
    ) {
        // Both discovery endpoints are guest-safe by design (D8b).
    }

    public function available(): JsonResponse
    {
        $flows = OrderFlow::query()
            ->active()
            ->with(['statuses', 'inputs' => fn ($q) => $q->active()->ordered()])
            ->orderBy('id')
            ->get();

        return $this->apiResponse(__('message.MESSAGE.FLOW_DEFINITIONS_RETRIEVED'), 200, true, [
            'flows' => AvailableOrderFlowResource::collection($flows)->toArray(request()),
        ]);
    }

    public function byShippingType(string $shippingType): JsonResponse
    {
        try {
            $flow = $this->flows->resolveFlowForShippingType($shippingType);
        } catch (InvalidArgumentException $e) {
            return $this->apiResponse($e->getMessage(), 422, false);
        }

        $flow->load(['statuses', 'inputs' => fn ($q) => $q->active()->ordered()]);

        return $this->apiResponse(__('message.MESSAGE.FLOW_DEFINITION_RETRIEVED'), 200, true,
            (new AvailableOrderFlowResource($flow))->toArray(request()));
    }
}
