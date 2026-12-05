<?php

namespace Modules\Cms\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Modules\Product\Models\Product;
use Spatie\EloquentSortable\Sortable;
use Spatie\EloquentSortable\SortableTrait;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\Translatable\HasTranslations;

/**
 * @property int $id
 * @property int|bool $status
 * @property int $order
 * @property string|null $slug
 */
// Parity port of Marvel\Database\Models\Banner
// (legacy packages/marvel/src/Database/Models/Banner.php lines 13-73).
class Banner extends Model implements HasMedia, Sortable
{
    use HasTranslations, InteractsWithMedia, SoftDeletes, SortableTrait;

    protected $table = 'banners';

    public $sortable = [
        'order_column_name' => 'order',
        'sort_when_creating' => true,
    ];

    protected $fillable = [
        'title',
        'slug',
        'description',
        'status',
        'order',
    ];

    public array $translatable = ['title', 'description'];

    protected static function booted()
    {
        static::saving(function ($banner) {
            $enTitle = $banner->getTranslation('title', 'en', false);
            $banner->slug = $enTitle ? Str::slug($enTitle) : null;
        });
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'banner_product', 'banner_id', 'product_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', true);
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
}
