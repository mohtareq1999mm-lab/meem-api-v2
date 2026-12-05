<?php

namespace Modules\Order\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Spatie\Translatable\HasTranslations;

/**
 * Parity port of legacy app/Models/OrderFlow/OrderStatus.php (all lines).
 *
 * @property int $id
 * @property string $code
 * @property array<string, string>|string $name
 * @property string|null $description
 * @property bool $is_active
 */
class OrderStatus extends Model
{
    use HasTranslations;

    protected $table = 'order_statuses';

    protected $fillable = [
        'code',
        'name',
        'description',
        'is_active',
    ];

    public array $translatable = ['name'];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /**
     * @return BelongsToMany<OrderFlow, $this>
     */
    public function flows(): BelongsToMany
    {
        return $this->belongsToMany(OrderFlow::class, 'order_flow_statuses', 'status_id', 'flow_id')
            ->withPivot('sort_order')
            ->withTimestamps();
    }
}
