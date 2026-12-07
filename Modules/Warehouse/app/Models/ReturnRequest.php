<?php

namespace Modules\Warehouse\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Modules\Order\Models\Order;
use Modules\Order\Models\Shipment;
use Modules\Users\Models\User;

// Parity port of App\Models\Fulfillment\ReturnRequest (legacy app/Models/Fulfillment/ReturnRequest.php lines 1-161).
/**
 * @property int $id
 * @property string $return_number
 * @property int $order_id
 * @property int|null $fulfillment_id
 * @property int|null $shipment_id
 * @property int $warehouse_id
 * @property int $customer_id
 * @property string $status
 * @property string|null $reason
 * @property string|null $customer_notes
 * @property string|null $admin_notes
 * @property int|null $requested_by
 * @property int|null $approved_by
 * @property int|null $inspected_by
 * @property Carbon|null $requested_at
 * @property Carbon|null $approved_at
 * @property Carbon|null $rejected_at
 * @property Carbon|null $received_at
 * @property Carbon|null $inspected_at
 * @property Carbon|null $restocked_at
 * @property Carbon|null $completed_at
 * @property array<int,mixed>|null $images
 * @property array<string,mixed>|null $metadata
 * @property array<string,mixed>|null $provider_return_metadata
 */
class ReturnRequest extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'return_number',
        'order_id',
        'fulfillment_id',
        'shipment_id',
        'warehouse_id',
        'customer_id',
        'status',
        'reason',
        'customer_notes',
        'admin_notes',
        'requested_by',
        'approved_by',
        'inspected_by',
        'requested_at',
        'approved_at',
        'rejected_at',
        'received_at',
        'inspected_at',
        'restocked_at',
        'completed_at',
        'images',
        'metadata',
        'provider_return_metadata',
    ];

    protected $casts = [
        'requested_at' => 'datetime',
        'approved_at' => 'datetime',
        'rejected_at' => 'datetime',
        'received_at' => 'datetime',
        'inspected_at' => 'datetime',
        'restocked_at' => 'datetime',
        'completed_at' => 'datetime',
        'images' => 'array',
        'metadata' => 'array',
        'provider_return_metadata' => 'array',
    ];

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<Fulfillment, $this>
     */
    public function fulfillment(): BelongsTo
    {
        return $this->belongsTo(Fulfillment::class);
    }

    /**
     * @return BelongsTo<Shipment, $this>
     */
    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function inspectedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inspected_by');
    }

    /**
     * @return HasMany<ReturnItem, $this>
     */
    public function returnItems(): HasMany
    {
        return $this->hasMany(ReturnItem::class);
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopeApproved($query)
    {
        return $query->where('status', 'approved');
    }

    public function scopeReceived($query)
    {
        return $query->where('status', 'received');
    }

    public function scopeInspecting($query)
    {
        return $query->where('status', 'inspecting');
    }

    public function scopeRestocked($query)
    {
        return $query->where('status', 'restocked');
    }

    public function scopeCompleted($query)
    {
        return $query->where('status', 'completed');
    }

    public function scopeForWarehouse($query, int $warehouseId)
    {
        return $query->where('warehouse_id', $warehouseId);
    }

    public function isComplete(): bool
    {
        return in_array($this->status, ['completed', 'cancelled']);
    }

    public function canBeApproved(): bool
    {
        return $this->status === 'pending';
    }

    public function canBeReceived(): bool
    {
        return $this->status === 'approved';
    }

    public function canBeInspected(): bool
    {
        return $this->status === 'received';
    }

    public function canBeRestocked(): bool
    {
        return $this->status === 'inspecting';
    }
}
