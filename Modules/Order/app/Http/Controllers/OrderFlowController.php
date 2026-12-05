<?php

namespace Modules\Order\Http\Controllers;

use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Modules\Order\Http\Requests\OrderFlowUpsertRequest;
use Modules\Order\Http\Resources\FlowInputResource;
use Modules\Order\Http\Resources\OrderFlowResource;
use Modules\Order\Models\OrderFlow;
use Modules\Order\Models\OrderFlowStatus;
use Modules\Order\Services\OrderFlowService;

// Parity port of legacy app/Http/Controllers/Api/Admin/OrderFlowController.php (all lines).
// Route-level permission middleware replaces the legacy constructor ->middleware() calls.
class OrderFlowController extends Controller
{
    use ApiResponse;

    public function __construct(
        private OrderFlowService $flows,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = OrderFlow::query()->with('statuses');

        if ($request->filled('shipping_type')) {
            $query->where('shipping_type', $request->get('shipping_type'));
        }

        if ($request->filled('is_active')) {
            $query->where('is_active', filter_var($request->get('is_active'), FILTER_VALIDATE_BOOLEAN));
        }

        if ($request->filled('search')) {
            $search = $this->escapeLike((string) $request->get('search'));
            $query->where(function ($q) use ($search) {
                $q->where('code', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%");
            });
        }

        $flows = $query->orderBy('id')->paginate($this->perPage($request));

        return $this->apiResponse(__('message.MESSAGE.FLOWS_RETRIEVED'), 200, true, [
            'data' => OrderFlowResource::collection($flows->items()),
            'meta' => [
                'current_page' => $flows->currentPage(),
                'per_page' => $flows->perPage(),
                'total' => $flows->total(),
            ],
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $flow = OrderFlow::query()->with(['statuses', 'inputs' => fn ($q) => $q->ordered()])->findOrFail($id);

        $payload = (new OrderFlowResource($flow))->toArray(request());
        $payload['inputs'] = FlowInputResource::collection($flow->inputs)->toArray(request());

        return $this->apiResponse(__('message.MESSAGE.FLOW_RETRIEVED'), 200, true, $payload);
    }

    public function store(OrderFlowUpsertRequest $request): JsonResponse
    {
        $data = $request->validated();

        if (! isset($data['code'], $data['name'], $data['shipping_type'], $data['status_ids'])) {
            return $this->apiResponse(__('message.ERROR.FLOW_FIELDS_REQUIRED'), 422, false);
        }

        try {
            $statuses = $this->flows->validateFlowStatuses($data['status_ids']);
        } catch (InvalidArgumentException $e) {
            return $this->apiResponse($e->getMessage(), 422, false);
        }

        try {
            $flow = DB::transaction(function () use ($data, $statuses) {
                $flow = OrderFlow::create([
                    'code' => $data['code'],
                    'name' => $data['name'],
                    'shipping_type' => $data['shipping_type'],
                    'is_default' => $data['is_default'] ?? false,
                    'is_active' => $data['is_active'] ?? true,
                ]);
                $this->syncStatuses($flow, $statuses);
                $this->enforceSingleDefault($flow);

                return $flow->fresh()->load('statuses');
            });
        } catch (InvalidArgumentException $e) {
            return $this->apiResponse($e->getMessage(), 422, false);
        }

        return $this->apiResponse(__('message.MESSAGE.FLOW_CREATED'), 201, true,
            (new OrderFlowResource($flow))->toArray(request()));
    }

    public function update(OrderFlowUpsertRequest $request, int $id): JsonResponse
    {
        $flow = OrderFlow::query()->findOrFail($id);
        $data = $request->validated();
        $statuses = null;

        if (isset($data['status_ids'])) {
            try {
                $statuses = $this->flows->validateFlowStatuses($data['status_ids']);
            } catch (InvalidArgumentException $e) {
                return $this->apiResponse($e->getMessage(), 422, false);
            }
        }

        // Multi-flow: shipping_type is a SHARED controlled category, not the
        // flow identity (identity is `code`). Changing it to another SUPPORTED
        // type is allowed: existing orders stay bound to their stored flow_id
        // and are never rewritten, so the change only affects future
        // selections. No explicit check here — validation owns the allow-list.

        // Flow deactivation guardrail: never allow deactivating the LAST
        // active flow for a shipping_type. Deactivation never rewrites
        // existing orders, so no in-flight check applies here.
        $deactivating = array_key_exists('is_active', $data) && ! $data['is_active'] && $flow->is_active;

        try {
            $flow = DB::transaction(function () use ($flow, $data, $statuses, $deactivating) {
                if ($deactivating) {
                    $otherActive = OrderFlow::query()
                        ->where('shipping_type', $flow->shipping_type)
                        ->where('id', '!=', $flow->id)
                        ->where('is_active', true)
                        ->lockForUpdate()
                        ->count();

                    if ($otherActive === 0) {
                        throw new InvalidArgumentException(__('checkout.flow_deactivate_last_active'));
                    }
                }

                $flow->update(array_intersect_key($data, array_flip(['code', 'name', 'shipping_type', 'is_default', 'is_active'])));
                if (isset($statuses)) {
                    $this->syncStatuses($flow, $statuses);
                }
                $this->enforceSingleDefault($flow);

                return $flow->fresh()->load('statuses');
            });
        } catch (InvalidArgumentException $e) {
            return $this->apiResponse($e->getMessage(), 422, false);
        }

        return $this->apiResponse(__('message.MESSAGE.FLOW_UPDATED'), 200, true,
            (new OrderFlowResource($flow))->toArray(request()));
    }

    /**
     * Array order IS the transition map: position N -> N+1.
     * Removing a status re-links its neighbours automatically.
     *
     * @throws InvalidArgumentException when in-flight orders sit at a
     *                                  removed, non-terminal status.
     */
    private function syncStatuses(OrderFlow $flow, iterable $statuses): void
    {
        $newIds = collect($statuses)->map(fn ($status) => (int) $status->id)->all();
        $currentIds = OrderFlowStatus::query()->where('flow_id', $flow->id)->pluck('status_id')
            ->map(fn ($id) => (int) $id)->all();
        $removed = array_diff($currentIds, $newIds);

        // The orders table arrives with the orders ticket; the Schema guard
        // keeps this in-flight check dormant until then.
        if (! empty($removed)
            && Schema::hasColumn('orders', 'current_status_id')
        ) {
            $inFlight = DB::table('orders')
                ->where('flow_id', $flow->id)
                ->whereIn('current_status_id', $removed)
                ->whereNotIn('status', OrderFlowService::TERMINAL_STATUSES)
                ->count();

            if ($inFlight > 0) {
                throw new InvalidArgumentException(
                    "Cannot remove statuses holding {$inFlight} in-flight order(s). Move them first."
                );
            }
        }

        OrderFlowStatus::query()->where('flow_id', $flow->id)->delete();

        $sort = 1;
        foreach ($statuses as $status) {
            OrderFlowStatus::create([
                'flow_id' => $flow->id,
                'status_id' => $status->id,
                'sort_order' => $sort++,
            ]);
        }
    }

    private function perPage(Request $request): int
    {
        return max(1, min(200, (int) $request->get('per_page', 50)));
    }

    private function escapeLike(string $value): string
    {
        return addcslashes($value, '%_\\');
    }

    /**
     * Exactly one active default per shipping_type. The most recently saved
     * default wins; the previous default is demoted (never deleted).
     * Type-only checkout resolves this default, so multi-flow types keep a
     * deterministic selection while explicit flow_code selection bypasses it.
     */
    private function enforceSingleDefault(OrderFlow $flow): void
    {
        if (! $flow->is_default || ! $flow->is_active) {
            return;
        }

        OrderFlow::query()
            ->where('shipping_type', $flow->shipping_type)
            ->where('id', '!=', $flow->id)
            ->where('is_default', true)
            ->update(['is_default' => false]);
    }
}
