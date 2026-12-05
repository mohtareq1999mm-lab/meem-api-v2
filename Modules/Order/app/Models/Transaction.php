<?php

declare(strict_types=1);

namespace Modules\Order\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Payment transaction row — parity port of the legacy Marvel\Database\Models\Transaction.
 *
 * The row shape is ported with the orders foundation; every writer (payment gateway flows,
 * COD/cashier mark-paid) belongs to the payment tickets.
 *
 * @property int $id
 * @property string|null $uuid
 * @property int|null $invoice_id
 * @property int|null $user_id
 * @property string $payment_method
 * @property string $status
 * @property float|null $amount
 * @property string $currency
 * @property string|null $gateway_transaction_id
 * @property array<string, mixed>|null $gateway_response
 * @property string|null $error_message
 * @property string|null $qr_code_url
 * @property Carbon|null $paid_at
 * @property int $order_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Order $order
 */
class Transaction extends Model
{
    protected $table = 'transactions';

    /** @var list<string> */
    protected $fillable = [
        'order_id',
        'invoice_id',
        'payment_method',
        'user_id',
        'uuid',
        'status',
        'amount',
        'currency',
        'gateway_transaction_id',
        'gateway_response',
        'error_message',
        'qr_code_url',
        'paid_at',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'gateway_response' => 'array',
        'paid_at' => 'datetime',
        'amount' => 'float',
    ];

    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (self $transaction): void {
            if (! $transaction->uuid) {
                $transaction->uuid = (string) Str::uuid();
            }
        });
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', 'pending');
    }
}
