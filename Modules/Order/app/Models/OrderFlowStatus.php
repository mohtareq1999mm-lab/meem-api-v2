<?php

namespace Modules\Order\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Parity port of the legacy order_flow_statuses membership model
 * (legacy app/Models/OrderFlow/OrderFlowStatus.php).
 *
 * @property int $id
 * @property int $flow_id
 * @property int $status_id
 * @property int $sort_order
 */
class OrderFlowStatus extends Model
{
    protected $table = 'order_flow_statuses';

    protected $fillable = ['flow_id', 'status_id', 'sort_order'];

    protected $casts = ['sort_order' => 'integer'];

    /**
     * @return BelongsTo<OrderFlow, $this>
     */
    public function flow(): BelongsTo
    {
        return $this->belongsTo(OrderFlow::class, 'flow_id');
    }

    /**
     * @return BelongsTo<OrderStatus, $this>
     */
    public function status(): BelongsTo
    {
        return $this->belongsTo(OrderStatus::class, 'status_id');
    }
}
