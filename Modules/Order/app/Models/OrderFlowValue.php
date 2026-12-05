<?php

declare(strict_types=1);

namespace Modules\Order\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Immutable audit snapshot of validated flow-input values per order — parity port of the legacy
 * App\Models\OrderFlow\OrderFlowValue.
 *
 * The definition lives in flow_inputs; the order's business copies live in their owning domains
 * (orders.governorate_id, orders.origin_country_id, ...). This table proves WHAT was submitted and
 * validated under which flow, key and context — never the system of record.
 *
 * @property int $id
 * @property int $order_id
 * @property int $flow_id
 * @property string $input_key
 * @property mixed $value
 * @property string $context
 * @property Carbon|null $validated_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Order $order
 * @property-read OrderFlow $flow
 */
class OrderFlowValue extends Model
{
    protected $table = 'order_flow_values';

    /** @var list<string> */
    protected $fillable = [
        'order_id',
        'flow_id',
        'input_key',
        'value',
        'context',
        'validated_at',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'value' => 'array',
        'validated_at' => 'datetime',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function flow(): BelongsTo
    {
        return $this->belongsTo(OrderFlow::class, 'flow_id');
    }
}
