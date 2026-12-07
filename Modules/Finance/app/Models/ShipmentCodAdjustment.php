<?php

namespace Modules\Finance\Models;

use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Order\Models\Order;
use Modules\Users\Models\User;

/**
 * Append-only COD collectible adjustment evidence.
 *
 * @property int $id
 * @property int|null $statement_id
 * @property int $order_id
 * @property string $currency_code
 * @property int $decimal_places
 * @property int $original_collectible_minor
 * @property int $old_collectible_minor
 * @property int $new_collectible_minor
 * @property string $reason
 * @property int $actor_id
 * @property int|null $approved_by
 * @property Carbon|null $approved_at
 * @property string $status
 * @property string $idempotency_key
 * @property array<string, mixed>|null $metadata
 */
class ShipmentCodAdjustment extends Model
{
    protected $table = 'shipment_cod_adjustments';

    protected $fillable = [
        'statement_id',
        'order_id',
        'currency_code',
        'decimal_places',
        'original_collectible_minor',
        'old_collectible_minor',
        'new_collectible_minor',
        'reason',
        'actor_id',
        'approved_by',
        'approved_at',
        'status',
        'idempotency_key',
        'metadata',
    ];

    protected $casts = [
        'decimal_places' => 'integer',
        'original_collectible_minor' => 'integer',
        'old_collectible_minor' => 'integer',
        'new_collectible_minor' => 'integer',
        'approved_at' => 'datetime',
        'metadata' => 'array',
    ];

    protected static function booted(): void
    {
        static::updating(function (self $adjustment): void {
            $originalStatus = (string) $adjustment->getOriginal('status');
            $newStatus = (string) $adjustment->status;
            $allowedApproval = $originalStatus === 'pending_approval'
                && $newStatus === 'approved'
                && $adjustment->isDirty(['status', 'approved_by', 'approved_at'])
                && count($adjustment->getDirty()) === count(array_intersect(array_keys($adjustment->getDirty()), ['status', 'approved_by', 'approved_at']));

            if (! $allowedApproval) {
                throw new DomainException('Shipment COD adjustments are append-only.');
            }
        });

        static::deleting(function (): void {
            throw new DomainException('Shipment COD adjustments are append-only.');
        });
    }

    /**
     * @return BelongsTo<CodSettlementStatement, $this>
     */
    public function statement(): BelongsTo
    {
        return $this->belongsTo(CodSettlementStatement::class, 'statement_id');
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
