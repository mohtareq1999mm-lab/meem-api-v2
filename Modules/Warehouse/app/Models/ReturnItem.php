<?php

namespace Modules\Warehouse\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Order\Models\OrderProduct;
use Modules\Product\Models\Product;

// Parity port of App\Models\Fulfillment\ReturnItem (legacy app/Models/Fulfillment/ReturnItem.php lines 1-97).
/**
 * @property int $id
 * @property int $return_request_id
 * @property int $order_item_id
 * @property int $product_id
 * @property int|null $fulfillment_item_id
 * @property int $quantity_returned
 * @property int $quantity_approved
 * @property int $quantity_restocked
 * @property string $condition
 * @property string|null $inspection_notes
 * @property int|null $restocked_location_id
 * @property int|null $product_location_id
 * @property Carbon|null $inspected_at
 * @property Carbon|null $restocked_at
 * @property array<string,mixed>|null $metadata
 */
class ReturnItem extends Model
{
    protected $fillable = [
        'return_request_id',
        'order_item_id',
        'product_id',
        'fulfillment_item_id',
        'quantity_returned',
        'quantity_approved',
        'quantity_restocked',
        'condition',
        'inspection_notes',
        'restocked_location_id',
        'product_location_id',
        'inspected_at',
        'restocked_at',
        'metadata',
    ];

    protected $casts = [
        'inspected_at' => 'datetime',
        'restocked_at' => 'datetime',
        'metadata' => 'array',
    ];

    /**
     * @return BelongsTo<ReturnRequest, $this>
     */
    public function returnRequest(): BelongsTo
    {
        return $this->belongsTo(ReturnRequest::class);
    }

    /**
     * @return BelongsTo<OrderProduct, $this>
     */
    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderProduct::class, 'order_item_id');
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<FulfillmentItem, $this>
     */
    public function fulfillmentItem(): BelongsTo
    {
        return $this->belongsTo(FulfillmentItem::class);
    }

    public function restockedLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'restocked_location_id');
    }

    public function productLocation(): BelongsTo
    {
        return $this->belongsTo(ProductLocation::class);
    }

    public function scopeGoodCondition($query)
    {
        return $query->where('condition', 'good');
    }

    public function scopeDamaged($query)
    {
        return $query->where('condition', 'damaged');
    }

    public function scopeDefective($query)
    {
        return $query->where('condition', 'defective');
    }

    public function scopeWrongItem($query)
    {
        return $query->where('condition', 'wrong_item');
    }

    public function isRestockable(): bool
    {
        return in_array($this->condition, ['good', 'wrong_item']);
    }

    public function isFullyRestocked(): bool
    {
        return $this->quantity_restocked >= $this->quantity_approved;
    }
}
