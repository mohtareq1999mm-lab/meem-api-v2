<?php

namespace Modules\Marketing\Models;

use App\Enums\CouponClaimStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Users\Models\User;

/**
 * @property int $id
 * @property int $coupon_id
 * @property int $user_id
 * @property CouponClaimStatus $status
 * @property Carbon|null $claimed_at
 * @property Carbon|null $expires_at
 * @property Carbon|null $redeemed_at
 * @property array<string, mixed>|null $eligibility_snapshot
 */
// Parity port of Marvel\Database\Models\CouponClaim
// (legacy packages/marvel/src/Database/Models/CouponClaim.php, all lines).
class CouponClaim extends Model
{
    protected $table = 'coupon_claims';

    protected $fillable = [
        'coupon_id',
        'user_id',
        'status',
        'claimed_at',
        'expires_at',
        'redeemed_at',
        'eligibility_snapshot',
    ];

    protected $casts = [
        'status' => CouponClaimStatus::class,
        'claimed_at' => 'datetime',
        'expires_at' => 'datetime',
        'redeemed_at' => 'datetime',
        'eligibility_snapshot' => 'array',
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
}
