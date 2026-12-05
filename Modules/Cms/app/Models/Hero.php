<?php

namespace Modules\Cms\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\Translatable\HasTranslations;

/**
 * @property int $id
 * @property string|null $type
 * @property bool $is_active
 */
// Parity port of Marvel\Database\Models\Hero
// (legacy packages/marvel/src/Database/Models/Hero.php lines 12-71).
// HasFactory is dropped: no Hero factory exists in legacy or v2.
class Hero extends Model implements HasMedia
{
    use HasTranslations, InteractsWithMedia;

    public const TYPE_IMAGE = 'image';

    public const TYPE_VIDEO = 'video';

    public const COLLECTION_IMAGE = 'hero-image';

    public const COLLECTION_VIDEO = 'hero-video';

    protected $table = 'heroes';

    public array $translatable = ['description'];

    protected $fillable = [
        'type',
        'description',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::COLLECTION_IMAGE)
            ->useDisk('heroes')
            ->singleFile();

        $this->addMediaCollection(self::COLLECTION_VIDEO)
            ->useDisk('heroes')
            ->singleFile();
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        // S5: call order differs from legacy (nonQueued/performOnCollections first, then width/height).
        // Same conversion; PHPStan sees width() as returning the image driver, which has no nonQueued().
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

    public function getMediaCollectionNameForType(?string $type = null): string
    {
        $resolvedType = $type ?? $this->type ?? self::TYPE_IMAGE;

        if ($resolvedType === self::TYPE_VIDEO) {
            return self::COLLECTION_VIDEO;
        }

        return self::COLLECTION_IMAGE;
    }
}
