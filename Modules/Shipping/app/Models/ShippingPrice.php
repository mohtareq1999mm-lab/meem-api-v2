<?php

namespace Modules\Shipping\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Geo\Models\Governorate;

// Parity port of Marvel\Database\Models\ShippingPrice
// (legacy packages/marvel/src/Database/Models/ShippingPrice.php lines 1-38).
// Moved here from Modules/Geo on the owner's answer to question 5 (ADR 0040);
// the Geo module imports this model for the governorate create/update flow.
/**
 * @property int $id
 * @property int $governorate_id
 * @property float $price
 * @property int|null $estimated_days
 * @property float|null $free_shipping_over
 * @property bool $status
 */
class ShippingPrice extends Model
{
    protected $table = 'shipping_prices';

    protected $fillable = [
        'governorate_id',
        'price',
        'estimated_days',
        'free_shipping_over',
        'status',
    ];

    protected $casts = [
        'governorate_id' => 'integer',
        'price' => 'decimal:2',
        'estimated_days' => 'integer',
        'free_shipping_over' => 'decimal:2',
        'status' => 'boolean',
    ];

    public function governorate(): BelongsTo
    {
        return $this->belongsTo(Governorate::class, 'governorate_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', true);
    }
}
