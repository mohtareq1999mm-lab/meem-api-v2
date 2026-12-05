<?php

namespace Modules\Order\Http\Controllers;

use App\Enums\Permission;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Order\Http\Requests\OrderStatusCatalogUpdateRequest;
use Modules\Order\Http\Resources\OrderStatusResource;
use Modules\Order\Models\OrderStatus;
use Modules\Order\Services\OrderFlowService;

// Parity port of legacy app/Http/Controllers/Api/Admin/OrderStatusCatalogController.php (all lines).
// Route-level permission middleware replaces the legacy constructor ->middleware() calls.
class OrderStatusCatalogController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        $query = OrderStatus::query();

        if ($request->filled('search')) {
            $search = addcslashes((string) $request->get('search'), '%_\\');
            $query->where(function ($q) use ($search) {
                $q->where('code', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%");
            });
        }

        if ($request->filled('is_active')) {
            $query->where('is_active', filter_var($request->get('is_active'), FILTER_VALIDATE_BOOLEAN));
        }

        $statuses = $query->orderBy('id')->paginate(max(1, min(200, (int) $request->get('per_page', 50))));

        return $this->apiResponse(__('message.MESSAGE.STATUSES_RETRIEVED'), 200, true, [
            'data' => OrderStatusResource::collection($statuses->items()),
            'meta' => [
                'current_page' => $statuses->currentPage(),
                'per_page' => $statuses->perPage(),
                'total' => $statuses->total(),
            ],
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $status = OrderStatus::query()->findOrFail($id);

        return $this->apiResponse(__('message.MESSAGE.STATUS_RETRIEVED'), 200, true,
            (new OrderStatusResource($status))->toArray(request()));
    }

    /**
     * Display name / description / activation only. The stable code is
     * immutable once the status is referenced by a flow or an order.
     */
    public function update(OrderStatusCatalogUpdateRequest $request, int $id): JsonResponse
    {
        $status = OrderStatus::query()->findOrFail($id);
        $data = $request->validated();

        // Status deactivation guardrail: a status currently held by
        // in-flight (non-terminal) orders cannot be deactivated. Supervised
        // exits (completed/cancelled) stay available. Covers legacy rows
        // whose mirror was never backfilled (current_status_id NULL +
        // legacy status string). The orders table arrives with the orders
        // ticket; until then the Schema guard keeps this dormant.
        if (array_key_exists('is_active', $data) && ! $data['is_active'] && $status->is_active
            && Schema::hasColumn('orders', 'current_status_id')
        ) {
            $holders = DB::table('orders')
                ->whereNotIn('status', OrderFlowService::TERMINAL_STATUSES)
                ->where(function ($q) use ($status) {
                    $q->where('current_status_id', $status->id)
                        ->orWhere(function ($q) use ($status) {
                            $q->whereNull('current_status_id')->where('status', $status->code);
                        });
                })
                ->count();

            if ($holders > 0) {
                return $this->apiResponse(
                    __('checkout.flow_status_inflight_block', ['code' => $status->code]),
                    422,
                    false
                );
            }
        }

        $status->update($data);

        return $this->apiResponse(__('message.MESSAGE.STATUS_UPDATED'), 200, true,
            (new OrderStatusResource($status->fresh()))->toArray(request()));
    }
}
