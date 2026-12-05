<?php

declare(strict_types=1);

namespace Modules\Order\Http\Controllers;

use App\Enums\Permission;
use App\Support\LocalizedName;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Order\Http\Resources\OrderStatusOptionsResource;
use Modules\Order\Models\Order;
use Modules\Order\Models\OrderFlow;
use Modules\Order\Models\OrderStatus;
use Modules\Order\Services\OrderFlowService;

/**
 * Order-specific available status transitions.
 *
 * Parity port of legacy app/Http/Controllers/Api/General/OrderStatusOptionsController.php (all lines).
 *
 * Answers: "given THIS order and THIS actor, what can move where?" Definitions (the flow catalog) live
 * under the admin + public definition endpoints; THIS endpoint intersects them with flow validity, the
 * actor's granular target permissions and active flags.
 *
 * Read-only and advisory: the PATCH endpoints revalidate permission, transition and inputs server-side.
 */
class OrderStatusOptionsController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly OrderFlowService $flows,
    ) {}

    public function index(Request $request, int $id): JsonResponse
    {
        $order = Order::query()->find($id);

        if (! $order) {
            return $this->apiResponse(NOT_FOUND, 404, false);
        }

        $user = $request->user();

        if (! $this->canView($user, $order)) {
            return $this->apiResponse(NOT_AUTHORIZED, 403, false);
        }

        $flow = $order->flow_id
            ? OrderFlow::query()->with(['statuses', 'memberships', 'inputs'])->find($order->flow_id)
            : null;

        $catalog = $this->catalogMap();
        $requiredByContext = $this->requiredInputsByContext($flow);

        $candidates = $this->candidates($order, $flow, $user, $catalog, $requiredByContext);

        $payload = OrderStatusOptionsResource::payload(
            currentCode: (string) $order->status,
            currentName: $this->currentStatusName($order, $flow, $catalog),
            flow: $flow ? ['code' => $flow->code, 'shipping_type' => $flow->shipping_type] : null,
            statuses: $candidates,
        );

        return $this->apiResponse(
            FETCH_DATA_SUCCESSFULLY,
            200,
            true,
            (new OrderStatusOptionsResource($payload))->toArray($request)
        );
    }

    private function canView(mixed $user, Order $order): bool
    {
        if ($user === null) {
            return false;
        }

        try {
            if (method_exists($user, 'hasAnyPermission')
                && $user->hasAnyPermission([Permission::VIEW_ORDERS, Permission::VIEW_ORDER])
            ) {
                return true;
            }
        } catch (\Throwable) {
        }

        return (int) $order->user_id === (int) $user->getKey();
    }

    /**
     * @param  array<string, OrderStatus>  $catalog
     * @param  array<string, array<int, string>>  $requiredByContext
     * @return array<int, array<string, mixed>>
     */
    private function candidates(Order $order, ?OrderFlow $flow, mixed $user, array $catalog, array $requiredByContext): array
    {
        $from = (string) $order->status;
        $rows = [];

        if ($flow) {
            $statuses = $flow->statuses;

            foreach ($flow->memberships->sortBy('sort_order') as $membership) {
                $status = $statuses->firstWhere('id', $membership->status_id);

                if ($status === null || $status->code === $from) {
                    continue;
                }

                $rows[$status->code] = [
                    'model' => $status,
                    'sort_order' => (int) $membership->sort_order,
                ];
            }

            foreach (['completed', 'cancelled', 'failed_delivery', 'returned', 'delivered'] as $exit) {
                if ($exit !== $from && ! isset($rows[$exit])) {
                    $rows[$exit] = ['model' => null, 'sort_order' => null];
                }
            }
        } else {
            foreach (OrderFlowService::flowlessAdvisoryTargets($from) as $code) {
                if ($code !== $from) {
                    $rows[$code] = ['model' => null, 'sort_order' => null];
                }
            }
        }

        $result = [];

        foreach ($rows as $code => $row) {
            $model = $row['model'];
            $catalogRow = $catalog[$code] ?? null;
            $isActive = $model ? (bool) $model->is_active : ($catalogRow ? (bool) $catalogRow->is_active : false);

            $transitionAllowed = false;
            $reason = null;

            if (! $isActive) {
                $reason = 'inactive_status';
            } else {
                $transitionAllowed = $flow
                    ? $this->flows->allowsFlowTransition($order, $from, $code)
                    : in_array($code, OrderFlowService::flowlessAdvisoryTargets($from), true);

                if (! $transitionAllowed) {
                    $reason = 'forbidden_transition';
                }
            }

            $permitted = $this->flows->userCanTransitionTo($user, $code);

            if ($transitionAllowed && ! $permitted) {
                $reason = 'missing_permission';
            }

            $requiresInputs = $requiredByContext['transition:'.$code] ?? [];

            $result[] = OrderStatusOptionsResource::candidate(
                code: $code,
                name: $model ?? $catalogRow ?? $code,
                sortOrder: $row['sort_order'],
                transitionAllowed: $transitionAllowed,
                permitted: $permitted,
                permission: OrderFlowService::targetStatusPermission($code),
                reason: $reason,
                requiresInputs: $requiresInputs,
            );
        }

        return $result;
    }

    /**
     * @param  array<string, OrderStatus>  $catalog
     * @return array{en: ?string, ar: ?string}
     */
    private function currentStatusName(Order $order, ?OrderFlow $flow, array $catalog): array
    {
        try {
            $current = $order->currentStatus;

            if ($current) {
                return LocalizedName::for($current, 'name');
            }
        } catch (\Throwable) {
        }

        if ($flow) {
            $match = $flow->statuses->firstWhere('code', (string) $order->status);

            if ($match) {
                return LocalizedName::for($match, 'name');
            }
        }

        $row = $catalog[(string) $order->status] ?? null;

        return $row
            ? LocalizedName::for($row, 'name')
            : ['en' => (string) $order->status, 'ar' => null];
    }

    /**
     * Full catalog keyed by code (single query).
     *
     * @return array<string, OrderStatus>
     */
    private function catalogMap(): array
    {
        try {
            return OrderStatus::query()->get()->keyBy('code')->all();
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Required input keys grouped by required_at, read from the eager-loaded relation.
     *
     * @return array<string, array<int, string>>
     */
    private function requiredInputsByContext(?OrderFlow $flow): array
    {
        $grouped = [];

        if (! $flow) {
            return $grouped;
        }

        foreach ($flow->inputs as $input) {
            if ($input->required && $input->is_active) {
                $grouped[$input->required_at][] = $input->key;
            }
        }

        return $grouped;
    }
}
