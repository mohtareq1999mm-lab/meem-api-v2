<?php

namespace Modules\Warehouse\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Users\Models\User;
use RuntimeException;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string $status
 * @property bool $is_default
 */
// Parity port of App\Models\Fulfillment\Warehouse (legacy app/Models/Fulfillment/Warehouse.php lines 1-78).
class Warehouse extends Model
{
    use SoftDeletes;

    protected static function booted(): void
    {
        // D-WH-DEL: deleting the current default is rejected, promote another active warehouse first.
        static::deleting(function (Warehouse $warehouse) {
            if ($warehouse->isForceDeleting()) {
                return;
            }
            // Authoritative DB state, never the possibly-stale in-memory instance.
            $isDefault = (bool) Warehouse::whereKey($warehouse->getKey())->value('is_default');
            if ($isDefault) {
                throw new RuntimeException(
                    "Cannot delete default warehouse #{$warehouse->getKey()} ({$warehouse->code}): promote another active warehouse first"
                );
            }
        });
    }

    protected $fillable = [
        'code',
        'name',
        'address',
        'city',
        'country',
        'status',
        'is_default',
        'metadata',
    ];

    protected $casts = [
        'is_default' => 'boolean',
        'metadata' => 'array',
    ];

    /**
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'warehouse_users')
            ->withPivot('is_primary')
            ->withTimestamps();
    }

    /**
     * @return HasMany<Location, $this>
     */
    public function locations(): HasMany
    {
        return $this->hasMany(Location::class);
    }

    /**
     * @return HasMany<ProductLocation, $this>
     */
    public function productLocations(): HasMany
    {
        return $this->hasMany(ProductLocation::class);
    }

    /**
     * @param  Builder<Warehouse>  $query
     * @return Builder<Warehouse>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }

    /**
     * @param  Builder<Warehouse>  $query
     * @return Builder<Warehouse>
     */
    public function scopeDefault(Builder $query): Builder
    {
        return $query->where('is_default', true);
    }
}
