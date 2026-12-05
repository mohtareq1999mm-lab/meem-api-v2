<?php

namespace Modules\Marketing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Modules\Users\Models\User;

/**
 * @property int $id
 * @property int $coupon_id
 * @property int $user_id
 * @property int $max_uses
 * @property int $used
 * @property Carbon|null $assigned_at
 * @property Carbon|null $expires_at
 */
// Parity port of Marvel\Database\Models\CouponAssignment
// (legacy packages/marvel/src/Database/Models/CouponAssignment.php, all lines).
class CouponAssignment extends Model
{
    protected $table = 'coupon_assignments';

    protected $fillable = [
        'coupon_id',
        'user_id',
        'max_uses',
        'used',
        'assigned_at',
        'expires_at',
    ];

    protected $casts = [
        'max_uses' => 'integer',
        'used' => 'integer',
        'assigned_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<Coupon, $this>
     */
    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<CouponAssignmentUsage, $this>
     */
    public function usages(): HasMany
    {
        return $this->hasMany(CouponAssignmentUsage::class, 'coupon_assignment_id');
    }
}
