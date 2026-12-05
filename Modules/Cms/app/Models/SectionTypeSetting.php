<?php

namespace Modules\Cms\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $setting_key
 * @property array $value
 */
// Parity port of Marvel\Database\Models\SectionTypeSetting
// (legacy packages/marvel/src/Database/Models/SectionTypeSetting.php).
class SectionTypeSetting extends Model
{
    protected $table = 'section_type_settings';

    protected $fillable = ['section_type_id', 'setting_key', 'value'];

    protected $casts = ['value' => 'array'];

    public function sectionType(): BelongsTo
    {
        return $this->belongsTo(SectionType::class, 'section_type_id', 'id');
    }
}
