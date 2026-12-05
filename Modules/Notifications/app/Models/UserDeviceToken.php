<?php

namespace Modules\Notifications\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Users\Models\User;

/**
 * @property int $id
 * @property int $user_id
 * @property bool $is_active
 * @property Carbon|null $last_used_at
 */
// Parity port of App\Models\UserDeviceToken (legacy app/Models/UserDeviceToken.php, all lines).
class UserDeviceToken extends Model
{
    protected $fillable = [
        'user_id',
        'token',
        'platform',
        'device_name',
        'device_id',
        'is_active',
        'last_used_at',
        'expires_at',
        'app_version',
        'os_version',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'last_used_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function touchLastUsed(): bool
    {
        $this->last_used_at = now();

        return $this->save();
    }

    public function deactivate(): void
    {
        $this->update(['is_active' => false]);
    }

    /**
     * @return Collection<int, UserDeviceToken>
     */
    public static function getActiveForUser(int $userId): Collection
    {
        return static::where('user_id', $userId)
            ->where('is_active', true)
            ->where(function ($query) {
                $query->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            })
            ->get();
    }
}
