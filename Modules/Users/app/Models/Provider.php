<?php

namespace Modules\Users\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Parity port of Marvel\Database\Models\Provider (legacy packages/marvel/src/Database/Models/Provider.php lines 1-25).
class Provider extends Model
{
    protected $table = 'providers';

    protected $fillable = ['provider', 'provider_user_id', 'user_id'];

    protected $hidden = [
        'created_at',
        'updated_at',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
