<?php

namespace Modules\Access\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Spatie\Permission\Models\Role as SpatieRole;
use Spatie\Translatable\HasTranslations;

// Parity port of Marvel\Database\Models\Role (legacy packages/marvel/src/Database/Models/Role.php lines 1-22).
// display_name is stored as a JSON translation object; the roles table column is a plain string.
class Role extends SpatieRole
{
    use HasFactory;
    use HasTranslations;

    protected $fillable = [
        'name',
        'display_name',
        'guard_name',
    ];

    public $translatable = ['display_name'];
}
