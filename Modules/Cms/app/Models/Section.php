<?php

namespace Modules\Cms\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\EloquentSortable\Sortable;
use Spatie\EloquentSortable\SortableTrait;
use Spatie\Translatable\HasTranslations;

/**
 * @property int $id
 * @property string $type
 * @property bool $is_active
 * @property bool $title_visible
 * @property int $order
 * @property array|null $setting
 */
// Parity port of Marvel\Models\Section
// (legacy packages/marvel/src/Database/Models/Section.php).
class Section extends Model implements Sortable
{
    use HasTranslations, SortableTrait;

    protected $table = 'sections';

    /** @var array<int, string> */
    public array $translatable = ['title'];

    /** @var array<string, mixed> */
    public $sortable = [
        'order_column_name' => 'order',
        'sort_when_creating' => true,
    ];

    protected $fillable = [
        'type',
        'title',
        'order',
        'endpoint',
        'is_active',
        'content_page_id',
        'title_visible',
        'setting',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'order' => 'integer',
        'title_visible' => 'boolean',
        'setting' => 'array',
    ];

    public function contentPage(): BelongsTo
    {
        return $this->belongsTo(ContentPage::class);
    }

    public function sectionType(): BelongsTo
    {
        return $this->belongsTo(SectionType::class, 'type', 'type');
    }
}
