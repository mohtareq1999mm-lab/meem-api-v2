<?php

namespace Modules\Warehouse\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Modules\Users\Models\User;

// Parity port of App\Models\Fulfillment\FulfillmentBatch (legacy app/Models/Fulfillment/FulfillmentBatch.php lines 1-93).
/**
 * @property int $id
 * @property int $warehouse_id
 * @property string $batch_number
 * @property string|null $idempotency_key
 * @property string $status
 * @property string $type
 * @property int|null $assigned_to
 * @property Carbon|null $started_at
 * @property Carbon|null $completed_at
 * @property Carbon|null $cancelled_at
 * @property int $total_items
 * @property int $picked_items
 * @property string|null $notes
 * @property array<string,mixed>|null $metadata
 */
class FulfillmentBatch extends Model
{
    protected $fillable = [
        'warehouse_id',
        'batch_number',
        'idempotency_key',
        'status',
        'type',
        'assigned_to',
        'started_at',
        'completed_at',
        'cancelled_at',
        'total_items',
        'picked_items',
        'notes',
        'metadata',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'total_items' => 'integer',
        'picked_items' => 'integer',
        'metadata' => 'array',
    ];

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /**
     * @return HasMany<PickingTask, $this>
     */
    public function pickingTasks(): HasMany
    {
        return $this->hasMany(PickingTask::class, 'batch_id');
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopeAssigned($query)
    {
        return $query->where('status', 'assigned');
    }

    public function scopePicking($query)
    {
        return $query->where('status', 'picking');
    }

    public function scopeForWarehouse($query, int $warehouseId)
    {
        return $query->where('warehouse_id', $warehouseId);
    }

    public function scopeAssignedTo($query, int $userId)
    {
        return $query->where('assigned_to', $userId);
    }

    public function isComplete(): bool
    {
        return $this->picked_items >= $this->total_items && $this->total_items > 0;
    }

    public function progressPercentage(): float
    {
        if ($this->total_items === 0) {
            return 0;
        }

        return round(($this->picked_items / $this->total_items) * 100, 2);
    }
}
