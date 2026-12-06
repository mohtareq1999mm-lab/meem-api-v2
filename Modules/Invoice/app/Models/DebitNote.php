<?php

declare(strict_types=1);

namespace Modules\Invoice\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Modules\Users\Models\User;

/**
 * Parity port of legacy app/Models/DebitNote.php (all lines).
 *
 * A debit note records money owed on top of an issued invoice (an upward correction). Its number comes from the
 * shared invoice sequence with the `DN` series.
 *
 * @property int $id
 * @property string $uuid
 * @property int $invoice_id
 * @property string $debit_note_number
 * @property string $debit_note_series
 * @property int $sequence_number
 * @property int $sequence_year
 * @property string $reason
 * @property string $type
 * @property float $amount
 * @property string $currency
 * @property int|null $created_by
 * @property array<int, mixed>|null $line_items
 * @property string|null $notes
 * @property Carbon|null $issued_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Invoice $invoice
 * @property-read User|null $createdBy
 */
class DebitNote extends Model
{
    protected $table = 'debit_notes';

    /** @var list<string> */
    protected $fillable = [
        'uuid',
        'invoice_id',
        'debit_note_number',
        'debit_note_series',
        'sequence_number',
        'sequence_year',
        'reason',
        'type',
        'amount',
        'currency',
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

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
