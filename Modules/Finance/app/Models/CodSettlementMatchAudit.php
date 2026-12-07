<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Users\Models\User;

/**
 * #156: append-only financial evidence. Statements and lines cannot be
 * deleted while an audit references them; actor deletion nulls the FK but
 * the actor name snapshot remains.
 *
 * @property int $id
 * @property int $statement_id
 * @property int $line_id
 * @property int|null $actor_id
 * @property string|null $actor_name
 * @property string|null $statement_key
 * @property string|null $line_key
 * @property int|null $order_id
 * @property int|null $previous_order_id
 * @property string|null $previous_match_status
 * @property string|null $previous_match_method
 * @property string $new_match_status
 * @property string $match_method
 * @property string $reason
 * @property array<string, mixed>|null $metadata
 */
class CodSettlementMatchAudit extends Model
{
    protected $table = 'cod_settlement_match_audits';

    protected $fillable = [
        'statement_id', 'line_id', 'actor_id', 'actor_name', 'statement_key', 'line_key',
        'order_id', 'previous_order_id', 'previous_match_status', 'previous_match_method',
        'new_match_status', 'match_method', 'reason', 'metadata',
        'awb', 'provider_shipment_id', 'order_number', 'provider_code', 'mode',
        'account_code', 'period_start', 'period_end',
    ];

    protected $casts = ['metadata' => 'array'];

    /**
     * @return BelongsTo<CodSettlementStatement, $this>
     */
    public function statement(): BelongsTo
    {
        return $this->belongsTo(CodSettlementStatement::class, 'statement_id');
    }

    /**
     * @return BelongsTo<CodSettlementLine, $this>
     */
    public function line(): BelongsTo
    {
        return $this->belongsTo(CodSettlementLine::class, 'line_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
