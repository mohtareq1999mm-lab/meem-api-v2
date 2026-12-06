<?php

namespace Modules\Order\Models;

use App\Models\GuestIdentity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Modules\Users\Models\User;

/**
 * Parity port of Marvel\Database\Models\Cart (legacy packages/marvel/src/Database/Models/Cart.php, all lines).
 *
 * Guest ownership (B8h): a cart belongs either to a user or to a Guest Identity, and ownership is
 * resolved server-side from the verified guest credential — never from a client-supplied cart id.
 */
/**
 * @property int $id
 * @property int|null $user_id
 * @property int|null $guest_id
 * @property Carbon|null $guest_expires_at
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
        'guest_id',
        'guest_expires_at',
        'coupon',
        'total_price',
        'status',
        'reserved_at',
        'expires_at',
    ];

    protected $casts = [
        'guest_expires_at' => 'datetime',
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
     * @return BelongsTo<GuestIdentity, $this>
     */
    public function guest(): BelongsTo
    {
        return $this->belongsTo(GuestIdentity::class, 'guest_id');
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
