<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Modules\Users\Models\User;

/**
 * #135/#156: financial evidence header. Writes are limited to the audited
 * manual-match and close workflows in CodSettlementService.
 *
 * No observers, events, or lifecycle hooks are intentionally registered.
 *
 * @property int $id
 * @property string $statement_key
 * @property string|null $file_hash
 * @property string|null $statement_type
 * @property int|null $supersedes_statement_id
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
 * @property array<string, mixed>|null $metadata
 * @property string|null $status
 * @property string|null $acceptance_status
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property string|null $review_reason
 * @property Carbon|null $superseded_at
 * @property int|null $closed_by
 * @property Carbon|null $closed_at
 * @property string|null $close_reason
 * @property-read Collection<int, CodSettlementLine> $lines
 */
class CodSettlementStatement extends Model
{
    protected $table = 'cod_settlement_statements';

    protected $fillable = [
        'statement_key',
        'file_hash',
        'statement_type',
        'supersedes_statement_id',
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
        'metadata',
        'status',
        'acceptance_status',
        'reviewed_by',
        'reviewed_at',
        'review_reason',
        'superseded_at',
        'closed_by',
        'closed_at',
        'close_reason',
    ];

    protected $casts = [
        'period_start' => 'date',
        'period_end' => 'date',
        'decimal_places' => 'integer',
        'expected_minor' => 'integer',
        'received_minor' => 'integer',
        'variance_minor' => 'integer',
        'metadata' => 'array',
        'reviewed_at' => 'datetime',
        'superseded_at' => 'datetime',
        'closed_at' => 'datetime',
    ];

    /**
     * @return HasMany<CodSettlementLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(CodSettlementLine::class, 'statement_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /**
     * @return HasMany<CodSettlementMatchAudit, $this>
     */
    public function matchAudits(): HasMany
    {
        return $this->hasMany(CodSettlementMatchAudit::class, 'statement_id');
    }
}
