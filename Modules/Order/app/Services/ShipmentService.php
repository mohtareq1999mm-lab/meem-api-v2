<?php

declare(strict_types=1);

namespace Modules\Order\Services;

use DateTimeInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Order\Enums\ShipmentStatus;
use Modules\Order\Events\ShipmentStatusChanged;
use Modules\Order\Models\Order;
use Modules\Order\Models\OrderTrackingEvent;
use Modules\Order\Models\Shipment;
use Modules\Order\ValueObjects\TransitionActor;
use RuntimeException;

/**
 * Shipment authority — parity port of the legacy shim surface of
 * app/Services/Shipment/ShipmentService.php.
 *
 * Ported methods: list, find, findByUuid, findByTrackingNumber, create, update, updateStatus,
 * recordOrderStatusChange, maybeCompleteOrder, syncOrderMirror (with its aggregate helpers) and the
 * transition writers (writeStatus / writeStatusTimeline / transitionContext / timelineCustomerVisible).
 *
 * Not ported (B8g ticket doc, deviations 3-7): createForFulfillment, the bulk commands, dispatch,
 * markDelivered, cancelShipment, reconcileExternalBookingResult, the provider assignment snapshot, the
 * shipping outbox and the fulfillment sync announcements. Their route families have no v2 ticket.
 */
class ShipmentService
{
    /**
     * #189: named-state precedence for the informational order mirror. `returned` is terminal history and is
     * deliberately absent: outstanding shipments alone determine the aggregate when any exist.
     */
    private const OUTSTANDING_PRECEDENCE = [
        ShipmentStatus::FAILED_DELIVERY,
        ShipmentStatus::DELAYED,
        ShipmentStatus::OUT_FOR_DELIVERY,
        ShipmentStatus::IN_TRANSIT,
        ShipmentStatus::PICKED_UP,
        ShipmentStatus::LABEL_CREATED,
        ShipmentStatus::PENDING,
    ];

    public function __construct(
        private readonly OrderTransitionService $orderTransitions,
        private readonly DeliveryCompletionInvariant $deliveryCompletion,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Shipment>
     */
    public function list(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return Shipment::query()
            ->with(['order'])
            ->when($filters['order_id'] ?? null, fn ($q, $v) => $q->where('order_id', (int) $v))
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filters['courier'] ?? null, fn ($q, $v) => $q->where('courier', $v))
            ->when($filters['tracking_number'] ?? null, fn ($q, $v) => $q->where('tracking_number', 'like', "%{$v}%"))
            ->when($filters['from'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '>=', $v))
            ->when($filters['to'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '<=', $v))
            ->orderBy('created_at', 'desc')
            ->paginate(min($perPage, 100));
    }

    public function find(int $id): Shipment
    {
        return Shipment::query()->with(['order'])->findOrFail($id);
    }

    public function findByUuid(string $uuid): Shipment
    {
        return Shipment::query()->with(['order'])->where('uuid', $uuid)->firstOrFail();
    }

    public function findByTrackingNumber(string $trackingNumber): ?Shipment
    {
        return Shipment::query()->with(['order'])->where('tracking_number', $trackingNumber)->first();
    }

    /**
     * Phase 8 (D8-3): generic creation. B8g deviation 5: the legacy fulfillment branch (must exist, be
     * creatable, carry no active shipment, pass the warehouse-workflow gate) is absent because the
     * fulfillment domain is not ported and the HTTP request cannot carry a fulfillment id.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Shipment
    {
        return DB::transaction(function () use ($data): Shipment {
            if (! empty($data['order_id'])) {
                Order::query()->whereKey((int) $data['order_id'])->lockForUpdate()->first();
            }

            // B8g deviation 4: assignment is stripped, so a carrier-issued shipment id is never stored. The
            // legacy contract was the same shape: client input never supplied it, only the assigning gateway.
            unset($data['provider_shipment_id']);
            $data['status'] = ShipmentStatus::PENDING->value;
            unset($data['idempotency_key']);

            $shipment = Shipment::create($data);

            $this->syncOrderMirror($shipment->fresh());

            return $shipment->fresh();
        });
    }

    /**
     * Canonical shipment transition authority. Locks the order row FIRST (Order -> Shipment, the same
     * direction as the order-cancel cascade) so the same-transaction mirror sync can never introduce a
     * reverse lock edge. Re-reads under lock; refuses illegal transitions loudly.
     *
     * Timestamp semantics (F8-9): shipped_at = carrier handoff, set ONLY on picked_up.
     *
     * @param  array<string, mixed>  $context
     */
    public function updateStatus(int $id, string $newStatus, ?string $notes = null, array $context = []): Shipment
    {
        return DB::transaction(function () use ($id, $newStatus, $notes, $context): Shipment {
            $probe = Shipment::query()->findOrFail($id);

            if ((int) $probe->order_id) {
                Order::query()->whereKey((int) $probe->order_id)->lockForUpdate()->firstOrFail();
            }

            $shipment = Shipment::query()->lockForUpdate()->findOrFail($id);

            if (! $shipment->canTransitionTo($newStatus)) {
                throw new RuntimeException(
                    __('wms.shipment.transition', ['shipment' => $shipment->id, 'from' => $shipment->status, 'to' => $newStatus])
                );
            }

            $this->writeStatus($shipment, $newStatus, $notes, [], $context);

            $fresh = $shipment->fresh();
            $this->syncOrderMirror($fresh);

            return $fresh;
        });
    }

    /**
     * Phase 8 (D8-8): the generic update can no longer move status or forge transition artifacts. Status,
     * cancellation audit fields and transition timestamps change ONLY through the transition authority.
     * Everything else (courier, tracking, notes, addresses, cost...) stays writable and re-syncs the order
     * mirror in the same transaction.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws \InvalidArgumentException when a protected key is present.
     */
    public function update(int $id, array $data): Shipment
    {
        $protected = [
            'status', 'cancelled_by', 'cancel_source', 'cancelled_at', 'cancel_reason',
            'shipped_at', 'delivered_at', 'fulfillment_id', 'order_id', 'uuid', 'idempotency_key',
        ];

        foreach (array_keys($data) as $key) {
            if (in_array(strtolower((string) $key), $protected, true)) {
                throw new \InvalidArgumentException(
                    __('wms.shipment.field_locked', ['field' => Str::limit((string) $key, 200)])
                );
            }
        }

        return DB::transaction(function () use ($id, $data): Shipment {
            $probe = Shipment::query()->findOrFail($id);

            if ((int) $probe->order_id) {
                Order::query()->whereKey((int) $probe->order_id)->lockForUpdate()->firstOrFail();
            }

            $shipment = Shipment::query()->lockForUpdate()->findOrFail($id);
            $shipment->update($data);

            $fresh = $shipment->fresh();
            $this->syncOrderMirror($fresh);

            return $fresh;
        });
    }

    public function maybeCompleteOrder(int $orderId): bool
    {
        $order = Order::query()->whereKey($orderId)->first();

        if (! $order) {
            return false;
        }

        if ($order->status !== Order::ORDER_STATUS_COMPLETED) {
            return false;
        }

        // ADR 0004: the payment/fulfillment/delivered rule lives in exactly one place. `false` keeps its
        // "stay as-is" shape here; the order transition executor maps the same predicate to its own throw.
        // No fulfillments at all (e.g. digital-only): completion is owned by the payment path, not shipment.
        if (! $this->deliveryCompletion->mayComplete($order)) {
            return false;
        }

        $this->orderTransitions->markDelivered($order, TransitionActor::system());

        Log::info('Order auto-delivered after all fulfillments delivered', ['order_id' => $order->id]);

        return true;
    }

    /**
     * #189: the one canonical mirror writer. Shipment rows are the source of truth and the legacy
     * orders.shipment_* columns are a read-model mirror.
     *
     * The amended aggregate uses R = non-cancelled shipments, T = returned, O = neither delivered nor
     * returned, D = delivered. A returned row is immutable history: it never overrides an active O, and only
     * decides the aggregate when no outstanding shipment remains. ETA comes from O only, is unavailable if
     * any O row lacks a reliable ETA, and is never invented. actual_delivery_at is set only for a delivered
     * aggregate, from MAX(delivered_at) over D, and cleared otherwise. No order lifecycle, fulfillment,
     * inventory, payment, status or completion timestamp is touched. Tracking/courier stay
     * last-writer-wins and are never wiped by NULL.
     */
    public function syncOrderMirror(Shipment $shipment): void
    {
        if (! Schema::hasTable('orders') || ! Schema::hasColumn('orders', 'shipment_status')) {
            return;
        }

        $orderId = (int) $shipment->order_id;
        $shipments = $orderId > 0
            ? Shipment::query()->where('order_id', $orderId)->get(['status', 'tracking_number', 'courier', 'estimated_delivery_at', 'delivered_at'])
            : collect();

        if ($shipments->isEmpty()) {
            return;
        }

        $aggregate = $this->orderMirrorAggregate($shipments);

        if ($aggregate['status'] === null) {
            return;
        }

        $payload = ['shipment_status' => $aggregate['status']];

        if (Schema::hasColumn('orders', 'estimated_delivery_at')) {
            $payload['estimated_delivery_at'] = $aggregate['eta'];
        }

        if (Schema::hasColumn('orders', 'actual_delivery_at')) {
            $payload['actual_delivery_at'] = $aggregate['actual_delivery_at'];
        }

        if (Schema::hasColumn('orders', 'tracking_number') && $shipment->tracking_number !== null) {
            $payload['tracking_number'] = $shipment->tracking_number;
        }

        if (Schema::hasColumn('orders', 'courier_name') && $shipment->courier !== null) {
            $payload['courier_name'] = $shipment->courier;
        }

        $this->applyOrderMirror($orderId, $payload);
    }

    /**
     * #137: legacy admin endpoint adapter. It has no canonical shipment row (order-only labels remain
     * valid), so this path writes the canonical timeline row and the order mirror through the same
     * authority, in the same transaction, without inventing a shipment lifecycle step.
     *
     * @param  array<string, mixed>  $details
     */
    public function recordOrderStatusChange(int $orderId, string $newStatus, array $details = []): void
    {
        DB::transaction(function () use ($orderId, $newStatus, $details): void {
            $order = Order::withoutGlobalScopes()->whereKey($orderId)->lockForUpdate()->firstOrFail();
            $oldStatus = (string) ($order->shipment_status ?? 'pending');
            $shipment = Shipment::query()->where('order_id', $orderId)->latest('id')->first();

            $context = $this->transitionContext(array_merge($details, ['source' => 'admin']));
            $timeline = $this->writeStatusTimeline($shipment, $oldStatus, $newStatus, $context, [
                'order_id' => (int) $order->id,
            ] + $details);

            $payload = ['shipment_status' => $newStatus];

            if (($details['tracking_number'] ?? null) !== null) {
                $payload['tracking_number'] = (string) $details['tracking_number'];
            }

            if (($details['courier_name'] ?? null) !== null) {
                $payload['courier_name'] = (string) $details['courier_name'];
            }

            if (($details['estimated_delivery_at'] ?? null) !== null) {
                $payload['estimated_delivery_at'] = $details['estimated_delivery_at'];
            }

            if ($newStatus === 'delivered') {
                $payload['actual_delivery_at'] = now();
            }

            $this->applyOrderMirror((int) $order->id, $payload);

            event(ShipmentStatusChanged::forTransition($order, $timeline, $shipment, $details + $context));
        });
    }

    /**
     * @param  Collection<int, Shipment>  $shipments
     * @return array{status: ?string, eta: mixed, actual_delivery_at: mixed}
     */
    private function orderMirrorAggregate(Collection $shipments): array
    {
        $required = $shipments->where('status', '!=', ShipmentStatus::CANCELLED->value)->values();

        if ($required->isEmpty()) {
            return $this->mirrorState(ShipmentStatus::CANCELLED->value);
        }

        $outstanding = $required->whereNotIn('status', [
            ShipmentStatus::DELIVERED->value,
            ShipmentStatus::RETURNED->value,
        ])->values();

        if ($outstanding->isEmpty()) {
            return $this->aggregateTerminalShipments($required);
        }

        $status = $this->aggregateOutstandingStatus($outstanding);

        if ($status === null) {
            // Fail closed: an unknown status never becomes a fabricated state.
            return $this->mirrorState(null);
        }

        $state = $this->mirrorState($status);
        $state['eta'] = $this->aggregateEta($outstanding);

        return $state;
    }

    /**
     * @param  Collection<int, Shipment>  $required
     * @return array{status: ?string, eta: mixed, actual_delivery_at: mixed}
     */
    private function aggregateTerminalShipments(Collection $required): array
    {
        if ($required->contains('status', ShipmentStatus::RETURNED->value)) {
            return $this->mirrorState(ShipmentStatus::RETURNED->value);
        }

        $state = $this->mirrorState(ShipmentStatus::DELIVERED->value);
        $state['actual_delivery_at'] = $required
            ->where('status', ShipmentStatus::DELIVERED->value)
            ->pluck('delivered_at')
            ->filter()
            ->max();

        return $state;
    }

    /**
     * @param  Collection<int, Shipment>  $outstanding
     */
    private function aggregateOutstandingStatus(Collection $outstanding): ?string
    {
        foreach (self::OUTSTANDING_PRECEDENCE as $case) {
            if ($outstanding->contains('status', $case->value)) {
                return $case->value;
            }
        }

        return null;
    }

    /**
     * @param  Collection<int, Shipment>  $outstanding
     */
    private function aggregateEta(Collection $outstanding): mixed
    {
        // No shipment-level ETA freshness signal exists here: a failed attempt's old ETA is unreliable, as is
        // any missing ETA.
        $unreliable = $outstanding->contains(
            fn (Shipment $row) => $row->estimated_delivery_at === null
                || $row->status === ShipmentStatus::FAILED_DELIVERY->value,
        );

        return $unreliable ? null : $outstanding->pluck('estimated_delivery_at')->max();
    }

    /**
     * @return array{status: ?string, eta: null, actual_delivery_at: null}
     */
    private function mirrorState(?string $status): array
    {
        return ['status' => $status, 'eta' => null, 'actual_delivery_at' => null];
    }

    /**
     * Single persistence point for the legacy orders shipment mirror.
     *
     * @param  array<string, mixed>  $payload
     */
    private function applyOrderMirror(int $orderId, array $payload): void
    {
        if (! Schema::hasTable('orders') || ! Schema::hasColumn('orders', 'shipment_status')) {
            return;
        }

        Order::withoutGlobalScopes()->whereKey($orderId)->update($payload);
    }

    /**
     * @param  array<string, mixed>  $extraPayload
     * @param  array<string, mixed>  $transitionContext
     */
    private function writeStatus(
        Shipment $shipment,
        string $newStatus,
        ?string $notes,
        array $extraPayload = [],
        array $transitionContext = [],
    ): OrderTrackingEvent {
        if (! $shipment->canTransitionTo($newStatus)) {
            throw new RuntimeException(
                __('wms.shipment.transition', ['shipment' => $shipment->id, 'from' => $shipment->status, 'to' => $newStatus])
            );
        }

        $oldStatus = (string) $shipment->status;
        $payload = array_merge([
            'status' => $newStatus,
            'notes' => $notes ?? $shipment->notes,
        ], $extraPayload);

        if ($newStatus === 'picked_up') {
            $payload['shipped_at'] = $shipment->shipped_at ?? now();
        }

        if ($newStatus === 'delivered') {
            $payload['delivered_at'] = now();
        }

        $shipment->update($payload);

        $context = $this->transitionContext($transitionContext);
        $timeline = $this->writeStatusTimeline($shipment, $oldStatus, $newStatus, $context);
        $order = Order::withoutGlobalScopes()->whereKey((int) $shipment->order_id)->firstOrFail();

        event(ShipmentStatusChanged::forTransition($order, $timeline, $shipment, array_merge($context, [
            'tracking_number' => $shipment->tracking_number,
            'courier_name' => $shipment->courier,
            'estimated_delivery_at' => $shipment->estimated_delivery_at,
        ])));

        return $timeline;
    }

    /**
     * #137: the canonical shipment timeline writer. No try/catch by design — a failure here must abort the
     * enclosing transition transaction.
     *
     * @param  array{actor_type:string,actor_id:?int,actor_name:string,source:string}  $context
     * @param  array<string, mixed>  $details
     */
    private function writeStatusTimeline(
        ?Shipment $shipment,
        string $oldStatus,
        string $newStatus,
        array $context,
        array $details = [],
    ): OrderTrackingEvent {
        $orderId = (int) ($details['order_id'] ?? ($shipment !== null ? (int) $shipment->order_id : 0));
        $estimated = $details['estimated_delivery_at'] ?? $shipment?->estimated_delivery_at;
        $metadata = [
            'old_status' => $oldStatus,
            'new_status' => $newStatus,
            'tracking_number' => $details['tracking_number'] ?? $shipment?->tracking_number,
            'courier_name' => $details['courier_name'] ?? $shipment?->courier,
            'location_data' => $details['location_data'] ?? null,
            'estimated_delivery' => $estimated instanceof DateTimeInterface
                ? (method_exists($estimated, 'toIso8601String') ? $estimated->toIso8601String() : $estimated->format(DateTimeInterface::ATOM))
                : null,
            'changed_at' => now()->toIso8601String(),
        ];

        return OrderTrackingEvent::create([
            'order_id' => $orderId,
            'shipment_id' => $shipment?->id ? (int) $shipment->id : null,
            'event_type' => 'shipment.status_changed',
            'event_timestamp' => now(),
            'actor_type' => $context['actor_type'],
            'actor_id' => $context['actor_id'],
            'actor_name' => $context['actor_name'],
            'old_status' => $oldStatus,
            'new_status' => $newStatus,
            'metadata' => $metadata,
            'customer_visible' => $this->timelineCustomerVisible($newStatus),
            'customer_label_key' => "tracking.shipment.{$newStatus}",
            'customer_description_key' => "tracking.shipment.{$newStatus}_description",
            'admin_notes' => null,
            'source' => $context['source'],
            'ip_address' => request()->ip(),
        ]);
    }

    /**
     * Single actor/source derivation for every canonical transition. Explicit context wins; ambient auth is
     * consulted once at the authority boundary, never in a controller, listener or resource.
     *
     * @param  array<string, mixed>  $context
     * @return array{actor_type:string,actor_id:?int,actor_name:string,source:string}
     */
    private function transitionContext(array $context = []): array
    {
        $user = auth()->user();
        $userName = $user !== null ? data_get($user, 'name') : null;

        return [
            'actor_type' => $context['actor_type'] ?? ($user ? TransitionActor::user($user)->historyActorType() : TransitionActor::KIND_SYSTEM),
            'actor_id' => array_key_exists('actor_id', $context)
                ? ($context['actor_id'] !== null ? (int) $context['actor_id'] : null)
                : ($user?->getAuthIdentifier() !== null ? (int) $user->getAuthIdentifier() : null),
            'actor_name' => $context['actor_name'] ?? (is_string($userName) && $userName !== '' ? $userName : 'System'),
            'source' => $context['source'] ?? 'direct',
        ];
    }

    private function timelineCustomerVisible(string $status): bool
    {
        return ! in_array($status, ['pending', 'label_created'], true);
    }
}
