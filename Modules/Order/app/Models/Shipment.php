<?php

declare(strict_types=1);

namespace Modules\Order\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use Modules\Users\Models\User;
use Modules\Warehouse\Models\Fulfillment;
use RuntimeException;

/**
 * Parity port of legacy app/Models/Shipment.php (all lines).
 *
 * B8g deviation 2: the legacy fulfillment() and packingTask() relations are absent because those models are
 * not ported; cancelledBy() targets the v2 user model.
 *
 * #175: provider snapshots are intentionally not model-immutable. They are rewritten only through the
 * audited assignment workflow (not ported, see the B8g ticket doc), and event-inbox immutability rules do
 * not apply here.
 *
 * @property int $id
 * @property string $uuid
 * @property int $order_id
 * @property int|null $fulfillment_id
 * @property-read Fulfillment|null $fulfillment
 * @property int|null $packing_task_id
 * @property string|null $tracking_number
 * @property string|null $provider_shipment_id
 * @property string|null $idempotency_key
 * @property string|null $courier
 * @property string|null $provider_code
 * @property string|null $provider_mode
 * @property string|null $mapping_version
 * @property string|null $provider_service_level
 * @property bool $provider_override
 * @property mixed $awb_created_at
 * @property string|null $external_booking_state
 * @property string|null $external_booking_reference
 * @property mixed $external_booking_reconciled_at
 * @property string|null $external_booking_reconciliation_note
 * @property string $status
 * @property string|null $shipping_method
 * @property float $shipping_cost
 * @property string $currency
 * @property array<string, mixed>|null $origin_address
 * @property array<string, mixed>|null $destination_address
 * @property array<int, mixed>|null $items
 * @property float|null $total_weight
 * @property string $weight_unit
 * @property mixed $shipped_at
 * @property mixed $estimated_delivery_at
 * @property mixed $delivered_at
 * @property int|null $cancelled_by
 * @property string|null $cancel_source
 * @property mixed $cancelled_at
 * @property string|null $cancel_reason
 * @property string|null $notes
 * @property array<string, mixed>|null $metadata
 * @property mixed $created_at
 * @property mixed $updated_at
 * @property-read Order|null $order
 */
class Shipment extends Model
{
    protected $table = 'shipments';

    protected $fillable = [
        'uuid',
        'order_id',
        'fulfillment_id',
        'packing_task_id',
        'tracking_number',
        'provider_shipment_id',
        'idempotency_key',
        'courier',
        'provider_code',
        'provider_mode',
        'mapping_version',
        'provider_service_level',
        'provider_override',
        'awb_created_at',
        'external_booking_state',
        'external_booking_reference',
        'external_booking_reconciled_at',
        'external_booking_reconciliation_note',
        'status',
        'shipping_method',
        'shipping_cost',
        'currency',
        'origin_address',
        'destination_address',
        'items',
        'total_weight',
        'weight_unit',
        'shipped_at',
        'estimated_delivery_at',
        'delivered_at',
        'cancelled_by',
        'cancel_source',
        'cancelled_at',
        'cancel_reason',
        'notes',
        'metadata',
    ];

    protected $casts = [
        'origin_address' => 'array',
        'destination_address' => 'array',
        'items' => 'array',
        'metadata' => 'array',
        'shipped_at' => 'datetime',
        'estimated_delivery_at' => 'datetime',
        'delivered_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'awb_created_at' => 'datetime',
        'external_booking_reconciled_at' => 'datetime',
        'provider_override' => 'bool',
        'provider_mode' => 'string',
        'mapping_version' => 'string',
        'shipping_cost' => 'float',
        'total_weight' => 'float',
    ];

    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (self $shipment): void {
            if (empty($shipment->uuid)) {
                $shipment->uuid = (string) Str::orderedUuid();
            }
        });

        // Round 12 (C-02): returned rows are immutable audit history. The guard lives on the model so every
        // writer is covered, not just ShipmentService's update path.
        static::updating(function (self $shipment): void {
            if ((string) $shipment->getOriginal('status') === 'returned') {
                throw new RuntimeException(__('wms.shipment.returned_immutable', ['shipment' => $shipment->id]));
            }
        });

        static::deleting(function (self $shipment): void {
            if ((string) $shipment->status === 'returned') {
                throw new RuntimeException(__('wms.shipment.returned_immutable', ['shipment' => $shipment->id]));
            }
        });
    }

    /**
     * P9-8: the fulfillment a WMS-surfaced shipment belongs to. Null for order-only labels, which are not
     * part of the WMS surface.
     *
     * @return BelongsTo<Fulfillment, $this>
     */
    public function fulfillment(): BelongsTo
    {
        return $this->belongsTo(Fulfillment::class);
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * Phase 8 (D8-10): actor that cancelled the shipment. Nullable by design — system/internal
     * cancellations carry no user; never fabricate.
     *
     * @return BelongsTo<User, $this>
     */
    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /**
     * #147: explicit reconciliation boundary for external carrier booking.
     */
    public const EXTERNAL_BOOKING_NONE = null;

    public const EXTERNAL_BOOKING_PENDING = 'pending';

    public const EXTERNAL_BOOKING_CONFIRMED = 'confirmed';

    public const EXTERNAL_BOOKING_UNKNOWN = 'unknown';

    public const EXTERNAL_BOOKING_RECONCILED = 'reconciled';

    public const EXTERNAL_BOOKING_FAILED = 'failed';

    /**
     * Phase 8 (D8-1): terminal states whose rows are retained as history and no longer count as the
     * fulfillment's active shipment. Mirrors the active_fulfillment_id generated-column definition in the
     * migration — the two lists MUST stay identical.
     */
    public const TERMINAL_STATUSES = ['cancelled', 'delivered', 'returned'];

    public function isActive(): bool
    {
        return ! in_array($this->status, self::TERMINAL_STATUSES, true);
    }

    public function hasUnknownExternalBooking(): bool
    {
        return $this->external_booking_state === self::EXTERNAL_BOOKING_UNKNOWN;
    }

    public function requiresExternalBookingReconciliation(): bool
    {
        return $this->hasUnknownExternalBooking();
    }

    public function canTransitionTo(string $target): bool
    {
        return in_array($target, self::allowedTransitions($this->status), true);
    }

    /**
     * Phase 8 (P8-2 / F8-9): SINGLE authoritative shipment DAG. Unknown statuses transition nowhere — the
     * old `default => ['cancelled']` silently blessed unknown states into cancellation and is removed.
     *
     * @return array<int, string>
     */
    public static function allowedTransitions(string $from): array
    {
        return match ($from) {
            'pending' => ['label_created', 'cancelled'],
            'label_created' => ['picked_up', 'cancelled'],
            'picked_up' => ['in_transit', 'cancelled'],
            'in_transit' => ['out_for_delivery', 'delayed'],
            'out_for_delivery' => ['delivered', 'failed_delivery'],
            'delivered' => [],
            'failed_delivery' => ['out_for_delivery', 'returned'],
            'returned' => [],
            'delayed' => ['in_transit', 'out_for_delivery'],
            'cancelled' => [],
            default => [],
        };
    }
}
