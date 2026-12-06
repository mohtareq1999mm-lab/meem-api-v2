<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Modules\Order\Models\Cart;
use Modules\Order\Models\Order;

/**
 * Server-managed guest identity — parity port of legacy app/Models/GuestIdentity.php.
 *
 * The raw browser token is NEVER persisted: only its keyed SHA-256 hash lives here. Resolution always happens
 * from the verified HttpOnly cookie or the mobile Bearer token, never from a client-supplied identifier.
 *
 * @property int $id
 * @property string $token_hash
 * @property string|null $mobile_token_hash
 * @property mixed $expires_at
 * @property mixed $revoked_at
 * @property mixed $created_at
 * @property mixed $updated_at
 */
class GuestIdentity extends Model
{
    protected $table = 'guest_identities';

    protected $fillable = [
        'token_hash',
        'mobile_token_hash',
        'expires_at',
        'revoked_at',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];

    protected $hidden = [
        'token_hash',
        'mobile_token_hash',
    ];

    /**
     * @return HasMany<Cart, $this>
     */
    public function carts(): HasMany
    {
        return $this->hasMany(Cart::class, 'guest_id');
    }

    /**
     * @return HasOne<Cart, $this>
     */
    public function cart(): HasOne
    {
        return $this->hasOne(Cart::class, 'guest_id');
    }

    /**
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'guest_id');
    }

    public function isUsable(): bool
    {
        return $this->revoked_at === null
            && $this->expires_at !== null
            && $this->expires_at->isFuture();
    }
}
