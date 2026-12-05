<?php

namespace Modules\Cms\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\EloquentSortable\Sortable;
use Spatie\EloquentSortable\SortableTrait;
use Spatie\Translatable\HasTranslations;

/**
 * @property int $id
 * @property int|bool $status
 * @property int $order
 */
// Parity port of Marvel\Database\Models\Faqs
// (legacy packages/marvel/src/Database/Models/Faqs.php lines 14-41).
class Faqs extends Model implements Sortable
{
    use HasTranslations, SoftDeletes, SortableTrait;

    protected $table = 'faqs';

    public array $translatable = ['faq_title', 'faq_description'];

    public $sortable = [
        'order_column_name' => 'order',
        'sort_when_creating' => true,
    ];

    public $fillable = [
        'faq_title',
        'faq_description',
        'status',
        'order',
    ];

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 1);
    }
}
