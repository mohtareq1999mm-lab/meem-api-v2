<?php

namespace Modules\Catalog\Models;

use Cviebrock\EloquentSluggable\Sluggable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Modules\Product\Models\ProductVariant;
use Spatie\Translatable\HasTranslations;

// Parity port of Marvel\Database\Models\AttributeValue
// (legacy packages/marvel/src/Database/Models/AttributeValue.php lines 11-51).
/**
 * @property int $id
 * @property array<string, string>|string $value
 * @property string $slug
 * @property int $attribute_id
 */
class AttributeValue extends Model
{
    use HasTranslations, Sluggable;

    public array $translatable = ['value'];

    protected $table = 'attribute_values';

    public $fillable = ['value', 'slug', 'attribute_id'];

    /**
     * @return array<string, array<string, string>>
     */
    public function sluggable(): array
    {
        return [
            'slug' => [
                'source' => 'slug_source',
            ],
        ];
    }

    public function getSlugSourceAttribute(): string
    {
        return $this->getTranslation('value', 'en', false) ?? $this->value;
    }

    /**
     * @return BelongsTo<Attribute, $this>
     */
    public function attribute(): BelongsTo
    {
        return $this->belongsTo(Attribute::class, 'attribute_id');
    }

    /**
     * K6b restores the K3 S7 relation (legacy AttributeValue.php lines 54-57).
     *
     * @return BelongsToMany<ProductVariant, $this>
     */
    public function productVariants(): BelongsToMany
    {
        return $this->belongsToMany(ProductVariant::class, 'attribute_product', 'attribute_value_id', 'product_variant_id');
    }
}
