<?php

declare(strict_types=1);

namespace Modules\Order\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Users\Models\User;

/**
 * Immutable order status audit row — parity port of the legacy App\Models\OrderStatusHistory.
 *
 * Updates and deletes are refused at the model layer: the table is an append-only trail.
 *
 * @property int $id
 * @property int $order_id
 * @property string|null $old_status
 * @property string $new_status
 * @property string|null $old_payment_status
 * @property string|null $new_payment_status
 * @property string|null $old_fulfillment_status
 * @property string|null $new_fulfillment_status
 * @property int|null $changed_by
 * @property string $changed_by_type
 * @property string|null $notes
 * @property array<string, mixed>|null $metadata
 * @property Carbon $changed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Order $order
 * @property-read User|null $changedBy
 */
class OrderStatusHistory extends Model
{
    protected $table = 'order_status_history';

    /** @var list<string> */
    protected $fillable = [
        'order_id',
        'old_status',
        'new_status',
        'old_payment_status',
        'new_payment_status',
        'old_fulfillment_status',
        'new_fulfillment_status',
        'changed_by',
        'changed_by_type',
        'notes',
        'metadata',
        'changed_at',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'metadata' => 'array',
        'changed_at' => 'datetime',
    ];

    protected static function boot(): void
    {
        parent::boot();

        static::updating(fn (): bool => false);
        static::deleting(fn (): bool => false);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }

    public function isSystemChange(): bool
    {
        return $this->changed_by_type === 'system';
    }

    public function isUserChange(): bool
    {
        return in_array($this->changed_by_type, ['user', 'admin'], true);
    }

    public function getStatusChangeDescription(): string
    {
        if ($this->old_status === null) {
            return "Order created with status: {$this->new_status}";
        }

        return "Status changed from {$this->old_status} to {$this->new_status}";
    }
}
