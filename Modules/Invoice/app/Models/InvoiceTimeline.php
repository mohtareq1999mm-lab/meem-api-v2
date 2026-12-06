<?php

declare(strict_types=1);

namespace Modules\Invoice\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * Append-only invoice event trail — parity port of legacy app/Models/InvoiceTimeline.php.
 *
 * @property int $id
 * @property int $invoice_id
 * @property string $event
 * @property string|null $old_status
 * @property string|null $new_status
 * @property string|null $actor_type
 * @property int|null $actor_id
 * @property array<string, mixed>|null $metadata
 * @property string|null $ip_address
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Invoice $invoice
 */
class InvoiceTimeline extends Model
{
    protected $table = 'invoice_timeline';

    /** @var list<string> */
    protected $fillable = [
        'invoice_id',
        'event',
        'old_status',
        'new_status',
        'actor_type',
        'actor_id',
        'metadata',
        'ip_address',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'metadata' => 'array',
    ];

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function actor(): MorphTo
    {
        return $this->morphTo();
    }
}
