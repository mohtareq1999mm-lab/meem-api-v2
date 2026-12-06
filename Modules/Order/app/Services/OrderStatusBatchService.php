<?php

declare(strict_types=1);

namespace Modules\Order\Services;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Modules\Order\Exceptions\FlowInputValidationException;
use Modules\Order\Models\Order;
use Modules\Order\ValueObjects\TransitionActor;
use RuntimeException;
use Throwable;

/**
 * Unified order-status orchestrator: ONE pipeline for ONE or MANY orders — parity port of legacy
 * app/Services/General/OrderStatusBatchService.php (all lines).
 *
 * This is NOT a second status engine. Every order flows through the same authority as the single-order
 * PATCH: the granular target permission (OrderFlowService::assertUserCanTransitionTo) and then
 * OrderTransitionService::transitionTo() (flow, inputs, payment guards, locking, mutation, mirror, history,
 * consequences). Each order runs in its OWN transaction, owned by the transition executor, so one failure
 * never rolls back the batch. Request-shape failures (422) still reject the whole call at the FormRequest.
 */
class OrderStatusBatchService
{
    /**
     * Synchronous-processing ceiling: each order holds a FOR UPDATE lock plus guarded consequences, so
     * batches stay bounded for API timeouts. Queued bulk is a separate decision, not this contract.
     */
    public const MAX_BATCH = 50;

    public function __construct(
        private readonly OrderTransitionService $orderTransitions,
        private readonly OrderFlowService $flowService,
    ) {}

    /**
     * @param  array<int, mixed>  $orderIds  One id or many — same pipeline either way.
     * @param  array<string, mixed>  $flowValues  Common transition inputs, applied per order.
     * @param  array<int|string, array<string, mixed>>  $flowValuesByOrder  Per-order transition inputs,
     *                                                                      merged OVER the common values.
     * @return array{summary: array{total: int, succeeded: int, failed: int}, results: array<int, array<string, mixed>>}
     */
    public function updateStatuses(
        mixed $actor,
        array $orderIds,
        string $status,
        array $flowValues = [],
        array $flowValuesByOrder = [],
    ): array {
        $results = [];
        $succeeded = 0;

        foreach (array_values($orderIds) as $orderId) {
            $id = (int) $orderId;
            $result = $this->updateSingle(
                $actor,
                $id,
                $status,
                $this->effectiveFlowValues($id, $flowValues, $flowValuesByOrder)
            );

            $results[] = $result;

            if ($result['success']) {
                $succeeded++;
            }
        }

        $total = count($results);

        return [
            'summary' => [
                'total' => $total,
                'succeeded' => $succeeded,
                'failed' => $total - $succeeded,
            ],
            'results' => $results,
        ];
    }

    /**
     * @param  array<string, mixed>  $flowValues
     * @param  array<int|string, array<string, mixed>>  $flowValuesByOrder
     * @return array<string, mixed>
     */
    private function effectiveFlowValues(int $orderId, array $flowValues, array $flowValuesByOrder): array
    {
        $perOrder = $flowValuesByOrder[$orderId] ?? $flowValuesByOrder[(string) $orderId] ?? [];

        return array_merge($flowValues, $perOrder);
    }

    /**
     * @param  array<string, mixed>  $flowValues
     * @return array{order_id: int, success: bool, status?: string, current_status?: array{code: string, sort_order: int|null}, error?: array<string, mixed>}
     */
    public function updateSingle(mixed $actor, int $orderId, string $status, array $flowValues = []): array
    {
        try {
            $order = Order::query()->find($orderId);

            if (! $order) {
                return $this->failure($orderId, 'order_not_found', __('message.ERROR.NOT_FOUND'));
            }

            // Same authorization as the single-order PATCH: the route middleware enforced the general
            // update-order-status gate; the granular target permission is enforced per order. There is
            // deliberately no ownership/view check: staff roles hold the general permission without view
            // permissions, so both endpoints must behave identically.
            $this->flowService->assertUserCanTransitionTo($actor, $status);

            $mutated = $this->orderTransitions->transitionTo(
                $order,
                TransitionActor::user($actor),
                $status,
                $flowValues
            );

            if (! $mutated) {
                return $this->failure($orderId, 'internal_error', __('message.ERROR.SOMETHING_WENT_WRONG'));
            }

            $mutated->refresh();

            return [
                'order_id' => $orderId,
                'success' => true,
                'status' => $mutated->status,
                'current_status' => [
                    'code' => data_get($mutated, 'currentStatus.code') ?? $mutated->status,
                    'sort_order' => $this->resolveSortOrder($mutated),
                ],
            ];
        } catch (AuthorizationException $exception) {
            return $this->failure($orderId, 'missing_permission', $exception->getMessage());
        } catch (FlowInputValidationException $exception) {
            return $this->failure(
                $orderId,
                $this->classifyFlowInputErrors($exception->errors()),
                $exception->getMessage(),
                ['errors' => $exception->errors()]
            );
        } catch (ModelNotFoundException) {
            // Before RuntimeException on purpose: ModelNotFoundException extends it, and legacy ordered this
            // arm after the runtime one (where it was already unreachable).
            return $this->failure($orderId, 'order_not_found', __('message.ERROR.NOT_FOUND'));
        } catch (RuntimeException $exception) {
            // F-1 keeps its exact rule: completing an unpaid order without payments.mark_paid is a distinct,
            // machine-readable case.
            if ($exception->getMessage() === __('message.ERROR.PERMISSION_MISSING_PERMISSIONS')) {
                return $this->failure($orderId, 'payment_permission_required', $exception->getMessage());
            }

            return $this->failure($orderId, 'forbidden_transition', $exception->getMessage());
        } catch (Throwable $exception) {
            report($exception);

            return $this->failure($orderId, 'internal_error', __('message.ERROR.SOMETHING_WENT_WRONG'));
        }
    }

    /**
     * @param  array<string, mixed>  $details
     * @return array{order_id: int, success: false, error: array<string, mixed>}
     */
    private function failure(int $orderId, string $code, string $message, array $details = []): array
    {
        $error = ['code' => $code, 'message' => $message];

        if (! empty($details)) {
            $error['details'] = $details;
        }

        return ['order_id' => $orderId, 'success' => false, 'error' => $error];
    }

    /**
     * Locale-safe classification: compare against the same rendered strings the validator produced instead
     * of matching English text.
     *
     * @param  array<string, array<int, string>>  $errors
     */
    private function classifyFlowInputErrors(array $errors): string
    {
        foreach ($errors as $key => $messages) {
            foreach ((array) $messages as $message) {
                if ($message === __('checkout.flow_input_unknown', ['key' => $key])) {
                    return 'unknown_flow_input';
                }
            }
        }

        foreach ($errors as $key => $messages) {
            foreach ((array) $messages as $message) {
                if ($message === __('checkout.flow_input_required', ['key' => $key])) {
                    return 'missing_flow_input';
                }
            }
        }

        return 'invalid_flow_input';
    }

    private function resolveSortOrder(Order $order): ?int
    {
        try {
            if (! OrderFlowService::tablesAvailable() || ! $order->flow_id || ! $order->current_status_id) {
                return null;
            }

            return (int) DB::table('order_flow_statuses')
                ->where('flow_id', $order->flow_id)
                ->where('status_id', $order->current_status_id)
                ->value('sort_order') ?: null;
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }
}
