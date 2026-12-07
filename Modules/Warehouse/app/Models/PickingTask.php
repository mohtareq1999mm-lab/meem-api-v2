<?php

namespace Modules\Warehouse\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Users\Models\User;

// Parity port of App\Models\Fulfillment\PickingTask (legacy app/Models/Fulfillment/PickingTask.php lines 1-94).
/**
 * @property int $id
 * @property int|null $batch_id
 * @property int $fulfillment_item_id
 * @property int|null $order_id
 * @property int|null $order_item_id
 * @property int $product_location_id
 * @property float $quantity_to_pick
 * @property float $quantity_picked
 * @property string $status
 * @property int $sequence
 * @property Carbon|null $picked_at
 * @property int|null $claimed_by
 * @property Carbon|null $claimed_at
 * @property Carbon|null $claim_expires_at
 * @property int $op_seq
 * @property array<int,mixed>|null $scan_log
 * @property string|null $notes
 * @property array<string,mixed>|null $metadata
 * @property array<string,mixed>|null $consolidated_info runtime-only, set by BatchPickingService::getNextTask
 */
class PickingTask extends Model
{
    protected $fillable = [
        'batch_id',
        'fulfillment_item_id',
        'product_location_id',
        'order_id',
        'order_item_id',
        'quantity_to_pick',
        'quantity_picked',
        'status',
        'sequence',
        'picked_at',
        'claimed_by',
        'claimed_at',
        'claim_expires_at',
        'op_seq',
        'scan_log',
        'notes',
        'metadata',
    ];

    protected $casts = [
        'quantity_to_pick' => 'decimal:2',
        'quantity_picked' => 'decimal:2',
        'sequence' => 'integer',
        'op_seq' => 'integer',
        'picked_at' => 'datetime',
        'claimed_at' => 'datetime',
        'claim_expires_at' => 'datetime',
        'scan_log' => 'array',
        'metadata' => 'array',
    ];

    /**
     * @return BelongsTo<FulfillmentBatch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(FulfillmentBatch::class, 'batch_id');
    }

    /**
     * @return BelongsTo<FulfillmentItem, $this>
     */
    public function fulfillmentItem(): BelongsTo
    {
        return $this->belongsTo(FulfillmentItem::class);
    }

    /**
     * @return BelongsTo<ProductLocation, $this>
     */
    public function productLocation(): BelongsTo
    {
        return $this->belongsTo(ProductLocation::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function claimedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'claimed_by');
    }

    public function remainingQuantity(): float
    {
        return $this->quantity_to_pick - $this->quantity_picked;
    }

    public function isComplete(): bool
    {
        return $this->quantity_picked >= $this->quantity_to_pick;
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopePicking($query)
    {
        return $query->where('status', 'picking');
    }

    public function scopePicked($query)
    {
        return $query->where('status', 'picked');
    }

    public function scopeBySequence($query)
    {
        return $query->orderBy('sequence', 'asc');
    }
}
