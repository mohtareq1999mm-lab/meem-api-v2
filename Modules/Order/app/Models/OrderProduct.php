<?php

declare(strict_types=1);

namespace Modules\Order\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Marketing\Models\Promotion;
use Modules\Product\Models\Product;
use Modules\Product\Models\ProductVariant;

/**
 * Order line — parity port of the legacy Marvel\Database\Models\OrderProduct.
 *
 * @property int $id
 * @property int $order_id
 * @property int|null $product_id
 * @property int|null $product_variant_id
 * @property string $product_name
 * @property string|null $product_sku
 * @property array<string, mixed>|null $attributes
 * @property int $product_quantity
 * @property int $restored_quantity
 * @property float $product_price
 * @property float $product_total_price
 * @property float|null $product_discount_price
 * @property float|null $product_flash_sale_price
 * @property float $promotion_discount_amount
 * @property bool $is_gift
 * @property int|null $promotion_id
 * @property string|null $currency_code
 * @property string|null $catalog_currency_code
 * @property float|null $catalog_price
 * @property float|null $catalog_total_price
 * @property string $item_type
 * @property float|null $product_tax_rate
 * @property float $product_tax_amount
 * @property float|null $product_taxable_amount
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Order $order
 * @property-read Product|null $product
 * @property-read ProductVariant|null $productVariant
 * @property-read Promotion|null $promotion
 */
class OrderProduct extends Model
{
    protected $table = 'order_products';

    /** @var list<string> */
    protected $fillable = [
        'order_id',
        'product_id',
        'product_variant_id',
        'product_name',
        'product_sku',
        'attributes',
        'product_quantity',
        'restored_quantity',
        'product_price',
        'product_total_price',
        'product_discount_price',
        'promotion_discount_amount',
        'product_flash_sale_price',
        'is_gift',
        'item_type',
        'promotion_id',
        'currency_code',
        'catalog_currency_code',
        'catalog_price',
        'catalog_total_price',
        'product_tax_rate',
        'product_taxable_amount',
        'product_tax_amount',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'attributes' => 'array',
        'is_gift' => 'boolean',
        'promotion_discount_amount' => 'float',
        'product_price' => 'float',
        'product_total_price' => 'float',
        'product_discount_price' => 'float',
        'product_flash_sale_price' => 'float',
        'catalog_price' => 'float',
        'catalog_total_price' => 'float',
        'product_tax_rate' => 'float',
        'product_taxable_amount' => 'float',
        'product_tax_amount' => 'float',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function productVariant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class);
    }

    public function promotion(): BelongsTo
    {
        return $this->belongsTo(Promotion::class);
    }
}
