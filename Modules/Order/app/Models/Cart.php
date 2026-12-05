<?php

namespace Modules\Order\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Modules\Users\Models\User;

/**
 * Parity port of Marvel\Database\Models\Cart (legacy packages/marvel/src/Database/Models/Cart.php, all lines).
 *
 * The guest owner (guest_id -> guest_identities, guest_expires_at) is added by the guest-checkout
 * ticket together with its schema; authenticated carts are the only carts B8a writes.
 */
/**
 * @property int $id
 * @property int|null $user_id
 * @property string|null $coupon
 * @property float $total_price
 * @property string $status
 * @property Carbon|null $reserved_at
 * @property Carbon|null $expires_at
 */
class Cart extends Model
{
    protected $table = 'carts';

    public $fillable = [
        'user_id',
        'coupon',
        'total_price',
        'status',
        'reserved_at',
        'expires_at',
    ];

    protected $casts = [
        'reserved_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<CartItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(CartItem::class);
    }

    /**
     * @return HasMany<CartItem, $this>
     */
    public function scheduledItems(): HasMany
    {
        return $this->hasMany(CartItem::class)->where('shipping_method', 'SCHEDULED');
    }

    /**
     * @return HasMany<CartItem, $this>
     */
    public function fastItems(): HasMany
    {
        return $this->hasMany(CartItem::class)->where('shipping_method', 'FAST');
    }
}
