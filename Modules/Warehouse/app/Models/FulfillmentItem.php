<?php

namespace Modules\Warehouse\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Order\Models\OrderProduct;
use Modules\Product\Models\Product;
use Modules\Product\Models\ProductVariant;

// Parity port of App\Models\Fulfillment\FulfillmentItem (legacy app/Models/Fulfillment/FulfillmentItem.php lines 1-87).
/**
 * @property int $id
 * @property int $fulfillment_id
 * @property int $order_item_id
 * @property int $product_id
 * @property int|null $product_variant_id
 * @property int|null $product_location_id
 * @property float $quantity
 * @property float $quantity_picked
 * @property string $status
 * @property Carbon|null $picked_at
 * @property Carbon|null $packed_at
 * @property string|null $notes
 * @property array<string,mixed>|null $metadata
 */
class FulfillmentItem extends Model
{
    protected $fillable = [
        'fulfillment_id',
        'order_item_id',
        'product_id',
        'product_variant_id',
        'product_location_id',
        'quantity',
        'quantity_picked',
        'status',
        'picked_at',
        'packed_at',
        'notes',
        'metadata',
    ];

    protected $casts = [
        'quantity' => 'decimal:2',
        'quantity_picked' => 'decimal:2',
        'picked_at' => 'datetime',
        'packed_at' => 'datetime',
        'metadata' => 'array',
    ];

    /**
     * @return BelongsTo<Fulfillment, $this>
     */
    public function fulfillment(): BelongsTo
    {
        return $this->belongsTo(Fulfillment::class);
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
     * @return BelongsTo<ProductVariant, $this>
     */
    public function productVariant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class);
    }

    /**
     * @return BelongsTo<ProductLocation, $this>
     */
    public function productLocation(): BelongsTo
    {
        return $this->belongsTo(ProductLocation::class);
    }

    public function remainingQuantity(): float
    {
        return $this->quantity - $this->quantity_picked;
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopePicking($query)
    {
        return $query->where('status', 'picking');
    }

    public function scopePicked($query)
    {
        return $query->where('status', 'picked');
    }

    public function scopePacked($query)
    {
        return $query->where('status', 'packed');
    }
}
