<?php

declare(strict_types=1);

namespace Modules\Order\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Ops reconciliation row for a provider payment that could not be applied to a locked order/transaction.
 *
 * Parity port of legacy app/Models/PaymentReconciliationResult.php (all 54 lines) and the legacy
 * database/migrations/2026_07_12_000001 table.
 *
 * @property int $id
 * @property int $transaction_id
 * @property int $order_id
 * @property string $gateway
 * @property string $mismatch_type
 * @property string|null $expected_value
 * @property string|null $actual_value
 * @property string|null $notes
 * @property Carbon|null $resolved_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Transaction $transaction
 * @property-read Order $order
 */
class PaymentReconciliationResult extends Model
{
    protected $table = 'payment_reconciliation_results';

    /** @var list<string> */
    protected $fillable = [
        'transaction_id',
        'order_id',
        'gateway',
        'mismatch_type',
        'expected_value',
        'actual_value',
        'notes',
        'resolved_at',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'resolved_at' => 'datetime',
    ];

    /** @return BelongsTo<Transaction, $this> */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function scopeUnresolved(Builder $query): Builder
    {
        return $query->whereNull('resolved_at');
    }

    public function scopeResolved(Builder $query): Builder
    {
        return $query->whereNotNull('resolved_at');
    }

    public function scopeByType(Builder $query, string $type): Builder
    {
        return $query->where('mismatch_type', $type);
    }
}
