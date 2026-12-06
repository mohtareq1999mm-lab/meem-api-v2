<?php

namespace Modules\Warehouse\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Users\Models\User;

// Parity port of App\Models\Fulfillment\PackingStation (legacy app/Models/Fulfillment/PackingStation.php lines 1-54).
class PackingStation extends Model
{
    protected $fillable = [
        'warehouse_id',
        'code',
        'name',
        'status',
        'assigned_to',
        'daily_capacity',
        'metadata',
    ];

    protected $casts = [
        'daily_capacity' => 'integer',
        'metadata' => 'array',
    ];

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function packingTasks(): HasMany
    {
        return $this->hasMany(PackingTask::class, 'packing_station_id');
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    public function scopeForWarehouse($query, int $warehouseId)
    {
        return $query->where('warehouse_id', $warehouseId);
    }
}
