<?php

namespace Modules\Marketing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

// Parity port of Marvel\Database\Models\CouponAssignmentUsage
// (legacy packages/marvel/src/Database/Models/CouponAssignmentUsage.php, all lines).
// The order() relation waits for the orders module (B8).
class CouponAssignmentUsage extends Model
{
    protected $table = 'coupon_assignment_usages';

    protected $fillable = [
        'coupon_assignment_id',
        'order_id',
        'used_at',
    ];

    protected $casts = [
        'used_at' => 'datetime',
    ];

    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (CouponAssignmentUsage $usage) {
            if (empty($usage->order_id)) {
                throw new InvalidArgumentException('order_id is required for coupon assignment usage');
            }
        });

        static::updating(function (CouponAssignmentUsage $usage) {
            if (empty($usage->order_id)) {
                throw new InvalidArgumentException('order_id is required for coupon assignment usage');
            }
        });
    }

    /**
     * @return BelongsTo<CouponAssignment, $this>
     */
    public function couponAssignment(): BelongsTo
    {
        return $this->belongsTo(CouponAssignment::class, 'coupon_assignment_id');
    }

    /**
     * @return BelongsTo<CouponAssignment, $this>
     */
    public function assignment(): BelongsTo
    {
        return $this->belongsTo(CouponAssignment::class, 'coupon_assignment_id');
    }
}
