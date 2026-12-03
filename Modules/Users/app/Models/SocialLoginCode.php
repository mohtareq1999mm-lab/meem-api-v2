<?php

namespace Modules\Users\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

// Parity port of Marvel\Database\Models\SocialLoginCode
// (legacy packages/marvel/src/Database/Models/SocialLoginCode.php lines 1-30).
/**
 * @property int $id
 * @property int $user_id
 * @property string $code
 * @property Carbon $expires_at
 * @property bool $used
 * @property Carbon|null $used_at
 */
class SocialLoginCode extends Model
{
    protected $table = 'social_login_codes';

    protected $fillable = [
        'user_id',
        'code',
        'expires_at',
        'used',
        'used_at',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'used' => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
