<?php

declare(strict_types=1);

namespace Modules\Order\Services;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Modules\Order\Exceptions\FlowInputValidationException;
use Modules\Order\Models\FlowInput;
use Modules\Order\Models\Order;
use Modules\Order\Models\OrderFlow;
use Modules\Order\Models\OrderFlowValue;
use Modules\Order\Models\OrderStatus;
use RuntimeException;
use Throwable;

/**
 * Order flow authority — parity port of legacy app/Services/OrderFlow/OrderFlowService.php.
 *
 * B8b ports the definition half: the catalog/flow seeds (single source of truth for the
 * migration seeder), shipping-type/flow resolution and the terminal-status set. The transition
 * authority (userCanTransitionTo, allowsFlowTransition, assignFlowToOrder, flow values, input
 * validation and the granular change-order-status.* permissions) is coupled to the orders table
 * and lands with the orders/statuses ticket (B8b deviation 3).
 */
class OrderFlowService
{
    public const SHIPPING_LOCAL = 'local';

    public const SHIPPING_INTERNATIONAL = 'international';

    /**
     * Granular target-status permission convention:
     * change-order-status.<stable-status-code>.
     */
    public const TARGET_STATUS_PERMISSION_PREFIX = 'change-order-status.';

    /** Supported business shipping types. Controlled discriminator:
     * exactly local|international. Availability additionally needs an
     * ACTIVE flow; unknown types fail closed at resolution. */
    /**
     * Input key -> orders column for BUSINESS copies.
     *
     * Only keys listed here write to the orders row; every validated value (listed or not) is
     * snapshotted to order_flow_values for audit. governorate/address/pickup/warehouse intentionally
     * absent: they reuse their existing checkout columns, never flow_values.
     */
    public const FLOW_VALUE_ORDER_COLUMNS = [
        'from_country' => 'origin_country_id',
        'to_country' => 'destination_country_id',
        'customs_reference' => 'customs_reference',
    ];

    public const SUPPORTED_SHIPPING_TYPES = [
        self::SHIPPING_LOCAL,
        self::SHIPPING_INTERNATIONAL,
    ];

    /**
     * Terminal order statuses: an order sitting here has no forward
     * lifecycle path (absorbing or functionally terminal). Single source
     * of truth for every in-flight guard: "in-flight" = NOT in this set.
     * failed_delivery is deliberately absent — a failed attempt can still
     * re-drive to out_for_delivery/returned.
     */
    public const TERMINAL_STATUSES = [
        'delivered',
        'cancelled',
        'completed',
        'returned',
    ];

    public static function isTerminalStatus(string $code): bool
    {
        return in_array($code, self::TERMINAL_STATUSES, true);
    }

    /**
     * All codes orders.status may hold. MUST stay in sync with the widened
     * orders.status ENUM.
     */
    public const ALL_STATUS_CODES = [
        'pending',
        'processing',
        'packed',
        'shipped',
        'in_transit',
        'arrived_at_destination_country',
        'customs_clearance',
        'customs_hold',
        'customs_cleared',
        'local_carrier',
        'out_for_delivery',
        'delivered',
        'failed_delivery',
        'returned',
        'completed',
        'cancelled',
        'confirmed',
        'ready_to_ship',
        'ready_for_pickup',
        'picked_up',
        'export_processing',
        'import_processing',
    ];

    /**
     * Global catalog seed. Single source of truth for the migration seeder.
     *
     * @return array<int, array{code: string, name: string, description: string, is_active: bool}>
     */
    public static function catalogSeed(): array
    {
        return [
            ['code' => 'pending', 'name' => 'Pending', 'description' => 'Order created, awaiting processing', 'is_active' => true],
            ['code' => 'processing', 'name' => 'Processing', 'description' => 'Order is being prepared', 'is_active' => true],
            ['code' => 'packed', 'name' => 'Packed', 'description' => 'Order packed and ready to ship', 'is_active' => true],
            ['code' => 'shipped', 'name' => 'Shipped', 'description' => 'Order handed to the carrier', 'is_active' => true],
            ['code' => 'in_transit', 'name' => 'In Transit', 'description' => 'Shipment moving between hubs', 'is_active' => true],
            ['code' => 'arrived_at_destination_country', 'name' => 'Arrived at Destination Country', 'description' => 'International shipment arrived in the destination country', 'is_active' => true],
            ['code' => 'customs_clearance', 'name' => 'Customs Clearance', 'description' => 'Shipment under customs inspection', 'is_active' => true],
            ['code' => 'customs_hold', 'name' => 'Customs Hold', 'description' => 'Customs held the shipment for additional review (custom flows only)', 'is_active' => true],
            ['code' => 'customs_cleared', 'name' => 'Customs Cleared', 'description' => 'Customs released the shipment', 'is_active' => true],
            ['code' => 'export_processing', 'name' => 'Export Processing', 'description' => 'Shipment prepared for export', 'is_active' => true],
            ['code' => 'import_processing', 'name' => 'Import Processing', 'description' => 'Shipment processed on import (custom flows only)', 'is_active' => true],
            ['code' => 'local_carrier', 'name' => 'Local Carrier', 'description' => 'Handed to the local last-mile carrier', 'is_active' => true],
            ['code' => 'out_for_delivery', 'name' => 'Out for Delivery', 'description' => 'Courier is delivering the order', 'is_active' => true],
            ['code' => 'delivered', 'name' => 'Delivered', 'description' => 'Order delivered to the customer', 'is_active' => true],
            ['code' => 'failed_delivery', 'name' => 'Failed Delivery', 'description' => 'A delivery attempt failed', 'is_active' => true],
            ['code' => 'returned', 'name' => 'Returned', 'description' => 'Order returned to sender', 'is_active' => true],
            ['code' => 'completed', 'name' => 'Completed', 'description' => 'Payment confirmed / order fulfilled', 'is_active' => true],
            ['code' => 'cancelled', 'name' => 'Cancelled', 'description' => 'Order cancelled', 'is_active' => true],
            ['code' => 'confirmed', 'name' => 'Confirmed', 'description' => 'Order confirmed, awaiting preparation (custom flows only)', 'is_active' => true],
            ['code' => 'ready_to_ship', 'name' => 'Ready to Ship', 'description' => 'Order ready to hand to the carrier (custom flows only)', 'is_active' => true],
            ['code' => 'ready_for_pickup', 'name' => 'Ready for Pickup', 'description' => 'Order ready for customer pickup (custom flows only)', 'is_active' => true],
            ['code' => 'picked_up', 'name' => 'Picked Up', 'description' => 'Shipment picked up from origin (custom flows only)', 'is_active' => true],
        ];
    }

    /**
     * Flow seed. Single source of truth for the migration seeder.
     *
     * @return array<int, array{code: string, name: string, shipping_type: string, is_default: bool, is_active: bool, statuses: array<int, string>}>
     */
    public static function flowsSeed(): array
    {
        return [
            [
                'code' => 'local',
                'name' => 'Local Flow',
                'shipping_type' => self::SHIPPING_LOCAL,
                'is_default' => true,
                'is_active' => true,
                'statuses' => ['pending', 'processing', 'packed', 'shipped', 'out_for_delivery', 'delivered'],
            ],
            [
                'code' => 'international',
                'name' => 'International Flow',
                'shipping_type' => self::SHIPPING_INTERNATIONAL,
                'is_default' => true,
                'is_active' => true,
                'statuses' => [
                    'pending',
                    'processing',
                    'packed',
                    'export_processing',
                    'shipped',
                    'in_transit',
                    'arrived_at_destination_country',
                    'customs_clearance',
                    'customs_cleared',
                    'local_carrier',
                    'out_for_delivery',
                    'delivered',
                ],
            ],
        ];
    }

    public static function normalizeShippingType(?string $shippingType): string
    {
        $type = strtolower(trim((string) $shippingType));

        return $type === '' ? self::SHIPPING_LOCAL : $type;
    }

    public static function tablesAvailable(): bool
    {
        try {
            return Schema::hasTable('order_statuses')
                && Schema::hasTable('order_flows')
                && Schema::hasTable('order_flow_statuses');
        } catch (Throwable) {
            return false;
        }
    }

    public static function orderFlowColumnsAvailable(): bool
    {
        try {
            return self::tablesAvailable()
                && Schema::hasColumn('orders', 'shipping_type')
                && Schema::hasColumn('orders', 'flow_id')
                && Schema::hasColumn('orders', 'current_status_id');
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Controlled resolution, fail-closed availability: the shipping type
     * must be a supported business value (local|international) AND have an
     * ACTIVE flow. Anything else throws.
     *
     * Multi-flow: several ACTIVE flows may share one type. Type-only
     * resolution is deterministic via the default policy — a single active
     * flow wins outright; with several, the one active default wins; with
     * none (or competing defaults) resolution throws `flow_ambiguous`
     * instead of picking an arbitrary first row.
     *
     * @throws InvalidArgumentException
     */
    public function resolveFlowForShippingType(?string $shippingType): OrderFlow
    {
        $type = self::normalizeShippingType($shippingType);

        if (! in_array($type, self::SUPPORTED_SHIPPING_TYPES, true)) {
            throw new InvalidArgumentException(__('checkout.shipping_type_unsupported'));
        }

        $active = OrderFlow::query()
            ->where('shipping_type', $type)
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->get();

        if ($active->isEmpty()) {
            throw new InvalidArgumentException(__('checkout.shipping_type_unavailable'));
        }

        if ($active->count() === 1) {
            return $active->first();
        }

        $defaults = $active->where('is_default', true)->values();

        if ($defaults->count() === 1) {
            return $defaults->first();
        }

        throw new InvalidArgumentException(__('checkout.flow_ambiguous'));
    }

    /**
     * Explicit flow resolution for checkout/admin selection.
     *
     * @throws InvalidArgumentException
     */
    public function resolveCheckoutFlow(?string $shippingType, ?string $flowCode = null, ?int $flowId = null): OrderFlow
    {
        $flowCode = is_string($flowCode) ? trim($flowCode) : null;
        $flowCode = ($flowCode === '' ? null : $flowCode);

        if ($flowCode === null && $flowId === null) {
            return $this->resolveFlowForShippingType($shippingType);
        }

        $flow = $flowCode !== null
            ? OrderFlow::query()->where('code', $flowCode)->first()
            : OrderFlow::query()->whereKey($flowId)->first();

        if (! $flow) {
            throw new InvalidArgumentException(__('checkout.shipping_type_unavailable'));
        }

        if (! $flow->is_active) {
            throw new InvalidArgumentException(__('checkout.flow_inactive'));
        }

        if ($shippingType !== null && trim((string) $shippingType) !== '') {
            $type = self::normalizeShippingType($shippingType);

            if (! in_array($type, self::SUPPORTED_SHIPPING_TYPES, true)) {
                throw new InvalidArgumentException(__('checkout.shipping_type_unsupported'));
            }

            if ($flow->shipping_type !== $type) {
                throw new InvalidArgumentException(__('checkout.flow_mismatch'));
            }
        }

        return $flow;
    }

    /**
     * Validate an ordered status-id list for a flow (array order = transition map).
     *
     * @param  array<int, mixed>  $statusIds
     * @return Collection<int, OrderStatus>
     *
     * @throws InvalidArgumentException
     */
    public function validateFlowStatuses(array $statusIds): Collection
    {
        if (empty($statusIds)) {
            throw new InvalidArgumentException(__('checkout.flow_statuses_required'));
        }

        $ids = array_map('intval', array_values($statusIds));
        if (count($ids) !== count(array_unique($ids))) {
            throw new InvalidArgumentException(__('checkout.flow_statuses_duplicate'));
        }

        $statuses = OrderStatus::query()->whereIn('id', $ids)->get()->keyBy('id');

        if ($statuses->count() !== count($ids)) {
            throw new InvalidArgumentException(__('checkout.flow_statuses_unknown'));
        }

        foreach ($ids as $id) {
            if (! $statuses[$id]->is_active) {
                throw new InvalidArgumentException(
                    __('checkout.flow_status_inactive', ['code' => $statuses[$id]->code])
                );
            }
        }

        return collect($ids)->map(fn (int $id) => $statuses[$id]);
    }

    /**
     * Validate one flow-input definition (shape beyond the FormRequest rules).
     *
     * @param  array<string, mixed>  $data
     *
     * @throws InvalidArgumentException
     */
    public function validateFlowInputDefinition(array $data): void
    {
        $key = (string) ($data['key'] ?? '');

        if (! preg_match('/^[a-z][a-z0-9_]{1,49}$/', $key)) {
            throw new InvalidArgumentException(__('checkout.flow_input_key_invalid'));
        }

        if (! in_array($data['type'] ?? null, FlowInput::TYPES, true)) {
            throw new InvalidArgumentException(__('checkout.flow_input_type_unsupported'));
        }

        if (isset($data['source'])
            && ! in_array($data['source'], FlowInput::SOURCES, true)
        ) {
            throw new InvalidArgumentException(__('checkout.flow_input_source_unsupported'));
        }

        $requiredAt = (string) ($data['required_at'] ?? FlowInput::REQUIRED_AT_CHECKOUT);

        if ($requiredAt !== FlowInput::REQUIRED_AT_CHECKOUT
            && ! preg_match('/^transition:[a-z_]{1,60}$/', $requiredAt)
        ) {
            throw new InvalidArgumentException(__('checkout.flow_input_required_at_invalid'));
        }

        if (str_starts_with($requiredAt, 'transition:')) {
            $code = substr($requiredAt, strlen('transition:'));

            if (! in_array($code, self::ALL_STATUS_CODES, true)) {
                throw new InvalidArgumentException(__('checkout.flow_input_required_at_unknown_status'));
            }
        }

        $label = $data['label'] ?? null;
        $labelEn = is_array($label) ? ($label['en'] ?? null) : $label;

        if (! is_string($labelEn) || trim($labelEn) === '') {
            throw new InvalidArgumentException(__('checkout.flow_input_label_required'));
        }
    }

    /**
     * Deterministic granular permission for a target status code.
     */
    public static function targetStatusPermission(string $code): string
    {
        return self::TARGET_STATUS_PERMISSION_PREFIX.$code;
    }

    /**
     * @return Collection<int, OrderStatus>
     */
    public function orderedStatuses(OrderFlow $flow): Collection
    {
        return $flow->statuses()->orderBy('order_flow_statuses.sort_order')->get();
    }

    /**
     * Flow columns for a creation INSERT (decision D2): resolved flow +
     * a stage mirror consistent with the requested starting status.
     * Event-independent (pure computation) so creation doors can merge the
     * columns into the INSERT itself — safe under faked/suppressed model
     * events where the model-level backstop cannot run. Fail-closed:
     * unavailable flow or unknown status throws BEFORE any row is written.
     *
     * @return array{shipping_type: string, flow_id: int, current_status_id: int}
     */
    public function columnsForNewOrder(?string $shippingType, ?string $statusCode, ?int $flowId = null, ?string $flowCode = null): array
    {
        $flow = ($flowId !== null || $flowCode !== null)
            ? $this->resolveCheckoutFlow($shippingType, $flowCode, $flowId)
            : $this->resolveFlowForShippingType($shippingType);

        $statusId = $this->statusIdForCode($statusCode ?: 'pending');

        if ($statusId === null) {
            throw new RuntimeException(__('checkout.flow_statuses_unknown'));
        }

        return [
            'shipping_type' => $flow->shipping_type,
            'flow_id' => $flow->id,
            'current_status_id' => $statusId,
        ];
    }

    /**
     * Assign shipping type + flow + first status to an existing order row.
     * Applies columnsForNewOrder() ('pending'-flavoured first stage) and
     * persists; creation doors that can merge columns into the INSERT
     * prefer the helper directly so the guarantee holds event-independently.
     */
    public function assignFlowToOrder(Order $order, ?string $shippingType, ?int $flowId = null, ?string $flowCode = null): Order
    {
        $flow = ($flowId !== null || $flowCode !== null)
            ? $this->resolveCheckoutFlow($shippingType, $flowCode, $flowId)
            : $this->resolveFlowForShippingType($shippingType);
        $first = $this->firstStatus($flow);

        $order->forceFill([
            'shipping_type' => $flow->shipping_type,
            'flow_id' => $flow->id,
            'current_status_id' => $first->id,
            'status' => $first->code,
        ])->save();

        return $order->fresh();
    }

    public function firstStatus(OrderFlow $flow): OrderStatus
    {
        $first = $this->orderedStatuses($flow)->first();

        if (! $first) {
            throw new RuntimeException(__('checkout.flow_not_configured'));
        }

        return $first;
    }

    public function nextStatus(OrderFlow $flow, string $fromCode): ?OrderStatus
    {
        $ordered = $this->orderedStatuses($flow)->values();
        $index = $ordered->search(fn (OrderStatus $status): bool => $status->code === $fromCode);

        if ($index === false) {
            return null;
        }

        return $ordered->get($index + 1);
    }

    public function statusIdForCode(string $code): ?int
    {
        $id = OrderStatus::query()->where('code', $code)->value('id');

        return $id === null ? null : (int) $id;
    }

    /**
     * Does the actor hold the granular permission for the target status?
     * A null actor means system-driven (callbacks, jobs, console): those paths are authorized by
     * their own context (provider verification, expiry policy), so they pass here.
     */
    public function userCanTransitionTo(mixed $user, string $code): bool
    {
        if ($user === null) {
            return true;
        }

        try {
            if (method_exists($user, 'hasPermissionTo')) {
                return (bool) $user->hasPermissionTo(self::targetStatusPermission($code));
            }
        } catch (Throwable $e) {
            report($e);
        }

        return false;
    }

    /**
     * @throws AuthorizationException (renders 403)
     */
    public function assertUserCanTransitionTo(mixed $user, string $code): void
    {
        if (! $this->userCanTransitionTo($user, $code)) {
            throw new AuthorizationException(
                __('checkout.status_target_forbidden', ['status' => $code])
            );
        }
    }

    /**
     * Flow-side transition check. Union semantics with the legacy map: anything the legacy map allows
     * stays allowed; logistics steps additionally require immediate succession in the order's flow.
     *
     * Supervised exits (mirror the shipment machine, keep flows linear):
     * - completed: payment milestone, reachable from any non-terminal flow status.
     * - cancelled: universal exit EXCEPT from completed, delivered and cancelled.
     * - failed_delivery / returned: carrier exits around out_for_delivery.
     * Transitions INTO an inactive status are fail-closed.
     */
    public function allowsFlowTransition(?Order $order, string $from, string $to): bool
    {
        if (! self::orderFlowColumnsAvailable() || ! $order || ! $order->flow_id) {
            return false;
        }

        if ($from === $to) {
            return true;
        }

        if (in_array($from, ['delivered', 'cancelled'], true)) {
            return false;
        }

        if ($to === 'cancelled') {
            return $from !== 'completed';
        }

        if ($to === 'completed') {
            return true;
        }

        if ($to === 'delivered' && $from === 'completed') {
            // Terminal absorption: a completed (paid) order reaches delivered via shipment
            // confirmation without walking every logistics stage.
            return true;
        }

        if ($to === 'failed_delivery') {
            return $from === 'out_for_delivery';
        }

        if ($to === 'returned') {
            return in_array($from, ['failed_delivery', 'out_for_delivery'], true);
        }

        $flow = OrderFlow::query()->find($order->flow_id);

        if (! $flow) {
            return false;
        }

        $next = $this->nextStatus($flow, $from);

        return $next !== null && $next->code === $to && (bool) $next->is_active;
    }

    /**
     * Flow-less migration-window advisory targets (ADR 0004): where may this order go when it has no
     * assigned flow? The transition GUARD is flow-only, so this advisory surface is the legacy static
     * map moved behind the flow module.
     *
     * @return array<int, string>
     */
    public static function flowlessAdvisoryTargets(?string $from): array
    {
        return [
            'pending' => ['pending', 'processing', 'completed', 'cancelled'],
            'processing' => ['processing', 'completed', 'cancelled'],
            'completed' => ['completed', 'delivered'],
            'delivered' => ['delivered'],
            'cancelled' => ['cancelled'],
        ][(string) $from] ?? [];
    }

    /**
     * @return Collection<int, FlowInput>
     */
    public function activeInputs(OrderFlow $flow): Collection
    {
        return $flow->inputs()->active()->ordered()->get();
    }

    /**
     * Inputs demanded in a context ('checkout' or 'transition:<code>').
     *
     * @return Collection<int, FlowInput>
     */
    public function requiredInputsFor(OrderFlow $flow, string $context): Collection
    {
        return $this->activeInputs($flow)->filter(
            fn (FlowInput $input): bool => $input->isRequiredInContext($context)
        )->values();
    }

    /**
     * Validate submitted flow_values for a context. Thin delegation so callers depend on the flow
     * authority, not the validator directly.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed> validated (normalized) values
     *
     * @throws FlowInputValidationException
     */
    public function validateFlowValues(OrderFlow $flow, array $values, string $context): array
    {
        return app(FlowInputValidator::class)->validate($flow, $values, $context);
    }

    /**
     * Persist validated flow values: business copies to their owning columns + immutable audit rows.
     * Call inside the caller's transaction; no commit here.
     *
     * @param  array<string, mixed>  $validated
     */
    public function persistValidatedValues(Order $order, array $validated, string $context): void
    {
        if (empty($validated)) {
            return;
        }

        $orderColumns = [];

        foreach (self::FLOW_VALUE_ORDER_COLUMNS as $key => $column) {
            if (array_key_exists($key, $validated) && $validated[$key] !== null && $validated[$key] !== '') {
                $orderColumns[$column] = $validated[$key];
            }
        }

        if (! empty($orderColumns) && self::orderFlowColumnsAvailable()) {
            $order->forceFill($orderColumns)->save();
        }

        if (! self::tablesAvailable()) {
            return;
        }

        try {
            $flowValuesTable = Schema::hasTable('order_flow_values');
        } catch (Throwable) {
            return;
        }

        if (! $flowValuesTable) {
            return;
        }

        foreach ($validated as $key => $value) {
            OrderFlowValue::query()->updateOrCreate(
                [
                    'order_id' => $order->getKey(),
                    'input_key' => $key,
                    'context' => $context,
                ],
                [
                    'flow_id' => $order->flow_id,
                    'value' => ['value' => $value],
                    'validated_at' => now(),
                ],
            );
        }
    }

    /**
     * History provenance for a transition: which flow the order is on and the codes it moved between.
     * Empty when the order has no flow (legacy parity).
     *
     * @return array<string, mixed>
     */
    public function flowMetadata(?Order $order, string $from, string $to): array
    {
        if (! self::orderFlowColumnsAvailable() || ! $order || ! $order->flow_id) {
            return [];
        }

        $flow = OrderFlow::query()->find($order->flow_id);

        return [
            'flow_id' => $order->flow_id,
            'flow_code' => $flow?->code,
            'from_code' => $from,
            'to_code' => $to,
        ];
    }
}
