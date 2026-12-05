<?php

namespace Modules\Warehouse\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Product\Models\Product;
use Modules\Product\Models\ProductVariant;

/**
 * @property int $id
 * @property int $product_id
 * @property int|null $product_variant_id
 * @property int $location_id
 * @property int $warehouse_id
 * @property string|float $quantity
 * @property string|float $allocated_hint
 */
// Parity port of App\Models\Fulfillment\ProductLocation (legacy app/Models/Fulfillment/ProductLocation.php lines 1-74).
class ProductLocation extends Model
{
    protected $fillable = [
        'product_id',
        'product_variant_id',
        'location_id',
        'warehouse_id',
        'quantity',
        'allocated_hint',
    ];

    protected $casts = [
        'quantity' => 'decimal:2',
        'allocated_hint' => 'decimal:2',
    ];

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
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function availableQuantity(): float
    {
        return (float) $this->quantity - (float) $this->allocated_hint;
    }

    /**
     * @param  Builder<ProductLocation>  $query
     * @return Builder<ProductLocation>
     */
    public function scopeHasStock(Builder $query): Builder
    {
        return $query->where('quantity', '>', 0);
    }

    /**
     * @param  Builder<ProductLocation>  $query
     * @return Builder<ProductLocation>
     */
    public function scopeForWarehouse(Builder $query, int $warehouseId): Builder
    {
        return $query->where('warehouse_id', $warehouseId);
    }

    /**
     * @param  Builder<ProductLocation>  $query
     * @return Builder<ProductLocation>
     */
    public function scopeForSku(Builder $query, int $productId, ?int $variantId): Builder
    {
        return $variantId !== null
            ? $query->where('product_id', $productId)->where('product_variant_id', $variantId)
            : $query->where('product_id', $productId)->whereNull('product_variant_id');
    }
}
