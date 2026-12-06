<?php

namespace Modules\Warehouse\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

// Parity port of App\Models\Fulfillment\Package (legacy app/Models/Fulfillment/Package.php lines 1-58).
class Package extends Model
{
    public const STATUS_OPEN = 'open';

    public const STATUS_SEALED = 'sealed';

    public const STATUS_HANDED_OFF = 'handed_off';

    public const STATUS_VOIDED = 'voided';

    protected $fillable = [
        'fulfillment_id',
        'order_id',
        'packing_task_id',
        'package_number',
        'barcode',
        'status',
        'weight',
        'dimensions',
        'notes',
        'sealed_at',
        'handed_off_at',
    ];

    protected $casts = [
        'dimensions' => 'array',
        'sealed_at' => 'datetime',
        'handed_off_at' => 'datetime',
    ];

    public function fulfillment(): BelongsTo
    {
        return $this->belongsTo(Fulfillment::class);
    }

    public function packingTask(): BelongsTo
    {
        return $this->belongsTo(PackingTask::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PackageItem::class);
    }

    public function scopeOpen($query)
    {
        return $query->where('status', self::STATUS_OPEN);
    }
}
