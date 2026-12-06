<?php

namespace Modules\Marketing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Users\Models\User;

// Parity port of legacy packages/marvel/src/Database/Models/CustomerMetrics.php (all lines).
/**
 * @property int $id
 * @property int $user_id
 * @property int $completed_orders
 * @property string $total_qualifying_order_value
 * @property \Carbon\Carbon|null $first_order_at
 * @property \Carbon\Carbon|null $last_order_at
 * @property int $coupons_used
 * @property \Carbon\Carbon|null $computed_at
 */
class CustomerMetrics extends Model
{
    protected $table = 'customer_metrics';

    protected $fillable = [
        'user_id',
        'completed_orders',
        'total_qualifying_order_value',
        'first_order_at',
        'last_order_at',
        'coupons_used',
        'computed_at',
    ];

    protected $casts = [
        'completed_orders' => 'integer',
        'total_qualifying_order_value' => 'decimal:2',
        'first_order_at' => 'datetime',
        'last_order_at' => 'datetime',
        'coupons_used' => 'integer',
        'computed_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
