<?php

namespace Modules\Cms\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\EloquentSortable\Sortable;
use Spatie\EloquentSortable\SortableTrait;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\Translatable\HasTranslations;

/**
 * @property int $id
 * @property int $static_page_id
 * @property string|null $type
 * @property int $order
 * @property bool|null $is_active
 * @property array|null $config
 */
// Parity port of Marvel\Database\Models\StaticSection
// (legacy packages/marvel/src/Database/Models/StaticSection.php).
class StaticSection extends Model implements HasMedia, Sortable
{
    use HasTranslations, InteractsWithMedia, SortableTrait;

    /** @var array<int, string> */
    public array $translatable = ['title', 'content'];

    public const COLLECTION_IMAGE = 'static-section-image';

    public const COLLECTION_VIDEO = 'static-section-video';

    /** @var array<string, mixed> */
    public $sortable = [
        'order_column_name' => 'order',
        'sort_when_creating' => true,
    ];

    protected $fillable = [
        'static_page_id',
        'type',
        'title',
        'content',
        'config',
        'order',
        'is_active',
    ];

    protected $casts = [
        'order' => 'integer',
        'config' => 'array',
        'is_active' => 'boolean',
    ];

    public function staticPage(): BelongsTo
    {
        return $this->belongsTo(StaticPage::class);
    }

    /**
     * Ordering is scoped to the owning page so reorder never touches another page.
     */
    public function buildSortQuery(): Builder
    {
        return static::query()->where('static_page_id', $this->static_page_id);
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::COLLECTION_IMAGE)
            ->useDisk('static-pages')
            ->singleFile();
        $this->addMediaCollection(self::COLLECTION_VIDEO)
            ->useDisk('static-pages')
            ->singleFile();
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        // Call order differs from legacy (same as Hero S5): same conversion.
        $this->addMediaConversion('thumb')
            ->nonQueued()
            ->performOnCollections(self::COLLECTION_IMAGE)
            ->width(368)
            ->height(232);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function getMediaCollectionNameForType(?string $type): ?string
    {
        if (in_array($type, ['image', 'screenshot'], true)) {
            return self::COLLECTION_IMAGE;
        }
        if ($type === 'video') {
            return self::COLLECTION_VIDEO;
        }

        return null;
    }
}
