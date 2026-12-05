<?php

namespace Modules\Warehouse\Models;

use Illuminate\Database\Eloquent\Model;
use RuntimeException;

/**
 * Warehouse Workflow version (Q-02 global, append-only, immutable). Current = latest id.
 *
 * @property int $id
 * @property bool $picking_enabled
 * @property bool $packing_enabled
 * @property bool $shipping_enabled
 * @property bool $order_received_enabled
 * @property int|null $created_by
 * @property string|null $notes
 */
// Parity port of App\Models\WarehouseWorkflowVersion (legacy app/Models/WarehouseWorkflowVersion.php, all lines).
class WarehouseWorkflowVersion extends Model
{
    protected $fillable = [
        'picking_enabled',
        'packing_enabled',
        'shipping_enabled',
        'order_received_enabled',
        'created_by',
        'published_at',
        'notes',
    ];

    protected $casts = [
        'picking_enabled' => 'boolean',
        'packing_enabled' => 'boolean',
        'shipping_enabled' => 'boolean',
        'order_received_enabled' => 'boolean',
        'published_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // Published versions are immutable (Q-04 history preservation).
        static::updating(function (self $version) {
            throw new RuntimeException(
                __('wms.workflow.version_immutable', ['id' => $version->id])
            );
        });

        static::deleting(function (self $version) {
            throw new RuntimeException(
                __('wms.workflow.version_immutable', ['id' => $version->id])
            );
        });
    }

    public static function current(): ?self
    {
        return static::query()->orderByDesc('id')->first();
    }
}
