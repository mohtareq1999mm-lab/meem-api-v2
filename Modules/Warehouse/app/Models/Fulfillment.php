<?php

namespace Modules\Warehouse\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Modules\Order\Models\Order;
use Modules\Order\Models\Shipment;
use Modules\Users\Models\User;

// Parity port of App\Models\Fulfillment\Fulfillment (legacy app/Models/Fulfillment/Fulfillment.php lines 1-173).
/**
 * @property int $id
 * @property int $order_id
 * @property int $warehouse_id
 * @property int|null $warehouse_workflow_version_id
 * @property string|null $warehouse_code
 * @property string|null $warehouse_name
 * @property string $fulfillment_number
 * @property string|null $idempotency_key
 * @property string $status
 * @property string $priority
 * @property int|null $assigned_to
 * @property Carbon|null $picking_started_at
 * @property Carbon|null $picking_completed_at
 * @property Carbon|null $packing_started_at
 * @property Carbon|null $packing_completed_at
 * @property Carbon|null $ready_to_ship_at
 * @property Carbon|null $shipped_at
 * @property Carbon|null $delivered_at
 * @property Carbon|null $cancelled_at
 * @property int|null $cancelled_by
 * @property string|null $cancel_source
 * @property string|null $notes
 * @property array<string,mixed>|null $metadata
 */
class Fulfillment extends Model
{
    protected $fillable = [
        'order_id',
        'warehouse_id',
        'warehouse_workflow_version_id',
        'warehouse_code',
        'warehouse_name',
        'fulfillment_number',
        'idempotency_key',
        'status',
        'priority',
        'assigned_to',
        'picking_started_at',
        'picking_completed_at',
        'packing_started_at',
        'packing_completed_at',
        'ready_to_ship_at',
        'shipped_at',
        'delivered_at',
        'cancelled_at',
        'cancelled_by',
        'cancel_source',
        'notes',
        'metadata',
    ];

    protected $casts = [
        'picking_started_at' => 'datetime',
        'picking_completed_at' => 'datetime',
        'packing_started_at' => 'datetime',
        'packing_completed_at' => 'datetime',
        'ready_to_ship_at' => 'datetime',
        'shipped_at' => 'datetime',
        'delivered_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'metadata' => 'array',
    ];

    protected static function booted(): void
    {
        // Write-once warehouse snapshot: history must survive renames.
        static::updating(function (Fulfillment $fulfillment) {
            foreach (['warehouse_code', 'warehouse_name'] as $snapshot) {
                if ($fulfillment->isDirty($snapshot) && $fulfillment->getOriginal($snapshot) !== null) {
                    $fulfillment->{$snapshot} = $fulfillment->getOriginal($snapshot);
                }
            }

            // Q-04: workflow version pinned at creation, never rewritten.
            // Write-once (including NULL legacy): any post-creation change
            // is reverted to preserve in-progress work under its version.
            if ($fulfillment->isDirty('warehouse_workflow_version_id') && ! $fulfillment->wasRecentlyCreated) {
                $fulfillment->warehouse_workflow_version_id = $fulfillment->getOriginal('warehouse_workflow_version_id');
            }
        });
    }

    public function workflowVersion(): BelongsTo
    {
        return $this->belongsTo(WarehouseWorkflowVersion::class, 'warehouse_workflow_version_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /**
     * Phase 7 (D7-2): actor that cancelled the fulfillment. Nullable by
     * design - internal/system cancellations carry no user; never fabricate.
     */
    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(FulfillmentItem::class);
    }

    public function packingTasks(): HasMany
    {
        return $this->hasMany(PackingTask::class);
    }

    public function shipments(): HasMany
    {
        return $this->hasMany(Shipment::class, 'fulfillment_id');
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopePicking($query)
    {
        return $query->where('status', 'picking');
    }

    public function scopePacking($query)
    {
        return $query->where('status', 'packing');
    }

    public function scopeByPriority($query)
    {
        // Phase 16: portable priority ordering (FIELD() is MySQL-only).
        return $query->orderByRaw(
            "CASE priority WHEN 'high' THEN 0 WHEN 'normal' THEN 1 WHEN 'low' THEN 2 ELSE 3 END"
        );
    }

    public function scopeForWarehouse($query, int $warehouseId)
    {
        return $query->where('warehouse_id', $warehouseId);
    }

    public function scopeAssignedTo($query, int $userId)
    {
        return $query->where('assigned_to', $userId);
    }

    /**
     * Phase 6: authoritative fulfillment DAG (model-owned, Shipment pattern).
     * Locked states: pending -> picking -> picked -> packing -> ready_to_ship
     * -> shipped -> delivered, with supervised exits to cancelled.
     * Fulfillment-level `packed` was a ghost state (task-level only) and is
     * intentionally absent: packing completion keeps `packing` until verified.
     */
    public static function allowedTransitions(string $from): array
    {
        return match ($from) {
            'pending' => ['picking', 'cancelled'],
            'picking' => ['picked', 'packing', 'cancelled'],
            'picked' => ['packing', 'cancelled'],
            'packing' => ['ready_to_ship', 'cancelled'],
            'ready_to_ship' => ['shipped', 'cancelled'],
            'shipped' => ['delivered'],
            'delivered' => [],
            'cancelled' => [],
            default => [],
        };
    }

    public function canTransitionTo(string $target): bool
    {
        return in_array($target, self::allowedTransitions($this->status ?? 'pending'), true);
    }
}
