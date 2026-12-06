<?php

declare(strict_types=1);

namespace Modules\Invoice\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Per-series, per-year invoice counter — parity port of legacy app/Models/InvoiceSequence.php.
 *
 * @property string $series
 * @property int $sequence_year
 * @property int $last_sequence
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class InvoiceSequence extends Model
{
    protected $table = 'invoice_sequences';

    protected $primaryKey = 'series';

    public $incrementing = false;

    protected $keyType = 'string';

    /** @var list<string> */
    protected $fillable = [
        'series',
        'sequence_year',
        'last_sequence',
    ];
}
