<?php

namespace Modules\Warehouse\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Parity port of App\Models\Fulfillment\PackageItem (legacy app/Models/Fulfillment/PackageItem.php lines 1-33).
/**
 * @property int $id
 * @property int $package_id
 * @property int $fulfillment_item_id
 * @property int|null $order_item_id
 * @property float $quantity
 */
class PackageItem extends Model
{
    protected $fillable = [
        'package_id',
        'fulfillment_item_id',
        'order_item_id',
        'quantity',
    ];

    protected $casts = [
        'quantity' => 'decimal:2',
    ];

    /**
     * @return BelongsTo<Package, $this>
     */
    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    /**
     * @return BelongsTo<FulfillmentItem, $this>
     */
    public function fulfillmentItem(): BelongsTo
    {
        return $this->belongsTo(FulfillmentItem::class);
    }
}
