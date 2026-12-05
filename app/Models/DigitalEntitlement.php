<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;
use Modules\Users\Models\User;

// Parity port of legacy app/Models/DigitalEntitlement.php (lines 1-113).
//
// Deviation S37 (docs/specs/catalog/tickets/K6d-digital-assets.md): order() and
// orderItem() are not ported, and currentAssets() goes with them, because the
// orders module is out of scope in v2. The admin entitlement routes read the row,
// its counters and its status only.

class DigitalEntitlement extends Model
{
    protected $table = 'digital_entitlements';

    public const STATUS_PENDING = 'pending';

    public const STATUS_DELIVERED = 'delivered';

    public const STATUS_REVOKED = 'revoked';

    protected $fillable = [
        'uuid',
        'order_id',
        'order_product_id',
        'user_id',
        'status',
        'delivered_at',
        'download_limit',
        'download_count',
        'revoked_at',
        'expires_at',
    ];

    protected $casts = [
        'delivered_at' => 'datetime',
        'revoked_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (self $entitlement) {
            if (empty($entitlement->uuid)) {
                $entitlement->uuid = (string) Str::uuid();
            }

            if (empty($entitlement->download_limit)) {
                $entitlement->download_limit = max(1, (int) config('digital.download_limit', 5));
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Fulfillment-time snapshot of granted assets (audit record).
     */
    public function assets(): BelongsToMany
    {
        return $this->belongsToMany(
            DigitalAsset::class,
            'digital_asset_entitlement',
            'digital_entitlement_id',
            'digital_asset_id'
        );
    }
}
