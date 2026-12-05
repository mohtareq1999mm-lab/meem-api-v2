<?php

namespace Modules\Warehouse\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use RuntimeException;

/**
 * @property int $id
 * @property int $warehouse_id
 * @property int|null $parent_id
 * @property string $code
 * @property string|null $barcode
 * @property string $name
 * @property string|null $type
 * @property string $status
 * @property int|null $priority
 */
// Parity port of App\Models\Fulfillment\Location (legacy app/Models/Fulfillment/Location.php lines 1-115).
class Location extends Model
{
    public const TYPE_RECEIVING = 'receiving';

    public const TYPE_STORAGE = 'storage';

    public const TYPE_PICKING = 'picking';

    public const TYPE_PACKING = 'packing';

    public const TYPE_STAGING = 'staging';

    public const TYPE_QUARANTINE = 'quarantine';

    public const TYPE_DAMAGED = 'damaged';

    public const TYPE_RETURNS = 'returns';

    public const PLACEABLE_TYPES = [
        self::TYPE_RECEIVING,
        self::TYPE_STORAGE,
        self::TYPE_PICKING,
        self::TYPE_PACKING,
        self::TYPE_STAGING,
    ];

    public const STATUS_ACTIVE = 'active';

    public const STATUS_INACTIVE = 'inactive';

    protected $fillable = [
        'warehouse_id',
        'parent_id',
        'code',
        'barcode',
        'name',
        'type',
        'status',
        'priority',
        'metadata',
    ];

    protected $casts = [
        'priority' => 'integer',
        'metadata' => 'array',
    ];

    protected static function booted(): void
    {
        // D-LOC-MOVE: a Location belongs permanently to one Warehouse.
        static::updating(function (Location $location) {
            if ($location->isDirty('warehouse_id')) {
                throw new RuntimeException(
                    "Location #{$location->getKey()} warehouse_id is immutable: ".
                    "location {$location->getOriginal('warehouse_id')} cannot move ".
                    "to warehouse {$location->warehouse_id}"
                );
            }
        });
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'parent_id');
    }

    /**
     * @return HasMany<Location, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(Location::class, 'parent_id');
    }

    /**
     * @return HasMany<ProductLocation, $this>
     */
    public function productLocations(): HasMany
    {
        return $this->hasMany(ProductLocation::class);
    }

    /**
     * @param  Builder<Location>  $query
     * @return Builder<Location>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    /**
     * Only active, placeable locations take part in allocation. NULL type is placeable.
     *
     * @param  Builder<Location>  $query
     * @return Builder<Location>
     */
    public function scopePlaceable(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE)
            ->where(function ($q) {
                $q->whereNull('type')->orWhereIn('type', self::PLACEABLE_TYPES);
            });
    }

    /**
     * @param  Builder<Location>  $query
     * @return Builder<Location>
     */
    public function scopeByPriority(Builder $query): Builder
    {
        return $query->orderBy('priority', 'desc');
    }
}
