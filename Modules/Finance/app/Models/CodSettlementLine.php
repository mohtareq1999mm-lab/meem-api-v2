<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Users\Models\User;

/**
 * #135/#156: per-order financial evidence line. Mutations belong to
 * CodSettlementService only and always append a match audit.
 *
 * @property int $id
 * @property int $statement_id
 * @property string $line_key
 * @property int|null $order_id
 * @property string $provider_code
 * @property string $mode
 * @property string $account_code
 * @property Carbon|null $period_start
 * @property Carbon|null $period_end
 * @property string $currency_code
 * @property int $decimal_places
 * @property int $expected_minor
 * @property int $received_minor
 * @property int $variance_minor
 * @property string|null $match_status
 * @property string|null $match_method
 * @property string|null $awb
 * @property string|null $provider_shipment_id
 * @property string|null $order_number
 * @property int|null $matched_by
 * @property Carbon|null $matched_at
 * @property string|null $match_reason
 * @property-read CodSettlementStatement|null $statement
 */
class CodSettlementLine extends Model
{
    protected $table = 'cod_settlement_lines';

    protected $fillable = [
        'statement_id',
        'line_key',
        'order_id',
        'provider_code',
        'mode',
        'account_code',
        'period_start',
        'period_end',
        'currency_code',
        'decimal_places',
        'expected_minor',
        'received_minor',
        'variance_minor',
        'match_status',
        'match_method',
        'awb',
        'provider_shipment_id',
        'order_number',
        'matched_by',
        'matched_at',
        'match_reason',
    ];

    protected $casts = [
        'period_start' => 'date',
        'period_end' => 'date',
        'decimal_places' => 'integer',
        'expected_minor' => 'integer',
        'received_minor' => 'integer',
        'variance_minor' => 'integer',
        'matched_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<CodSettlementStatement, $this>
     */
    public function statement(): BelongsTo
    {
        return $this->belongsTo(CodSettlementStatement::class, 'statement_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function matcher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'matched_by');
    }
}
