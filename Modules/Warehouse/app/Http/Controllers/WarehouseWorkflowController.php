<?php

namespace Modules\Warehouse\Http\Controllers;

use App\Enums\Permission;
use App\Http\Controllers\CoreController;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Warehouse\Http\Resources\WarehouseWorkflowVersionResource;
use Modules\Warehouse\Services\WarehouseWorkflowService;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Warehouse Workflow admin surface (Q-08 manage-warehouse-workflow). Global config, no warehouse scoping.
 */
// Parity port of the legacy WarehouseWorkflowController (all lines).
class WarehouseWorkflowController extends CoreController
{
    use ApiResponse;

    public function __construct(private WarehouseWorkflowService $workflows)
    {
        $this->middleware('permission:'.Permission::WAREHOUSE_WORKFLOW_SHOW, ['only' => ['show']]);
        $this->middleware('permission:'.Permission::WAREHOUSE_WORKFLOW_HISTORY, ['only' => ['history']]);
        $this->middleware('permission:'.Permission::WAREHOUSE_WORKFLOW_PUBLISH, ['only' => ['publish']]);
    }

    public function show(): JsonResponse
    {
        $current = $this->workflows->current();

        if ($current === null) {
            return $this->apiResponse(__('wms.workflow.no_published_version'), 200, true, [
                'current' => null,
                'defaults' => $this->workflows->defaults(),
                'legacy' => true,
            ]);
        }

        return $this->apiResponse(__('wms.workflow.fetched'), 200, true, new WarehouseWorkflowVersionResource($current));
    }

    public function history(Request $request): JsonResponse
    {
        $validated = $request->validate(['per_page' => ['sometimes', 'integer', 'min:1', 'max:100']]);
        $versions = $this->workflows->history((int) ($validated['per_page'] ?? 15));

        return $this->apiResponse(__('wms.workflow.history_fetched'), 200, true, WarehouseWorkflowVersionResource::collection($versions));
    }

    public function publish(Request $request): JsonResponse
    {
        $validated = $request->validate(
            [
                'picking_enabled' => ['sometimes', 'boolean'],
                'packing_enabled' => ['sometimes', 'boolean'],
                'shipping_enabled' => ['sometimes', 'boolean'],
                'order_received_enabled' => ['sometimes', 'boolean'],
                'notes' => ['nullable', 'string', 'max:1000'],
            ],
            [
                'picking_enabled.boolean' => __('wms.workflow.invalid_flag', ['field' => 'picking_enabled']),
                'packing_enabled.boolean' => __('wms.workflow.invalid_flag', ['field' => 'packing_enabled']),
                'shipping_enabled.boolean' => __('wms.workflow.invalid_flag', ['field' => 'shipping_enabled']),
                'order_received_enabled.boolean' => __('wms.workflow.invalid_flag', ['field' => 'order_received_enabled']),
            ]
        );

        // Q-01: QC must never be activatable, reject direct manipulation.
        if ($request->has('quality_check_enabled')) {
            throw new UnprocessableEntityHttpException(__('wms.workflow.quality_check_not_supported'));
        }

        try {
            $version = $this->workflows->publish($validated, auth()->id());
        } catch (RuntimeException $e) {
            throw new UnprocessableEntityHttpException($e->getMessage(), $e);
        }

        return $this->apiResponse(__('wms.workflow.published'), 201, true, new WarehouseWorkflowVersionResource($version));
    }
}
