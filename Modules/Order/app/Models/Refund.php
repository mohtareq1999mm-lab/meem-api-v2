<?php

declare(strict_types=1);

namespace Modules\Order\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Refund ledger row — the canonical authority for refunded money on an order.
 *
 * Parity port of the parts of legacy packages/marvel/src/Database/Models/Refund.php that the COD evidence
 * path reads, plus the unified-ledger columns from database/migrations/2026_10_06_100000.
 *
 * Deviations:
 * D1: the shop() relation is not ported — shops are excluded from v2 by the owner.
 * D2: refund_policy() / refund_reason() relations are not ported — their models land with the refunds
 *     ticket; the ids are carried as plain columns.
 * D3: the legacy $dispatchesEvents (RefundRequested / RefundUpdate) are not ported — those events belong to
 *     the refunds ticket's writers, which do not exist in v2 yet.
 * D4: the legacy customer() relation keys on customer_id, a column the legacy table does not have; v2 keys
 *     the owner on the real user_id column instead.
 * D5: the three status values move from RefundService constants onto the model (see D6 of
 *     OrderPaidAmountService) because the v2 RefundService lands on a later ticket.
 *
 * @property int $id
 * @property int|null $refund_policy_id
 * @property float $amount
 * @property string|null $currency
 * @property string $title
 * @property string|null $description
 * @property string $status
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 * @property string|null $decision_note
 * @property int|null $order_id
 * @property int|null $user_id
 * @property int|null $refund_reason_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Order|null $order
 */
class Refund extends Model
{
    use SoftDeletes;

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    protected $table = 'refunds';

    /** @var list<string> */
    protected $fillable = [
        'refund_policy_id',
        'amount',
        'currency',
        'title',
        'description',
        'status',
        'decided_by',
        'decided_at',
        'decision_note',
        'order_id',
        'user_id',
        'refund_reason_id',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'amount' => 'float',
        'decided_at' => 'datetime',
    ];

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }
}
