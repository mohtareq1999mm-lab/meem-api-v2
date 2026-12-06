<?php

declare(strict_types=1);

namespace Modules\Order\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Parity port of legacy app/Models/OrderTrackingEvent.php (all lines): the canonical order/shipment timeline.
 *
 * @property int $id
 * @property int $order_id
 * @property int|null $shipment_id
 * @property string $event_type
 * @property mixed $event_timestamp
 * @property string|null $actor_type
 * @property int|null $actor_id
 * @property string|null $actor_name
 * @property string|null $old_status
 * @property string|null $new_status
 * @property array<string, mixed>|null $metadata
 * @property bool $customer_visible
 * @property string $customer_label_key
 * @property string|null $customer_description_key
 * @property string|null $admin_notes
 * @property string $source
 * @property string|null $ip_address
 * @property mixed $created_at
 * @property mixed $updated_at
 * @property-read Order|null $order
 * @property-read Shipment|null $shipment
 */
class OrderTrackingEvent extends Model
{
    protected $table = 'order_tracking_events';

    protected $fillable = [
        'order_id',
        'shipment_id',
        'event_type',
        'event_timestamp',
        'actor_type',
        'actor_id',
        'actor_name',
        'old_status',
        'new_status',
        'metadata',
        'customer_visible',
        'customer_label_key',
        'customer_description_key',
        'admin_notes',
        'source',
        'ip_address',
    ];

    protected $casts = [
        'event_timestamp' => 'datetime',
        'metadata' => 'array',
        'customer_visible' => 'boolean',
    ];

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<Shipment, $this>
     */
    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeCustomerVisible(Builder $query): Builder
    {
        return $query->where('customer_visible', true);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeLatestFirst(Builder $query): Builder
    {
        return $query->orderBy('event_timestamp', 'desc');
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeForOrder(Builder $query, int $orderId): Builder
    {
        return $query->where('order_id', $orderId);
    }
}
