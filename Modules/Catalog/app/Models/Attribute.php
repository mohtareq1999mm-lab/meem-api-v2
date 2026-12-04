<?php

namespace Modules\Catalog\Models;

use Cviebrock\EloquentSluggable\Sluggable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Translatable\HasTranslations;

// Parity port of Marvel\Database\Models\Attribute
// (legacy packages/marvel/src/Database/Models/Attribute.php lines 11-47).
/**
 * @property int $id
 * @property array<string, string>|string $name
 * @property string $slug
 */
class Attribute extends Model
{
    use HasTranslations, Sluggable;

    public array $translatable = ['name'];

    protected $table = 'attributes';

    public $fillable = ['name', 'slug'];

    /**
     * @return array<string, array<string, string>>
     */
    public function sluggable(): array
    {
        $name = $this->name['en'] ?? $this->name;

        return [
            'slug' => [
                'source' => $name,
            ],
        ];
    }

    /**
     * @return HasMany<AttributeValue, $this>
     */
    public function values(): HasMany
    {
        return $this->hasMany(AttributeValue::class, 'attribute_id');
    }
}
