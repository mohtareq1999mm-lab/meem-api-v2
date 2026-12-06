<?php

namespace Modules\Warehouse\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Modules\Order\Models\Shipment;
use Modules\Users\Models\User;

// Parity port of App\Models\Fulfillment\PackingTask (legacy app/Models/Fulfillment/PackingTask.php lines 1-97).
/**
 * @property int $id
 * @property int $fulfillment_id
 * @property int|null $packing_station_id
 * @property int|null $assigned_to
 * @property string $status
 * @property Carbon|null $assigned_at
 * @property Carbon|null $started_at
 * @property Carbon|null $packed_at
 * @property Carbon|null $verified_at
 * @property string|null $weight
 * @property array<string,mixed>|null $dimensions
 * @property array<int,mixed>|null $package_materials
 * @property string|null $notes
 * @property array<string,mixed>|null $metadata
 */
class PackingTask extends Model
{
    protected $fillable = [
        'fulfillment_id',
        'packing_station_id',
        'assigned_to',
        'status',
        'assigned_at',
        'started_at',
        'packed_at',
        'verified_at',
        'weight',
        'dimensions',
        'package_materials',
        'notes',
        'metadata',
    ];

    protected $casts = [
        'assigned_at' => 'datetime',
        'started_at' => 'datetime',
        'packed_at' => 'datetime',
        'verified_at' => 'datetime',
        'weight' => 'decimal:2',
        'dimensions' => 'array',
        'package_materials' => 'array',
        'metadata' => 'array',
    ];

    public function fulfillment(): BelongsTo
    {
        return $this->belongsTo(Fulfillment::class);
    }

    public function packingStation(): BelongsTo
    {
        return $this->belongsTo(PackingStation::class);
    }

    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function shipment(): HasOne
    {
        return $this->hasOne(Shipment::class, 'packing_task_id');
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopeAssigned($query)
    {
        return $query->where('status', 'assigned');
    }

    public function scopePacking($query)
    {
        return $query->where('status', 'packing');
    }

    public function scopePacked($query)
    {
        return $query->where('status', 'packed');
    }

    public function scopeVerified($query)
    {
        return $query->where('status', 'verified');
    }

    public function scopeForStation($query, int $stationId)
    {
        return $query->where('packing_station_id', $stationId);
    }

    public function isComplete(): bool
    {
        return $this->status === 'verified';
    }
}
