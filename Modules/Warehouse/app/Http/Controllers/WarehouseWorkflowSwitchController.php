<?php

namespace Modules\Warehouse\Http\Controllers;

use App\Audit\ActivityAuditService;
use App\Models\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Warehouse\Services\WarehouseWorkflowSwitchService;

/**
 * WAREHOUSE-WORKFLOW-SWITCH: HTTP adapter for the runtime ON/OFF switch. Request validation and audit trail only.
 * Route gates reuse the settings permissions (view-settings / update-settings): the switch is store-wide.
 */
// Parity port of the legacy WarehouseWorkflowSwitchController (all lines).
class WarehouseWorkflowSwitchController extends WmsAdminController
{
    public function __construct(private WarehouseWorkflowSwitchService $switches) {}

    /**
     * GET /api/v1/admin/warehouse-workflow/status
     */
    public function status(): JsonResponse
    {
        return $this->apiResponse(
            __('wms.workflow.switch_fetched'),
            200,
            true,
            $this->switches->describe()
        );
    }

    /**
     * PUT /api/v1/admin/warehouse-workflow/status
     */
    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'workflow_enabled' => ['required', 'boolean'],
        ]);

        $change = $this->switches->update($validated);
        $state = $this->switches->describe();

        ActivityAuditService::recordModel(
            Settings::query()->firstOrFail(),
            'warehouse_workflow_switch_updated',
            'settings',
            __('activity.warehouse_workflow_switch_updated'),
            old: ['workflow_enabled' => $change['old_workflow_enabled']],
            new: ['workflow_enabled' => $change['workflow_enabled']],
            context: ['effective_enabled' => $state['effective_enabled']],
        );

        return $this->apiResponse(
            __('wms.workflow.switch_updated'),
            200,
            true,
            $state
        );
    }
}
