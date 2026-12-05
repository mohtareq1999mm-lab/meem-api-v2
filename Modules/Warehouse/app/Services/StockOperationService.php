<?php

namespace Modules\Warehouse\Services;

use App\Audit\ActivityAuditService;
use App\Enums\ItemType;
use App\Enums\ProductType;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Modules\Product\Models\Product;
use Modules\Product\Models\ProductVariant;
use Modules\Warehouse\Models\InventoryOperation;
use Modules\Warehouse\Models\Location;
use Modules\Warehouse\Models\ProductLocation;
use Modules\Warehouse\Models\Warehouse;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Single domain authority for WMS stock intake and relocation.
 *
 * Authority is SKU-level: products.stock_quantity for simple products, product_variants.stock_quantity per
 * variant for variable products. Placement rows (product_locations) are non-authoritative hints keyed by
 * (product_id, product_variant_id, location_id), one SKU per bin. Reservations are never touched here.
 * Receiving adds to the authority, transfer never changes it, initial placement assigns the creation quantity once.
 * Every mutation runs in one transaction with locks in a deterministic order (authority, then placements by id).
 */
// Parity port of App\Services\Inventory\StockOperationService (legacy app/Services/Inventory/StockOperationService.php, all lines).
// The picking_tasks, fulfillment_items and fulfillments tables arrive with the fulfillment tickets; the guards and the
// auto-allocation that read them run only once those tables exist (see B9b-inventory doc deviation 2).
class StockOperationService
{
    public function __construct(
        private ProductLocationService $placements,
        private WarehouseAccess $access,
    ) {}

    /**
     * Resolve and validate a placeable location plus its warehouse scope.
     *
     * @return array{0: Location, 1: int}
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException
     * @throws InvalidArgumentException
     */
    public function resolvePlaceableLocation(int $locationId, ?int $warehouseId = null): array
    {
        $location = Location::whereKey($locationId)->firstOrFail();

        if ($location->status !== Location::STATUS_ACTIVE) {
            throw new InvalidArgumentException(
                __('wms.stock.location_inactive', ['id' => $locationId])
            );
        }

        $type = $location->type;
        if ($type !== null && in_array($type, Location::PLACEABLE_TYPES, true) === false) {
            throw new InvalidArgumentException(
                __('wms.stock.location_unplaceable', ['id' => $locationId, 'type' => $type])
            );
        }

        // The warehouse must exist and not be soft-deleted (firstOrFail applies the SoftDeletes scope).
        $warehouse = Warehouse::whereKey($location->warehouse_id)->firstOrFail();

        if ($warehouseId !== null && (int) $warehouseId !== (int) $warehouse->id) {
            throw new InvalidArgumentException(
                __('wms.stock.location_warehouse', ['id' => $locationId, 'warehouse' => $warehouse->id, 'expected' => $warehouseId])
            );
        }

        return [$location, (int) $warehouse->id];
    }

    /**
     * @throws \Illuminate\Auth\Access\AuthorizationException renders 403.
     */
    public function authorizeStockOperation(mixed $user, int $warehouseId): void
    {
        $this->access->denyUnless($user, $warehouseId, 'inventory-adjust');
    }

    /**
     * SKU-level authority resolution (single enforcement point).
     *
     * @return array{0: Model, 1: Product, 2: ProductVariant|null}
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException
     * @throws InvalidArgumentException
     */
    public function resolveAuthority(int $productId, ?int $variantId): array
    {
        $product = Product::query()->findOrFail($productId);

        if (($product->getAttribute('item_type') ?? ItemType::PHYSICAL) === ItemType::DIGITAL) {
            throw new InvalidArgumentException(
                __('wms.stock.product_digital', ['id' => $product->id])
            );
        }

        $hasVariants = $product->variations()->exists();

        if ($variantId === null) {
            if ($hasVariants || (string) ($product->getAttribute('product_type') ?? ProductType::SIMPLE) !== (string) ProductType::SIMPLE) {
                throw new InvalidArgumentException(
                    __('wms.stock.product_variants', ['id' => $product->id])
                );
            }

            return [$product, $product, null];
        }

        $variant = ProductVariant::query()->findOrFail($variantId);

        if ((int) $variant->getAttribute('product_id') !== (int) $product->id) {
            throw new InvalidArgumentException(
                __('wms.stock.variant_mismatch', ['variant' => $variantId, 'product' => $productId])
            );
        }

        return [$variant, $product, $variant];
    }

    /**
     * @deprecated Use resolveAuthority() for SKU-level operations.
     *
     * @throws InvalidArgumentException
     */
    public function assertReceivableProduct(Product $product): void
    {
        $this->resolveAuthority((int) $product->id, null);
    }

    /**
     * Distribute a freshly created product's creation quantity to a location. Runs inside the caller's
     * (product creation) transaction. The authority is ASSIGNED from the creation quantity and the placement
     * hint is set to the same amount, so the initial units enter total stock exactly once.
     */
    public function placeInitialStock(Product $product, int $locationId, ?int $warehouseId, int $quantity, ?int $variantId = null): ProductLocation
    {
        $this->assertPositiveQuantity($quantity);

        return $this->runInTransaction(function () use ($product, $locationId, $warehouseId, $quantity, $variantId) {
            [$location, $warehouseId] = $this->lockedPlaceableLocation($locationId, $warehouseId);
            $this->resolveAuthority((int) $product->id, $variantId);

            $locked = $this->lockAuthority((int) $product->id, $variantId);
            $locked->forceFill([
                'stock_quantity' => $quantity,
                'in_stock' => ($quantity - (int) ($locked->getAttribute('reserved_quantity') ?? 0)) > 0,
            ])->save();

            $placement = $this->lockedPlacement((int) $product->id, $variantId, $location->id, $warehouseId);
            $this->placements->updateLocationQuantity($placement->id, (float) $quantity, 'initial_placement');

            ActivityAuditService::recordModel(
                $locked,
                'stock.placed',
                'inventory',
                __('activity.stock_placed', ['id' => $product->id]),
                new: [
                    'stock_quantity' => $quantity,
                    'product_variant_id' => $variantId,
                    'warehouse_id' => $warehouseId,
                    'location_id' => $location->id,
                    'placement_quantity' => $quantity,
                ],
            );

            return $placement->fresh() ?? $placement;
        });
    }

    /**
     * Record where already-counted stock physically sits (catalog backfill). Never writes the authority;
     * it only creates or raises the placement hint row. Idempotent by convergence.
     *
     * @return array{placement: ProductLocation, applied: bool, hint_quantity: float}
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException
     * @throws InvalidArgumentException
     */
    public function recordExistingPlacement(
        int $productId,
        ?int $variantId,
        int $locationId,
        ?int $warehouseId,
        int $quantity
    ): array {
        $this->assertPositiveQuantity($quantity);

        return $this->runInTransaction(function () use ($productId, $variantId, $locationId, $warehouseId, $quantity) {
            $this->resolveAuthority($productId, $variantId);

            $locked = $this->lockAuthority($productId, $variantId);
            $this->reassertAuthorityLocked($productId, $variantId);

            [$location, $resolvedWarehouseId] = $this->lockedPlaceableLocation($locationId, $warehouseId);
            $placement = $this->lockedPlacement($productId, $variantId, $location->id, $resolvedWarehouseId);

            $authorityStock = (float) ($locked->getAttribute('stock_quantity') ?? 0);
            // The hint sum MUST be a locking read (see the authority lock note in the legacy service).
            $skuHintSum = (float) ProductLocation::query()->forSku($productId, $variantId)->lockForUpdate()->sum('quantity');
            $current = (float) $placement->quantity;

            if ($current >= $quantity) {
                return ['placement' => $placement->fresh() ?? $placement, 'applied' => false, 'hint_quantity' => $current];
            }

            if ($skuHintSum - $current + $quantity > $authorityStock + 0.000001) {
                throw new InvalidArgumentException(
                    __('wms.placement.insufficient', ['required' => $quantity, 'found' => $authorityStock])
                        ." [hint_cap: sku_hints={$skuHintSum} authority={$authorityStock}]"
                );
            }

            $this->placements->updateLocationQuantity($placement->id, (float) ($quantity - $current), 'backfill_record');

            ActivityAuditService::recordModel(
                $locked,
                'stock.placement_recorded',
                'inventory',
                __('activity.stock_placement_recorded', ['id' => $productId]),
                old: ['hint_quantity' => $current, 'product_variant_id' => $variantId],
                new: [
                    'hint_quantity' => (float) $quantity,
                    'product_variant_id' => $variantId,
                    'warehouse_id' => $resolvedWarehouseId,
                    'location_id' => $location->id,
                ],
            );

            return ['placement' => $placement->fresh() ?? $placement, 'applied' => true, 'hint_quantity' => (float) $quantity];
        });
    }

    /**
     * Receive new physical stock: authority += qty, placement += qty.
     *
     * @return array{result: array<string, mixed>, replayed: bool}
     */
    public function receiveStock(
        int $productId,
        int $locationId,
        int $quantity,
        ?string $reference = null,
        ?string $idempotencyKey = null,
        ?int $variantId = null,
    ): array {
        [, $product] = $this->resolveAuthority($productId, $variantId);
        $this->assertReceivableVariant($product, $variantId);
        $this->assertPositiveQuantity($quantity);
        [, $warehouseId] = $this->resolvePlaceableLocation($locationId);

        return $this->idempotent(
            $idempotencyKey,
            InventoryOperation::OPERATION_RECEIPT,
            [
                'product_id' => $product->id,
                'product_variant_id' => $variantId,
                'warehouse_id' => $warehouseId,
                'destination_location_id' => $locationId,
                'quantity' => $quantity,
                'reference' => $reference,
            ],
            function () use ($product, $variantId, $locationId, $warehouseId, $quantity, $reference) {
                $locked = $this->lockAuthority((int) $product->id, $variantId);
                // Re-assert the authority inside the write transaction (a simple to variable transition between
                // the pre-check and the row lock must fail closed).
                $this->reassertAuthorityLocked((int) $product->id, $variantId);
                $oldStock = (int) ($locked->getAttribute('stock_quantity') ?? 0);

                $locked->forceFill([
                    'stock_quantity' => $oldStock + $quantity,
                    'in_stock' => (($oldStock + $quantity) - (int) ($locked->getAttribute('reserved_quantity') ?? 0)) > 0,
                ])->save();

                [$location] = $this->lockedPlaceableLocation($locationId, $warehouseId);
                $placement = $this->lockedPlacement((int) $product->id, $variantId, $location->id, $warehouseId);
                $this->placements->updateLocationQuantity($placement->id, (float) $quantity, 'stock_receipt');

                $this->autoAllocatePendingFulfillments($placement->fresh() ?? $placement);

                $result = $this->stockSnapshot($locked->fresh() ?? $locked, $warehouseId, $placement->fresh() ?? $placement, $quantity, $reference, $variantId);

                ActivityAuditService::recordModel(
                    $locked,
                    'stock.received',
                    'inventory',
                    __('activity.stock_received', ['id' => $product->id]),
                    old: ['stock_quantity' => $oldStock, 'product_variant_id' => $variantId],
                    new: $result,
                );

                return $result;
            }
        );
    }

    /**
     * Relocate existing stock: source -= qty, destination += qty, authority provably unchanged.
     * Same-warehouse only.
     *
     * @return array{result: array<string, mixed>, replayed: bool}
     */
    public function transferStock(
        int $productId,
        int $sourceLocationId,
        int $destinationLocationId,
        int $quantity,
        ?string $reference = null,
        ?string $idempotencyKey = null,
        ?int $variantId = null,
    ): array {
        if ($sourceLocationId === $destinationLocationId) {
            throw new InvalidArgumentException(__('wms.stock.transfer_same'));
        }

        [, $product] = $this->resolveAuthority($productId, $variantId);
        $this->assertReceivableVariant($product, $variantId);
        $this->assertPositiveQuantity($quantity);

        [, $sourceWarehouseId] = $this->resolvePlaceableLocation($sourceLocationId);
        [, $destinationWarehouseId] = $this->resolvePlaceableLocation($destinationLocationId);

        if ($sourceWarehouseId !== $destinationWarehouseId) {
            throw new InvalidArgumentException(
                __('wms.stock.transfer_cross')
            );
        }

        return $this->idempotent(
            $idempotencyKey,
            InventoryOperation::OPERATION_TRANSFER,
            [
                'product_id' => $product->id,
                'product_variant_id' => $variantId,
                'warehouse_id' => $sourceWarehouseId,
                'source_location_id' => $sourceLocationId,
                'destination_location_id' => $destinationLocationId,
                'quantity' => $quantity,
                'reference' => $reference,
            ],
            function () use ($product, $variantId, $sourceLocationId, $destinationLocationId, $sourceWarehouseId, $quantity, $reference) {
                $locked = $this->lockAuthority((int) $product->id, $variantId);
                $this->reassertAuthorityLocked((int) $product->id, $variantId);
                $stockBefore = (int) ($locked->getAttribute('stock_quantity') ?? 0);

                // The source row must already exist for THIS SKU: a transfer never creates stock.
                $source = ProductLocation::query()->forSku((int) $product->id, $variantId)
                    ->where('location_id', $sourceLocationId)
                    ->first();

                if ($source === null) {
                    throw new InvalidArgumentException(
                        __('wms.stock.no_stock', ['product' => $this->skuLabel((int) $product->id, $variantId), 'location' => $sourceLocationId])
                    );
                }

                // E-guard: an open picking task pins this placement for its operator.
                if ($this->hasOpenPickingTask($source->id, false)) {
                    throw new InvalidArgumentException(
                        __('wms.stock.transfer_open_task', ['location' => $sourceLocationId])
                    );
                }

                // E-guard (pre-task window): an unpicked fulfillment commitment pinned to this placement.
                if ($this->hasOpenCommitment($source->id)) {
                    throw new InvalidArgumentException(
                        __('wms.stock.transfer_open_commitment', ['location' => $sourceLocationId])
                    );
                }

                if ((int) $source->warehouse_id !== $sourceWarehouseId) {
                    throw new InvalidArgumentException(
                        __('wms.stock.already_placed', ['product' => $this->skuLabel((int) $product->id, $variantId), 'location' => $sourceLocationId, 'warehouse' => $source->warehouse_id])
                    );
                }

                // Variant identity guard: the source placement must belong to the selected SKU.
                if ((int) $source->product_id !== (int) $product->id || $this->variantKey($source->product_variant_id) !== $this->variantKey($variantId)) {
                    throw new InvalidArgumentException(
                        __('wms.stock.variant_mismatch', ['variant' => $variantId ?? 0, 'product' => $product->id])
                    );
                }

                $destination = $this->lockedPlacement((int) $product->id, $variantId, $destinationLocationId, $sourceWarehouseId);
                [$first, $second] = $source->id <= $destination->id
                    ? [$source, $destination]
                    : [$destination, $source];
                $first = ProductLocation::query()->whereKey($first->id)->lockForUpdate()->firstOrFail();
                $second = ProductLocation::query()->whereKey($second->id)->lockForUpdate()->firstOrFail();
                $source = $first->id === $source->id ? $first : $second;
                $destination = $first->id === $destination->id ? $first : $second;

                $available = (float) $source->quantity - (float) $source->allocated_hint;
                if ($available < $quantity) {
                    throw new InvalidArgumentException(
                        __('wms.stock.insufficient', ['location' => $sourceLocationId, 'available' => $available, 'quantity' => $quantity])
                    );
                }

                // Post-lock revalidation of the E-guards: the locked read is authoritative.
                if ($this->hasOpenPickingTask($source->id, true)) {
                    throw new InvalidArgumentException(
                        __('wms.stock.transfer_open_task', ['location' => $sourceLocationId])
                    );
                }

                if ($this->hasOpenCommitment($source->id)) {
                    throw new InvalidArgumentException(
                        __('wms.stock.transfer_open_commitment', ['location' => $sourceLocationId])
                    );
                }

                $this->placements->updateLocationQuantity($source->id, -(float) $quantity, 'stock_transfer_out');
                $this->placements->updateLocationQuantity($destination->id, (float) $quantity, 'stock_transfer_in');

                $this->autoAllocatePendingFulfillments($destination->fresh() ?? $destination);

                $stockAfter = (int) (($locked->fresh() ?? $locked)->getAttribute('stock_quantity'));
                if ($stockAfter !== $stockBefore) {
                    throw new RuntimeException(__('wms.stock.transfer_altered'));
                }

                $result = [
                    'product_id' => $product->id,
                    'product_variant_id' => $variantId,
                    'sku' => $locked->getAttribute('sku'),
                    'warehouse_id' => $sourceWarehouseId,
                    'transferred_quantity' => $quantity,
                    'stock_quantity' => $stockAfter,
                    'reserved_quantity' => (int) ($locked->getAttribute('reserved_quantity') ?? 0),
                    'available_quantity' => max(0, $stockAfter - (int) ($locked->getAttribute('reserved_quantity') ?? 0)),
                    'source_placement' => $this->placementSnapshot($source->fresh() ?? $source),
                    'destination_placement' => $this->placementSnapshot($destination->fresh() ?? $destination),
                    'reference' => $reference,
                ];

                ActivityAuditService::recordModel(
                    $locked,
                    'stock.transferred',
                    'inventory',
                    __('activity.stock_transferred', ['id' => $product->id]),
                    old: ['stock_quantity' => $stockBefore, 'product_variant_id' => $variantId],
                    new: $result,
                );

                return $result;
            }
        );
    }

    /**
     * Idempotency shell: UNIQUE(idempotency_key) is the final backstop. Completed keys replay their stored
     * result (same payload only). A duplicate insert that loses the race reloads the winner once it commits,
     * else 409s. Keyless calls execute once with no ledger row. A key is bound to the exact operation payload
     * that first completed under it; reusing it with a different payload is a 409.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{result: array<string, mixed>, replayed: bool}
     *
     * @throws ConflictHttpException
     */
    private function idempotent(?string $key, string $operation, array $attributes, Closure $work): array
    {
        $key = $key !== null ? trim($key) : null;

        if ($key === null || $key === '') {
            return ['result' => $this->runInTransaction($work), 'replayed' => false];
        }

        $completed = InventoryOperation::query()
            ->where('idempotency_key', $key)
            ->where('status', InventoryOperation::STATUS_COMPLETED)
            ->first();

        if ($completed !== null) {
            $this->assertIdempotencyBinding($completed, $operation, $attributes);

            return ['result' => $completed->result ?? [], 'replayed' => true];
        }

        try {
            return DB::transaction(function () use ($key, $operation, $attributes, $work) {
                InventoryOperation::query()->create(array_merge($attributes, [
                    'idempotency_key' => $key,
                    'operation' => $operation,
                    'status' => InventoryOperation::STATUS_PROCESSING,
                ]));

                $result = $work();

                InventoryOperation::query()->where('idempotency_key', $key)->update([
                    'status' => InventoryOperation::STATUS_COMPLETED,
                    'result' => $result,
                ]);

                return ['result' => $result, 'replayed' => false];
            });
        } catch (QueryException $e) {
            // Narrow race fallback only: our key insert collided with a concurrent writer.
            if ($this->isDuplicateKey($e) === false) {
                throw $e;
            }

            $winner = InventoryOperation::query()->where('idempotency_key', $key)->first();

            if ($winner !== null && $winner->status === InventoryOperation::STATUS_COMPLETED) {
                $this->assertIdempotencyBinding($winner, $operation, $attributes);

                return ['result' => $winner->result ?? [], 'replayed' => true];
            }

            if ($winner !== null) {
                $this->assertIdempotencyBinding($winner, $operation, $attributes);

                throw new ConflictHttpException(
                    __('wms.stock.idempotency_processing', ['key' => $key])
                );
            }

            throw $e;
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     *
     * @throws ConflictHttpException
     */
    private function assertIdempotencyBinding(InventoryOperation $existing, string $operation, array $attributes): void
    {
        $same = $existing->operation === $operation
            && (int) $existing->product_id === (int) ($attributes['product_id'] ?? 0)
            && $this->variantKey($existing->product_variant_id) === $this->variantKey($attributes['product_variant_id'] ?? null)
            && (int) ($existing->warehouse_id ?? 0) === (int) ($attributes['warehouse_id'] ?? 0)
            && (int) ($existing->source_location_id ?? 0) === (int) ($attributes['source_location_id'] ?? 0)
            && (int) ($existing->destination_location_id ?? 0) === (int) ($attributes['destination_location_id'] ?? 0)
            && (float) $existing->quantity === (float) ($attributes['quantity'] ?? 0);

        if ($same === false) {
            throw new ConflictHttpException(
                __('wms.stock.idempotency_conflict', ['key' => $existing->idempotency_key])
            );
        }
    }

    /**
     * @throws InvalidArgumentException
     */
    private function assertPositiveQuantity(int $quantity): void
    {
        if ($quantity < 1) {
            throw new InvalidArgumentException(__('message.QUANTITY_MINIMUM'));
        }
    }

    /**
     * Lock and re-validate a location inside the write transaction (TOCTOU guard for the controller pre-check).
     *
     * @return array{0: Location, 1: int}
     */
    private function lockedPlaceableLocation(int $locationId, ?int $warehouseId): array
    {
        $location = Location::query()->whereKey($locationId)->lockForUpdate()->firstOrFail();

        if ($location->status !== Location::STATUS_ACTIVE) {
            throw new InvalidArgumentException(__('wms.stock.location_inactive', ['id' => $locationId]));
        }

        if ($location->type !== null && in_array($location->type, Location::PLACEABLE_TYPES, true) === false) {
            throw new InvalidArgumentException(__('wms.stock.location_unplaceable', ['id' => $locationId, 'type' => $location->type]));
        }

        $warehouse = Warehouse::whereKey($location->warehouse_id)->firstOrFail();

        if ($warehouseId !== null && (int) $warehouseId !== (int) $warehouse->id) {
            throw new InvalidArgumentException(
                __('wms.stock.location_warehouse', ['id' => $locationId, 'warehouse' => $warehouse->id, 'expected' => $warehouseId])
            );
        }

        return [$location, (int) $warehouse->id];
    }

    /**
     * Fetch-or-create the placement row for THIS SKU, race-safe on the UNIQUE backstop, returned locked.
     * Occupancy is SKU-level (one SKU per bin) via ProductLocationService::assertLocationVacantFor.
     * Lock order everywhere: authority, location, placements.
     */
    private function lockedPlacement(int $productId, ?int $variantId, int $locationId, int $warehouseId): ProductLocation
    {
        $this->placements->assertLocationVacantFor($locationId, $productId, $variantId);

        // The existence check MUST be a locking read: under REPEATABLE-READ a plain read would miss a row
        // committed by a concurrent winner and both would insert duplicate simple rows (UNIQUE allows NULLs).
        try {
            $query = ProductLocation::query()
                ->where('product_id', $productId)
                ->where('location_id', $locationId);
            if ($variantId === null) {
                $query->whereNull('product_variant_id');
            } else {
                $query->where('product_variant_id', $variantId);
            }
            $placement = $query->lockForUpdate()->first();
            if ($placement === null) {
                $placement = ProductLocation::query()->create([
                    'product_id' => $productId,
                    'product_variant_id' => $variantId,
                    'location_id' => $locationId,
                    'warehouse_id' => $warehouseId,
                    'quantity' => 0,
                    'allocated_hint' => 0,
                ]);
            }
        } catch (QueryException $e) {
            if ($this->isDuplicateKey($e) === false) {
                throw $e;
            }

            $placement = ProductLocation::query()->forSku($productId, $variantId)
                ->where('location_id', $locationId)
                ->lockForUpdate()
                ->firstOrFail();
        }

        // Denorm guard: an existing row pinned to another warehouse means corrupt history. Fail closed.
        if ((int) $placement->warehouse_id !== $warehouseId) {
            throw new InvalidArgumentException(
                __('wms.stock.already_placed', ['product' => $this->skuLabel($productId, $variantId), 'location' => $locationId, 'warehouse' => $placement->warehouse_id])
            );
        }

        // SKU guard on the fetched row (covers the duplicate-key reload path).
        if ((int) $placement->product_id !== $productId || $this->variantKey($placement->product_variant_id) !== $this->variantKey($variantId)) {
            throw new InvalidArgumentException(
                __('wms.stock.variant_mismatch', ['variant' => $variantId ?? 0, 'product' => $productId])
            );
        }

        return ProductLocation::query()->whereKey($placement->id)->lockForUpdate()->firstOrFail();
    }

    /**
     * Lock the SKU-level authority row (Product for simple, ProductVariant for variants).
     */
    private function lockAuthority(int $productId, ?int $variantId): Model
    {
        if ($variantId !== null) {
            return ProductVariant::query()->whereKey($variantId)->lockForUpdate()->firstOrFail();
        }

        return Product::query()->whereKey($productId)->lockForUpdate()->firstOrFail();
    }

    private function variantKey(mixed $variantId): int
    {
        return $variantId === null ? 0 : (int) $variantId;
    }

    private function skuLabel(int $productId, ?int $variantId): string
    {
        return $variantId === null ? "{$productId}" : "{$productId}:V{$variantId}";
    }

    /**
     * @throws InvalidArgumentException
     */
    private function assertReceivableVariant(Product $product, ?int $variantId): void
    {
        if ($variantId === null) {
            return;
        }

        $variant = ProductVariant::query()->findOrFail($variantId);
        if ((int) $variant->getAttribute('product_id') !== (int) $product->id) {
            throw new InvalidArgumentException(
                __('wms.stock.variant_mismatch', ['variant' => $variantId, 'product' => $product->id])
            );
        }
    }

    /**
     * In-transaction authority re-assertion, called after lockAuthority while holding the authority lock.
     *
     * @throws InvalidArgumentException
     */
    private function reassertAuthorityLocked(int $productId, ?int $variantId): void
    {
        $product = Product::query()->findOrFail($productId);

        if (($product->getAttribute('item_type') ?? ItemType::PHYSICAL) === ItemType::DIGITAL) {
            throw new InvalidArgumentException(
                __('wms.stock.product_digital', ['id' => $product->id])
            );
        }

        $hasVariants = $product->variations()->exists();

        if ($variantId === null) {
            if ($hasVariants || (string) ($product->getAttribute('product_type') ?? ProductType::SIMPLE) !== (string) ProductType::SIMPLE) {
                throw new InvalidArgumentException(
                    __('wms.stock.product_variants', ['id' => $product->id])
                );
            }

            return;
        }

        $variant = ProductVariant::query()->findOrFail($variantId);
        if ((int) $variant->getAttribute('product_id') !== (int) $product->id) {
            throw new InvalidArgumentException(
                __('wms.stock.variant_mismatch', ['variant' => $variantId, 'product' => $productId])
            );
        }
    }

    /**
     * Atomic operation scope. Always opens a transaction frame (savepoint when nested) so a refusal after a
     * partial write undoes that write even when composing with a caller's transaction.
     */
    private function runInTransaction(Closure $work): mixed
    {
        return DB::transaction($work);
    }

    /**
     * MySQL error 1062 only. Anything else is rethrown, never replayed.
     */
    private function isDuplicateKey(QueryException $e): bool
    {
        $info = $e->errorInfo;

        return is_array($info) && ($info[1] ?? null) === 1062;
    }

    /**
     * An open picking task (pending/assigned/picking) pins the placement for its operator.
     * Active only once the picking_tasks table exists.
     */
    private function hasOpenPickingTask(int $placementId, bool $lock): bool
    {
        if (Schema::hasTable('picking_tasks') === false) {
            return false;
        }

        $query = DB::table('picking_tasks')
            ->where('product_location_id', $placementId)
            ->whereIn('status', ['pending', 'assigned', 'picking']);

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->exists();
    }

    /**
     * A fulfillment item with remaining quantity pinned to the placement, on a pre-pick-complete
     * (pending/picking) fulfillment. Active only once the fulfillment tables exist.
     */
    private function hasOpenCommitment(int $placementId): bool
    {
        if (Schema::hasTable('fulfillment_items') === false || Schema::hasTable('fulfillments') === false) {
            return false;
        }

        return DB::table('fulfillment_items')
            ->where('product_location_id', $placementId)
            ->whereColumn('quantity_picked', '<', 'quantity')
            ->whereIn('fulfillment_id', DB::table('fulfillments')->whereIn('status', ['pending', 'picking'])->select('id'))
            ->exists();
    }

    /**
     * @return array<string, mixed>
     */
    private function stockSnapshot(Model $authority, int $warehouseId, ProductLocation $placement, int $moved, ?string $reference, ?int $variantId = null): array
    {
        $stock = (int) ($authority->getAttribute('stock_quantity') ?? 0);
        $reserved = (int) ($authority->getAttribute('reserved_quantity') ?? 0);

        return [
            'product_id' => $placement->product_id,
            'product_variant_id' => $placement->product_variant_id !== null ? (int) $placement->product_variant_id : $variantId,
            'sku' => $authority->getAttribute('sku'),
            'warehouse_id' => $warehouseId,
            'received_quantity' => $moved,
            'stock_quantity' => $stock,
            'reserved_quantity' => $reserved,
            'available_quantity' => max(0, $stock - $reserved),
            'in_stock' => (bool) $authority->getAttribute('in_stock'),
            'placement' => $this->placementSnapshot($placement),
            'reference' => $reference,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function placementSnapshot(ProductLocation $placement): array
    {
        return [
            'id' => $placement->id,
            'product_id' => $placement->product_id,
            'product_variant_id' => $placement->product_variant_id !== null ? (int) $placement->product_variant_id : null,
            'location_id' => $placement->location_id,
            'warehouse_id' => $placement->warehouse_id,
            'quantity' => (float) $placement->quantity,
            'allocated_hint' => (float) $placement->allocated_hint,
        ];
    }

    /**
     * Auto-assign pending unallocated fulfillment items for this SKU in this warehouse.
     * Dormant until the fulfillment tables exist (returns 0).
     */
    public function autoAllocatePendingFulfillments(ProductLocation $placement): int
    {
        if (Schema::hasTable('fulfillment_items') === false || Schema::hasTable('fulfillments') === false) {
            return 0;
        }

        $itemsQuery = DB::table('fulfillment_items')
            ->where('product_id', $placement->product_id)
            ->whereNull('product_location_id')
            ->whereIn('status', ['pending', 'picking'])
            ->whereIn('fulfillment_id', DB::table('fulfillments')
                ->where('warehouse_id', $placement->warehouse_id)
                ->whereIn('status', ['pending', 'picking'])
                ->select('id'));

        if ($placement->product_variant_id === null) {
            $itemsQuery->whereNull('product_variant_id');
        } else {
            $itemsQuery->where('product_variant_id', $placement->product_variant_id);
        }

        $items = $itemsQuery->orderBy('id')->lockForUpdate()->get();

        if ($items->isEmpty()) {
            return 0;
        }

        // All placeable locations for this SKU in the warehouse, ordered by priority then quantity.
        $allPlacements = ProductLocation::query()
            ->forSku((int) $placement->product_id, $placement->product_variant_id !== null ? (int) $placement->product_variant_id : null)
            ->where('product_locations.warehouse_id', (int) $placement->warehouse_id)
            ->whereHas('location', fn ($q) => $q->placeable())
            ->join('locations', 'product_locations.location_id', '=', 'locations.id')
            ->orderBy('locations.priority', 'desc')
            ->orderBy('product_locations.quantity', 'desc')
            ->select('product_locations.*')
            ->get();

        $now = now();
        $count = 0;
        foreach ($items as $item) {
            $remaining = (float) $item->quantity - (float) $item->quantity_picked;
            if ($remaining <= 0) {
                DB::table('fulfillment_items')->where('id', $item->id)->update(['product_location_id' => $placement->id, 'updated_at' => $now]);
                $count++;

                continue;
            }

            // A single placement that can fully satisfy the remaining quantity wins.
            $sufficientPlacement = $allPlacements->first(fn ($p) => $p->availableQuantity() >= $remaining);
            if ($sufficientPlacement !== null) {
                DB::table('fulfillment_items')->where('id', $item->id)->update(['product_location_id' => $sufficientPlacement->id, 'updated_at' => $now]);
                $count++;

                Log::info('Fulfillment item auto-assigned to sufficient location on stock movement', [
                    'fulfillment_item_id' => $item->id,
                    'fulfillment_id' => $item->fulfillment_id,
                    'product_location_id' => $sufficientPlacement->id,
                    'location_id' => $sufficientPlacement->location_id,
                    'warehouse_id' => $placement->warehouse_id,
                ]);

                continue;
            }

            // No single location suffices: distribute across locations with available stock.
            $toAllocate = $remaining;
            $firstAssigned = false;
            foreach ($allPlacements as $p) {
                $avail = max(0, $p->availableQuantity());
                if ($avail <= 0) {
                    continue;
                }
                $qtyFromThisLoc = min($avail, $toAllocate);
                if ($firstAssigned === false) {
                    DB::table('fulfillment_items')->where('id', $item->id)->update([
                        'product_location_id' => $p->id,
                        'quantity' => $qtyFromThisLoc,
                        'updated_at' => $now,
                    ]);
                    $firstAssigned = true;
                    $count++;
                } else {
                    $this->insertSplitItem($item, $p->id, $qtyFromThisLoc);
                    $count++;
                }

                Log::info('Fulfillment item split across location on stock movement', [
                    'fulfillment_item_id' => $item->id,
                    'fulfillment_id' => $item->fulfillment_id,
                    'product_location_id' => $p->id,
                    'allocated_quantity' => $qtyFromThisLoc,
                    'warehouse_id' => $placement->warehouse_id,
                ]);

                $toAllocate -= $qtyFromThisLoc;
                if ($toAllocate <= 0) {
                    break;
                }
            }

            if ($firstAssigned === false) {
                // All locations have 0 available: assign the highest-priority placement or the destination.
                $bestPlacement = $allPlacements->first() ?? $placement;
                DB::table('fulfillment_items')->where('id', $item->id)->update(['product_location_id' => $bestPlacement->id, 'updated_at' => $now]);
                $count++;
            } elseif ($toAllocate > 0) {
                // The remainder beyond all placement capacity becomes a new pending item on the destination placement.
                $this->insertSplitItem($item, $placement->id, $toAllocate);
                $count++;
            }
        }

        return $count;
    }

    private function insertSplitItem(object $item, int $placementId, float $quantity): void
    {
        DB::table('fulfillment_items')->insert([
            'fulfillment_id' => $item->fulfillment_id,
            'order_item_id' => $item->order_item_id,
            'product_id' => $item->product_id,
            'product_variant_id' => $item->product_variant_id,
            'product_location_id' => $placementId,
            'quantity' => $quantity,
            'quantity_picked' => 0,
            'status' => $item->status,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
