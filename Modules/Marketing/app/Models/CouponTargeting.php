<?php

namespace Modules\Marketing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $coupon_id
 * @property string $mode
 * @property bool $require_claim
 * @property int|null $max_claims
 * @property int|null $claim_ttl_hours
 * @property array<string, mixed>|null $rule_tree
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
// Parity port of Marvel\Database\Models\CouponTargeting
// (legacy packages/marvel/src/Database/Models/CouponTargeting.php, all lines).
class CouponTargeting extends Model
{
    protected $table = 'coupon_targetings';

    protected $fillable = [
        'coupon_id',
        'mode',
        'require_claim',
        'max_claims',
        'claim_ttl_hours',
        'rule_tree',
    ];

    protected $casts = [
        'require_claim' => 'boolean',
        'max_claims' => 'integer',
        'claim_ttl_hours' => 'integer',
        'rule_tree' => 'array',
    ];

    /**
     * @return BelongsTo<Coupon, $this>
     */
    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }
}
