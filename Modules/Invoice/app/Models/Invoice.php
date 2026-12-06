<?php

declare(strict_types=1);

namespace Modules\Invoice\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Modules\Invoice\Enums\InvoiceStatus;
use Modules\Order\Models\Order;
use Modules\Order\Models\Transaction;
use Modules\Users\Models\User;
use RuntimeException;

/**
 * Invoice — parity port of legacy app/Models/Invoice.php (all lines).
 *
 * The row is an immutable financial document: `data` holds the validated snapshot, `snapshot_hash` its
 * canonical hash and `verification_hash` the keyed hash the public verification endpoint checks. Status
 * changes are gated by InvoiceStatus::canTransitionTo() at save time.
 *
 * @property int $id
 * @property string $uuid
 * @property int $order_id
 * @property int|null $transaction_id
 * @property int|null $user_id
 * @property int|null $correction_to_id
 * @property string $invoice_number
 * @property string $invoice_series
 * @property int $sequence_number
 * @property int $sequence_year
 * @property float $subtotal
 * @property float $shipping_price
 * @property float $coupon_discount
 * @property float $promotion_discount
 * @property float $total_discount
 * @property float $total
 * @property float $amount_paid
 * @property string $currency
 * @property string|null $payment_method
 * @property string|null $payment_gateway
 * @property string $status
 * @property array<string, mixed> $data
 * @property string|null $snapshot_hash
 * @property string|null $verification_hash
 * @property Carbon|null $pdf_generated_at
 * @property Carbon|null $pdf_regenerated_at
 * @property string|null $pdf_path
 * @property string|null $pdf_checksum
 * @property int $generation_attempts
 * @property string|null $last_generation_error
 * @property bool $is_correction
 * @property string|null $correction_reason
 * @property Carbon|null $corrected_at
 * @property Carbon|null $cancelled_at
 * @property string|null $cancellation_reason
 * @property Carbon|null $generated_at
 * @property string|null $generated_by
 * @property Carbon|null $verified_at
 * @property Carbon|null $downloaded_at
 * @property Carbon|null $printed_at
 * @property Carbon|null $archived_at
 * @property Carbon|null $last_verified_at
 * @property int $verify_count
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Order $order
 * @property-read Transaction|null $transaction
 * @property-read User|null $user
 * @property-read Invoice|null $correctionTo
 * @property-read Collection<int, Invoice> $corrections
 * @property-read Collection<int, InvoiceTimeline> $timeline
 * @property-read Collection<int, CreditNote> $creditNotes
 * @property-read Collection<int, DebitNote> $debitNotes
 */
class Invoice extends Model
{
    protected $table = 'invoices';

    /** @var list<string> */
    protected $fillable = [
        'uuid',
        'order_id',
        'transaction_id',
        'user_id',
        'correction_to_id',
        'invoice_number',
        'invoice_series',
        'sequence_number',
        'sequence_year',
        'subtotal',
        'shipping_price',
        'coupon_discount',
        'promotion_discount',
        'total_discount',
        'total',
        'amount_paid',
        'currency',
        'payment_method',
        'payment_gateway',
        'status',
        'data',
        'snapshot_hash',
        'verification_hash',
        'pdf_generated_at',
        'pdf_regenerated_at',
        'pdf_path',
        'pdf_checksum',
        'generation_attempts',
        'last_generation_error',
        'is_correction',
        'correction_reason',
        'corrected_at',
        'cancelled_at',
        'cancellation_reason',
        'generated_at',
        'generated_by',
        'verified_at',
        'downloaded_at',
        'printed_at',
        'archived_at',
        'last_verified_at',
        'verify_count',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'data' => 'array',
        'is_correction' => 'boolean',
        'generation_attempts' => 'integer',
        'generated_at' => 'datetime',
        'pdf_generated_at' => 'datetime',
        'pdf_regenerated_at' => 'datetime',
        'corrected_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'verified_at' => 'datetime',
        'downloaded_at' => 'datetime',
        'printed_at' => 'datetime',
        'archived_at' => 'datetime',
        'last_verified_at' => 'datetime',
        'verify_count' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $invoice): void {
            if (empty($invoice->uuid)) {
                $invoice->uuid = (string) Str::orderedUuid();
            }
        });

        static::saving(function (self $invoice): void {
            if (! $invoice->exists || ! $invoice->isDirty('status')) {
                return;
            }

            $originalStatus = (string) $invoice->getOriginal('status');
            $newStatus = (string) $invoice->status;

            $from = InvoiceStatus::tryFrom($originalStatus);
            $to = InvoiceStatus::tryFrom($newStatus);

            if ($from && $to && ! $from->canTransitionTo($to)) {
                throw new RuntimeException(
                    "Invalid invoice status transition: {$originalStatus} → {$newStatus}"
                );
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<Transaction, $this>
     */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function correctionTo(): BelongsTo
    {
        return $this->belongsTo(self::class, 'correction_to_id');
    }

    /**
     * @return HasMany<Invoice, $this>
     */
    public function corrections(): HasMany
    {
        return $this->hasMany(self::class, 'correction_to_id');
    }

    /**
     * @return HasMany<InvoiceTimeline, $this>
     */
    public function timeline(): HasMany
    {
        return $this->hasMany(InvoiceTimeline::class);
    }

    /**
     * @return HasMany<CreditNote, $this>
     */
    public function creditNotes(): HasMany
    {
        return $this->hasMany(CreditNote::class);
    }

    /**
     * @return HasMany<DebitNote, $this>
     */
    public function debitNotes(): HasMany
    {
        return $this->hasMany(DebitNote::class);
    }

    public function isStatusTransitionAllowed(string $from, string $to): bool
    {
        $fromEnum = InvoiceStatus::tryFrom($from);
        $toEnum = InvoiceStatus::tryFrom($to);

        if (! $fromEnum || ! $toEnum) {
            return false;
        }

        return $fromEnum->canTransitionTo($toEnum);
    }
}
