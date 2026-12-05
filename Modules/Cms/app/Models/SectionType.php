<?php

namespace Modules\Cms\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $type
 */
// Parity port of Marvel\Database\Models\SectionType
// (legacy packages/marvel/src/Database/Models/SectionType.php).
class SectionType extends Model
{
    protected $table = 'section_types';

    protected $fillable = ['type'];

    public function getRouteKeyName(): string
    {
        return 'type';
    }

    /**
     * @return HasMany<SectionTypeSetting, $this>
     */
    public function settings(): HasMany
    {
        return $this->hasMany(SectionTypeSetting::class, 'section_type_id', 'id');
    }
}
