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
// Parity port of Marvel\Database\Models\Slider
// (legacy packages/marvel/src/Database/Models/Slider.php lines 16-63).
class Slider extends Model implements HasMedia, Sortable
{
    use HasTranslations, InteractsWithMedia, SoftDeletes, SortableTrait;

    protected $table = 'sliders';

    public array $translatable = ['title'];

    public $sortable = [
        'order_column_name' => 'order',
        'sort_when_creating' => true,
    ];

    public $fillable = [
        'title',
        'slug',
        'order',
        'status',
    ];

    protected static function booted()
    {
        static::saving(function ($slider) {
            $enTitle = $slider->getTranslation('title', 'en', false);
            $slider->slug = $enTitle ? Str::slug($enTitle) : null;
        });
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'slider_product');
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
