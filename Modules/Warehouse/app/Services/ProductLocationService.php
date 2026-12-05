<?php

namespace Modules\Warehouse\Services;

use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Modules\Product\Models\Product;
use Modules\Product\Models\ProductVariant;
use Modules\Warehouse\Models\Location;
use Modules\Warehouse\Models\ProductLocation;
use RuntimeException;

// Parity port of App\Services\Fulfillment\ProductLocationService (legacy app/Services/Fulfillment/ProductLocationService.php, all lines).
class ProductLocationService
{
    /**
     * Verify placement hints against central stock (SKU-level).
     * A monitor, never a throwing gate: returns false on drift.
     */
    public function syncWithStock(int $productId, ?int $variantId = null): bool
    {
        return DB::transaction(function () use ($productId, $variantId) {
            if ($variantId !== null) {
                $authority = ProductVariant::where('id', $variantId)
                    ->lockForUpdate()
                    ->firstOrFail();
                $totalInLocations = ProductLocation::where('product_id', $productId)
                    ->where('product_variant_id', $variantId)
                    ->sum('quantity');
            } else {
                $authority = Product::where('id', $productId)
                    ->lockForUpdate()
                    ->firstOrFail();

                $totalInLocations = ProductLocation::where('product_id', $productId)
                    ->whereNull('product_variant_id')
                    ->sum('quantity');
            }

            $stockQuantity = $authority->getAttribute('stock_quantity');

            if ($totalInLocations > $stockQuantity) {
                Log::warning('Product location quantity exceeds stock (drift monitor)', [
                    'product_id' => $productId,
                    'product_variant_id' => $variantId,
                    'stock_quantity' => $stockQuantity,
                    'total_in_locations' => $totalInLocations,
                ]);

                return false;
            }

            Log::info('Product location sync validated', [
                'product_id' => $productId,
                'product_variant_id' => $variantId,
                'stock_quantity' => $stockQuantity,
                'total_in_locations' => $totalInLocations,
            ]);

            return true;
        });
    }

    /**
     * Allocate a product from the best available locations (SKU-level), reading placement hints
     * from active, placeable locations only. Never mutates central inventory.
     *
     * @return array<int, array<string, mixed>>
     */
    public function allocateFromLocations(
        int $productId,
        float $requiredQuantity,
        ?int $warehouseId = null,
        ?int $variantId = null
    ): array {
        $query = ProductLocation::where('product_locations.product_id', $productId)
            ->whereHas('location', fn ($q) => $q->placeable())
            ->hasStock();

        if ($variantId === null) {
            $query->whereNull('product_locations.product_variant_id');
        } else {
            $query->where('product_locations.product_variant_id', $variantId);
        }

        if ($warehouseId) {
            $query->where('product_locations.warehouse_id', $warehouseId);
        }

        $locations = $query
            ->with('location')
            ->join('locations', 'product_locations.location_id', '=', 'locations.id')
            ->orderBy('locations.priority', 'desc')
            ->orderBy('product_locations.quantity', 'desc')
            ->select('product_locations.*')
            ->get();

        $allocations = [];
        $remaining = $requiredQuantity;

        foreach ($locations as $productLocation) {
            if ($remaining <= 0) {
                break;
            }

            $this->assertConsistent($productLocation);

            $available = $productLocation->availableQuantity();
            $toAllocate = min($available, $remaining);

            if ($toAllocate > 0) {
                $allocations[] = [
                    'product_location_id' => $productLocation->id,
                    'location_id' => $productLocation->location_id,
                    'location_code' => $productLocation->location->code,
                    'warehouse_id' => $productLocation->warehouse_id,
                    'available' => $available,
                    'allocated' => $toAllocate,
                ];

                $remaining -= $toAllocate;
            }
        }

        if ($remaining > 0) {
            throw new Exception(
                __('wms.placement.insufficient', ['required' => $requiredQuantity, 'found' => ($requiredQuantity - $remaining)])
            );
        }

        return $allocations;
    }

    /**
     * Suggest placement hints for a warehouse. Thin alias so pickers and retry paths share one entry point.
     *
     * @return array<int, array<string, mixed>>
     */
    public function suggestForWarehouse(int $productId, float $requiredQuantity, int $warehouseId, ?int $variantId = null): array
    {
        return $this->allocateFromLocations($productId, $requiredQuantity, $warehouseId, $variantId);
    }

    /**
     * Occupied-location policy (single shared enforcement point): one SKU per location. Zero-quantity rows
     * are retained history and do not occupy. Call inside the caller's write transaction before any write.
     *
     * @throws InvalidArgumentException with wms.stock.location_occupied.
     */
    public function assertLocationVacantFor(int $locationId, int $productId, ?int $variantId = null): Location
    {
        $location = Location::query()->whereKey($locationId)->lockForUpdate()->firstOrFail();

        // The occupancy read MUST lock (FOR UPDATE): under REPEATABLE-READ a plain read would miss a placement
        // committed by a concurrent receiver blocked on the location lock.
        $occupant = ProductLocation::query()
            ->where('location_id', $location->id)
            ->where(function ($q) {
                $q->where('quantity', '>', 0)->orWhere('allocated_hint', '>', 0);
            })
            ->lockForUpdate()
            ->get()
            ->first(fn (ProductLocation $p) => (int) $p->product_id !== $productId || ((int) ($p->product_variant_id ?? 0) !== (int) ($variantId ?? 0)));

        if ($occupant !== null) {
            $occupantLabel = $occupant->product_variant_id ? "{$occupant->product_id}:V{$occupant->product_variant_id}" : "{$occupant->product_id}";
            $requestLabel = $variantId ? "{$productId}:V{$variantId}" : "{$productId}";
            throw new InvalidArgumentException(
                __('wms.stock.location_occupied', ['location' => $locationId, 'occupant' => $occupantLabel, 'product' => $requestLabel])
            );
        }

        return $location;
    }

    /**
     * @throws RuntimeException when product_locations.warehouse_id disagrees with locations.warehouse_id.
     */
    public function assertConsistent(ProductLocation $productLocation): void
    {
        $locationWarehouse = $productLocation->location->warehouse_id
            ?? Location::whereKey($productLocation->location_id)->value('warehouse_id');

        if ($locationWarehouse !== null && (int) $locationWarehouse !== (int) $productLocation->warehouse_id) {
            throw new RuntimeException(
                __('wms.placement.mismatch', ['id' => $productLocation->id, 'warehouse' => $productLocation->warehouse_id, 'location' => $locationWarehouse])
            );
        }
    }

    /**
     * Update a location quantity (with validation).
     */
    public function updateLocationQuantity(
        int $productLocationId,
        float $delta,
        string $reason = 'manual_adjustment'
    ): void {
        DB::transaction(function () use ($productLocationId, $delta, $reason) {
            $productLocation = ProductLocation::lockForUpdate()->findOrFail($productLocationId);

            $newQuantity = (float) $productLocation->quantity + $delta;

            if ($newQuantity < 0) {
                throw new Exception(__('wms.placement.negative'));
            }

            if ($newQuantity < (float) $productLocation->allocated_hint) {
                throw new Exception(
                    __('wms.placement.below_hint', ['hint' => $productLocation->allocated_hint])
                );
            }

            $oldQuantity = (float) $productLocation->quantity;
            $productLocation->update(['quantity' => $newQuantity]);

            Log::info('Product location quantity updated', [
                'product_location_id' => $productLocationId,
                'old_quantity' => $oldQuantity,
                'delta' => $delta,
                'new_quantity' => $newQuantity,
                'reason' => $reason,
            ]);

            $this->syncWithStock($productLocation->product_id, $productLocation->product_variant_id !== null ? (int) $productLocation->product_variant_id : null);
        });
    }
}
