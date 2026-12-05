<?php

namespace Modules\Catalog\Models;

use App\Services\General\NavDataService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Modules\Catalog\Services\CategoryHierarchyService;
use Modules\Product\Models\Product;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\Translatable\HasTranslations;

// Parity port of Marvel\Database\Models\Category
// (legacy packages/marvel/src/Database/Models/Category.php lines 16-111).
//
// K6b restores the K2 S5 `products()` relation (the products table and the
// category_product pivot exist since K6a).
/**
 * @property int $id
 * @property array<string, string>|string $name
 * @property string $slug
 * @property string|null $details
 * @property int|null $parent_id
 * @property bool $status
 * @property bool $is_featured
 * @property bool $active_nav
 * @property int $level
 */
class Category extends Model implements HasMedia
{
    use HasTranslations, InteractsWithMedia, SoftDeletes;

    protected $table = 'categories';

    public array $translatable = ['name', 'details'];

    public $fillable = ['name', 'details', 'slug', 'is_featured', 'active_nav', 'parent_id', 'level', 'status'];

    protected $casts = [
        'parent_id' => 'integer',
        'level' => 'integer',
        'status' => 'boolean',
        'is_featured' => 'boolean',
        'active_nav' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $category) {
            app(CategoryHierarchyService::class)->syncHierarchy($category);
        });
        static::saving(function ($category) {
            if ($category->isDirty('name') && ! $category->isDirty('slug')) {
                $enName = $category->getTranslation('name', 'en', false);
                $category->slug = $enName ? Str::slug($enName) : null;
            }
        });

        static::saved(function (self $category) {
            if ($category->wasChanged('parent_id')) {
                app(CategoryHierarchyService::class)->updateDescendantLevels($category);
            }
        });

        // Legacy CategoryObserver::flushCaches (app/Observers/CategoryObserver.php lines 122-125):
        // any category change clears the home/nav-bar cache.
        static::saved(fn () => NavDataService::clearCache());
        static::deleted(fn () => NavDataService::clearCache());
        static::restored(fn () => NavDataService::clearCache());
        static::forceDeleted(fn () => NavDataService::clearCache());

        // Legacy quirk: rows whose slug was stored as a translation map are
        // unwrapped on retrieval.
        static::retrieved(function ($category) {
            if (is_string($category->slug) && str_starts_with($category->slug, '{')) {
                $decoded = json_decode($category->slug, true);
                if (is_array($decoded) && isset($decoded['en'])) {
                    $category->slug = $decoded['en'];
                }
            }
        });
    }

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

    /**
     * @return HasMany<Category, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id', 'id');
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id', 'id');
    }

    /**
     * K6b restores the K2 S5 relation (legacy Category.php lines 92-95).
     *
     * @return BelongsToMany<Product, $this>
     */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'category_product');
    }
}
