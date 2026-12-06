<?php

declare(strict_types=1);

namespace Modules\Invoice\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Modules\Order\Models\Transaction;
use Modules\Users\Models\User;

/**
 * Parity port of legacy app/Models/CreditNote.php (all lines).
 *
 * A credit note is the paper trail for money going back to the customer: a refund against a transaction, or a
 * cancellation of the invoice it belongs to. The number comes from the shared invoice sequence with the `CN`
 * series, so credit notes never collide with invoice numbers.
 *
 * @property int $id
 * @property string $uuid
 * @property int $invoice_id
 * @property string $credit_note_number
 * @property string $credit_note_series
 * @property int $sequence_number
 * @property int $sequence_year
 * @property string $reason
 * @property string $type
 * @property float $amount
 * @property string $currency
 * @property int|null $refund_transaction_id
 * @property int|null $created_by
 * @property array<int, mixed>|null $line_items
 * @property string|null $notes
 * @property Carbon|null $issued_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Invoice $invoice
 * @property-read Transaction|null $refundTransaction
 * @property-read User|null $createdBy
 */
class CreditNote extends Model
{
    protected $table = 'credit_notes';

    /** @var list<string> */
    protected $fillable = [
        'uuid',
        'invoice_id',
        'credit_note_number',
        'credit_note_series',
        'sequence_number',
        'sequence_year',
        'reason',
        'type',
        'amount',
        'currency',
        'refund_transaction_id',
        'created_by',
        'line_items',
        'notes',
        'issued_at',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'line_items' => 'array',
        'issued_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $note): void {
            if (empty($note->uuid)) {
                $note->uuid = (string) Str::orderedUuid();
            }
        });
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /** @return BelongsTo<Transaction, $this> */
    public function refundTransaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class, 'refund_transaction_id');
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
