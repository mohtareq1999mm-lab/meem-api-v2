<?php

namespace Modules\Warehouse\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Product\Models\Product;
use Modules\Product\Models\ProductVariant;

/**
 * @property int $id
 * @property string $idempotency_key
 * @property string $operation
 * @property int $product_id
 * @property int|null $product_variant_id
 * @property int|null $warehouse_id
 * @property int|null $source_location_id
 * @property int|null $destination_location_id
 * @property string|float $quantity
 * @property string|null $reference
 * @property string $status
 * @property array<string, mixed>|null $result
 */
// Parity port of App\Models\Inventory\InventoryOperation (legacy app/Models/Inventory/InventoryOperation.php, all lines).
class InventoryOperation extends Model
{
    public const OPERATION_RECEIPT = 'receipt';

    public const OPERATION_TRANSFER = 'transfer';

    public const OPERATION_INITIAL_PLACEMENT = 'initial_placement';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'idempotency_key',
        'operation',
        'product_id',
        'product_variant_id',
        'warehouse_id',
        'source_location_id',
        'destination_location_id',
        'quantity',
        'reference',
        'status',
        'result',
    ];

    protected $casts = [
        'quantity' => 'decimal:2',
        'result' => 'array',
    ];

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    /**
     * @return BelongsTo<ProductVariant, $this>
     */
    public function productVariant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function sourceLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'source_location_id');
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function destinationLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'destination_location_id');
    }
}
