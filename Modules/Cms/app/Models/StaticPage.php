<?php

namespace Modules\Cms\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Translatable\HasTranslations;

/**
 * @property int $id
 * @property string $slug
 * @property bool $is_active
 */
// Parity port of Marvel\Database\Models\StaticPage (legacy packages/marvel/src/Database/Models/StaticPage.php).
class StaticPage extends Model
{
    use HasFactory, HasTranslations;

    /** @var array<int, string> */
    public array $translatable = ['title'];

    protected $fillable = [
        'slug',
        'title',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function staticSections(): HasMany
    {
        return $this->hasMany(StaticSection::class)->orderBy('order');
    }
}
