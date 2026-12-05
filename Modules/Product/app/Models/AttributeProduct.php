<?php

namespace Modules\Product\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Catalog\Models\AttributeValue;

class AttributeProduct extends Model
{
    protected $table = 'attribute_product';

    protected $fillable = ['product_variant_id', 'attribute_value_id'];

    public function productVariant()
    {
        return $this->belongsTo(ProductVariant::class);
    }

    /**
     * @return BelongsTo<AttributeValue, $this>
     */
    public function attributeValue()
    {
        return $this->belongsTo(AttributeValue::class);
    }
}
