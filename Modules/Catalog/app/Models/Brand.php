<?php

namespace Modules\Catalog\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Spatie\EloquentSortable\Sortable;
use Spatie\EloquentSortable\SortableTrait;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\Translatable\HasTranslations;

// Parity port of Marvel\Database\Models\Brand
// (legacy packages/marvel/src/Database/Models/Brand.php lines 16-72).
//
// Deviation S2 (docs/specs/catalog/tickets/K1-brands.md): the `products()`
// belongsToMany relation is stripped until the products ticket (K6) creates the
// products table and the brand_product pivot.
class Brand extends Model implements HasMedia, Sortable
{
    use HasTranslations, InteractsWithMedia, SoftDeletes, SortableTrait;

    protected $table = 'brands';

    public array $translatable = ['name', 'details'];

    public $sortable = [
        'order_column_name' => 'order',
        'sort_when_creating' => true,
    ];

    protected $fillable = ['name', 'details', 'slug', 'status', 'order'];

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 1);
    }

    public function scopeInactive(Builder $query): Builder
    {
        return $query->where('status', 0);
    }

    public function scopeSearch(Builder $query, string $field, ?string $term, ?string $locale): Builder
    {
        return $query->where(function ($q) use ($field, $term, $locale) {
            $translatable = $this->translatable;
            if (in_array($field, $translatable)) {
                $q->where($field.'->'.$locale, 'like', "%$term%")
                    ->orWhere($field, 'like', "%$term%");
            } else {
                $q->where($field, 'like', "%$term%");
            }
        });
    }

    protected static function booted(): void
    {
        static::saving(function ($brand) {
            if ($brand->isDirty('name') && ! $brand->isDirty('slug')) {
                $enName = $brand->getTranslation('name', 'en', false);
                $brand->slug = $enName ? Str::slug($enName) : null;
            }
        });
    }
}
