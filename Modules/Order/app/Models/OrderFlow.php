<?php

namespace Modules\Order\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Translatable\HasTranslations;

/**
 * Parity port of legacy app/Models/OrderFlow/OrderFlow.php (all lines).
 * The legacy orders() relation lands with the orders ticket.
 *
 * @property int $id
 * @property string $code
 * @property array<string, string>|string $name
 * @property string $shipping_type
 * @property bool $is_default
 * @property bool $is_active
 */
class OrderFlow extends Model
{
    use HasTranslations;

    protected $table = 'order_flows';

    protected $fillable = [
        'code',
        'name',
        'shipping_type',
        'is_default',
        'is_active',
    ];

    public array $translatable = ['name'];

    protected $casts = [
        'is_default' => 'boolean',
        'is_active' => 'boolean',
    ];

    /**
     * @return BelongsToMany<OrderStatus, $this>
     */
    public function statuses(): BelongsToMany
    {
        return $this->belongsToMany(OrderStatus::class, 'order_flow_statuses', 'flow_id', 'status_id')
            ->withPivot('sort_order')
            ->withTimestamps()
            ->orderBy('order_flow_statuses.sort_order');
    }

    /**
     * @return HasMany<OrderFlowStatus, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(OrderFlowStatus::class, 'flow_id')->orderBy('sort_order');
    }

    /**
     * @return HasMany<FlowInput, $this>
     */
    public function inputs(): HasMany
    {
        return $this->hasMany(FlowInput::class, 'flow_id')->orderBy('sort_order');
    }

    /**
     * @param  Builder<OrderFlow>  $query
     * @return Builder<OrderFlow>
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
