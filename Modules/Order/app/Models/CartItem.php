<?php

namespace Modules\Order\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Marketing\Models\Promotion;
use Modules\Product\Models\Product;
use Modules\Product\Models\ProductVariant;

/**
 * Parity port of Marvel\Database\Models\CartItem (legacy packages/marvel/src/Database/Models/CartItem.php,
 * all lines). Product rows are resolved withTrashed so a deleted product still renders as an
 * unavailable cart line (the resource explains why).
 */
/**
 * @property int $id
 * @property int $cart_id
 * @property int|null $product_id
 * @property int|null $product_variant_id
 * @property int $quantity
 * @property float $price
 * @property float $total_price
 * @property array|null $attributes
 * @property int $reserved_quantity
 * @property float $discount_amount
 * @property string $shipping_method
 * @property bool $is_gift
 * @property int|null $promotion_id
 */
class CartItem extends Model
{
    protected $table = 'cart_items';

    public $fillable = [
        'cart_id',
        'product_id',
        'quantity',
        'product_variant_id',
        'price',
        'total_price',
        'attributes',
        'reserved_quantity',
        'discount_amount',
        'shipping_method',
        'is_gift',
        'promotion_id',
    ];

    protected $casts = [
        'attributes' => 'array',
        'is_gift' => 'boolean',
        'shipping_method' => 'string',
        'price' => 'float',
        'total_price' => 'float',
        'discount_amount' => 'float',
    ];

    /**
     * @return BelongsTo<Cart, $this>
     */
    public function cart(): BelongsTo
    {
        return $this->belongsTo(Cart::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /**
     * @return BelongsTo<ProductVariant, $this>
     */
    public function productVariant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class);
    }

    /**
     * @return BelongsTo<Promotion, $this>
     */
    public function promotion(): BelongsTo
    {
        return $this->belongsTo(Promotion::class);
    }
}
