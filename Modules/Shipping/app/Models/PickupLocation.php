<?php

namespace Modules\Shipping\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property string $store_name
 * @property string|null $address
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $latitude
 * @property string|null $longitude
 * @property array<string, mixed>|null $working_hours
 * @property int|null $display_order
 * @property bool $is_default
 * @property bool $status
 */
// Parity port of Marvel\Database\Models\PickupLocation
// (legacy packages/marvel/src/Database/Models/PickupLocation.php, all lines).
// The `orders()` relation arrives with the Orders module.
class PickupLocation extends Model
{
    use SoftDeletes;

    protected $table = 'pickup_locations';

    protected $fillable = [
        'store_name',
        'address',
        'phone',
        'email',
        'latitude',
        'longitude',
        'working_hours',
        'status',
        'display_order',
        'is_default',
    ];

    protected $casts = [
        'working_hours' => 'array',
        'status' => 'boolean',
        'is_default' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::saving(function (PickupLocation $location) {
            if ($location->is_default && $location->isDirty('is_default')) {
                static::withTrashed()
                    ->where('is_default', true)
                    ->whereKeyNot($location->getKey() ?? 0)
                    ->update(['is_default' => false]);
            }
        });

        static::deleted(function (PickupLocation $location) {
            if ($location->is_default) {
                $replacement = static::query()
                    ->whereKeyNot($location->getKey())
                    ->orderBy('id')
                    ->first();

                if ($replacement) {
                    $replacement->update(['is_default' => true]);
                }
            }
        });
    }

    /**
     * @param  Builder<PickupLocation>  $query
     * @return Builder<PickupLocation>
     */
    public function scopeDefault(Builder $query): Builder
    {
        return $query->where('is_default', true);
    }

    /**
     * @param  Builder<PickupLocation>  $query
     * @return Builder<PickupLocation>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', true);
    }

    /**
     * @param  Builder<PickupLocation>  $query
     * @return Builder<PickupLocation>
     */
    public function scopeInactive(Builder $query): Builder
    {
        return $query->where('status', false);
    }

    /**
     * @param  Builder<PickupLocation>  $query
     * @return Builder<PickupLocation>
     */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('display_order')->orderBy('id');
    }
}
