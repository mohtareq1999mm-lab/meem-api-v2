<?php

namespace Modules\Cms\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Translatable\HasTranslations;

// Parity port of Marvel\Models\ContentPage
// (legacy packages/marvel/src/Database/Models/ContentPage.php).
// M6 ports the model + table only (sections foreign-key into it and SectionController::store
// attaches new sections to the first page); the content-pages routes and controller land in M5.
/**
 * @property int $id
 * @property string $slug
 * @property bool $is_active
 */
class ContentPage extends Model
{
    use HasFactory, HasTranslations;

    /** @var array<int, string> */
    public array $translatable = ['title'];

    protected $fillable = [
        'title',
        'slug',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function sections(): HasMany
    {
        return $this->hasMany(Section::class)->orderBy('order');
    }

    /**
     * Attach existing sections to this content page by their IDs.
     *
     * @param  array<int, int>  $sectionIds
     */
    public function attachSectionsByIds(array $sectionIds): Collection
    {
        $sections = Section::whereIn('id', $sectionIds)->get();
        $sections->each(function ($section) {
            $this->sections()->save($section);
        });

        return $this->sections()->whereIn('id', $sectionIds)->get();
    }
}
