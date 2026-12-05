<?php

namespace Modules\Warehouse\Services;

use App\Models\ProductBarcode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Product\Models\Product;
use Modules\Product\Models\ProductVariant;
use Modules\Warehouse\Models\Location;
use Modules\Warehouse\Models\ProductLocation;

// Parity port of App\Services\Warehouse\BarcodeScanService (legacy app/Services/Warehouse/BarcodeScanService.php, all lines).
// scanPackage() reads the packages and fulfillments tables, which arrive with the fulfillment tickets;
// until then it returns null (see B9b-barcode doc deviation 1).
class BarcodeScanService
{
    private const LOCATION_PREFIXES = [
        'LOC-', 'BIN-', 'ZONE-', 'AISLE-', 'SHELF-', 'RACK-', 'PICK-', 'BULK-',
    ];

    private const PACKAGE_PREFIXES = [
        'PKG-', 'PACKAGE-', 'SHP-', 'TRACK-',
    ];

    /**
     * Heuristic type detection from the raw barcode string, no database round-trips.
     *
     * @return 'product'|'location'|'package'|null
     */
    public function detectProbableType(string $code): ?string
    {
        $code = trim($code);
        if ($code === '') {
            return null;
        }

        $upper = strtoupper($code);

        foreach (self::LOCATION_PREFIXES as $prefix) {
            if (str_starts_with($upper, $prefix)) {
                return 'location';
            }
        }

        if (preg_match('/^[A-Z]{1,3}-\d{1,4}(-\d{1,4})*$/i', $code) === 1) {
            return 'location';
        }

        foreach (self::PACKAGE_PREFIXES as $prefix) {
            if (str_starts_with($upper, $prefix)) {
                return 'package';
            }
        }

        if (ctype_digit($code) && in_array(strlen($code), [8, 12, 13, 14], true)) {
            return 'product';
        }

        return null;
    }

    /**
     * Resolve a barcode with optional type targeting and heuristic routing.
     *
     * @return array{kind: string, detected_by: string, data: array<string, mixed>}|null
     */
    public function scan(string $code, ?string $type = null, ?int $warehouseId = null): ?array
    {
        $code = trim($code);
        if ($code === '') {
            return null;
        }

        $normalizedType = $type !== null ? strtolower(trim($type)) : null;
        if ($normalizedType === 'auto' || $normalizedType === '') {
            $normalizedType = null;
        }

        if ($normalizedType !== null) {
            return match ($normalizedType) {
                'location' => $this->wrap('location', 'explicit', $this->scanLocation($code, $warehouseId)),
                'product', 'variant' => $this->wrap('product', 'explicit', $this->scanProduct($code, $warehouseId)),
                'package' => $this->wrap('package', 'explicit', $this->scanPackage($code)),
                default => null,
            };
        }

        $probable = $this->detectProbableType($code);

        if ($probable === 'product') {
            return $this->tryInOrder($code, $warehouseId, ['product', 'location', 'package'], 'pattern', 'fallback');
        }

        if ($probable === 'location') {
            return $this->tryInOrder($code, $warehouseId, ['location', 'product', 'package'], 'pattern', 'fallback');
        }

        if ($probable === 'package') {
            return $this->tryInOrder($code, $warehouseId, ['package', 'location', 'product'], 'pattern', 'fallback');
        }

        return $this->tryInOrder($code, $warehouseId, ['location', 'product', 'package'], 'lookup', 'lookup');
    }

    /**
     * @param  array<string, mixed>|null  $data
     * @return array{kind: string, detected_by: string, data: array<string, mixed>}|null
     */
    private function wrap(string $kind, string $detectedBy, ?array $data): ?array
    {
        return $data === null ? null : ['kind' => $kind, 'detected_by' => $detectedBy, 'data' => $data];
    }

    /**
     * @param  array<int, string>  $order
     * @return array{kind: string, detected_by: string, data: array<string, mixed>}|null
     */
    private function tryInOrder(string $code, ?int $warehouseId, array $order, string $firstBy, string $laterBy): ?array
    {
        foreach ($order as $i => $kind) {
            $data = match ($kind) {
                'location' => $this->scanLocation($code, $warehouseId),
                'product' => $this->scanProduct($code, $warehouseId),
                default => $this->scanPackage($code),
            };
            if ($data !== null) {
                return ['kind' => $kind, 'detected_by' => $i === 0 ? $firstBy : $laterBy, 'data' => $data];
            }
        }

        return null;
    }

    /**
     * Targeted location scan with placements.
     *
     * @return array<string, mixed>|null
     */
    public function scanLocation(string $code, ?int $warehouseId = null): ?array
    {
        $baseQuery = Location::with([
            'warehouse:id,code,name',
            'productLocations' => function ($q) {
                $q->with([
                    'product:id,name,sku,price',
                    'variant:id,sku,product_id',
                ])->where('quantity', '>', 0);
            },
        ]);

        if ($warehouseId !== null) {
            $baseQuery->where('warehouse_id', $warehouseId);
        }

        $location = (clone $baseQuery)->where('barcode', $code)->first();

        if ($location === null) {
            $location = (clone $baseQuery)->where('code', $code)->first();
        }

        if ($location === null) {
            return null;
        }

        $storedItems = [];
        foreach ($location->productLocations as $pl) {
            $sku = $pl->variant?->getAttribute('sku') ?? $pl->product?->getAttribute('sku') ?? 'UNKNOWN';
            $name = $pl->product?->getAttribute('name') ?? 'Unknown Product';
            $storedItems[] = [
                'placement_id' => $pl->id,
                'product_id' => $pl->product_id,
                'product_variant_id' => $pl->product_variant_id,
                'sku' => $sku,
                'name' => $name,
                'quantity' => (float) $pl->quantity,
                'allocated_hint' => (float) $pl->allocated_hint,
                'available_quantity' => $pl->availableQuantity(),
            ];
        }

        $warehouse = $location->warehouse;

        return [
            'id' => $location->id,
            'code' => $location->code,
            'name' => $location->name,
            'barcode' => $location->barcode,
            'type' => $location->type,
            'status' => $location->status,
            'priority' => (int) $location->priority,
            'warehouse_id' => $location->warehouse_id,
            'warehouse' => [
                'id' => $warehouse->id,
                'code' => $warehouse->code,
                'name' => $warehouse->name,
            ],
            'stored_items_count' => count($storedItems),
            'stored_items' => $storedItems,
        ];
    }

    /**
     * Targeted product/variant scan with current warehouse placements.
     *
     * @return array<string, mixed>|null
     */
    public function scanProduct(string $code, ?int $warehouseId = null): ?array
    {
        $barcodeRow = ProductBarcode::query()
            ->where(function ($query) use ($code) {
                $query->where('piece_barcode', $code)->orWhere('carton_barcode', $code);
            })
            ->with('product')->first();

        if ($barcodeRow !== null && $barcodeRow->product !== null) {
            $kind = $barcodeRow->getAttribute('piece_barcode') === $code ? 'piece' : 'carton';

            return $this->formatProductPayload(
                $barcodeRow->product,
                null,
                $warehouseId,
                $kind,
                $barcodeRow->getAttribute('pieces_per_carton')
            );
        }

        $variant = ProductVariant::where('sku', $code)->with('product')->first();
        if ($variant !== null) {
            return $this->formatProductPayload($variant->product, $variant, $warehouseId);
        }

        $product = Product::where('sku', $code)->first();
        if ($product !== null) {
            return $this->formatProductPayload($product, null, $warehouseId);
        }

        if (ctype_digit($code)) {
            $id = (int) $code;
            $productById = Product::find($id);
            if ($productById !== null) {
                return $this->formatProductPayload($productById, null, $warehouseId);
            }

            $variantById = ProductVariant::with('product')->find($id);
            if ($variantById !== null) {
                return $this->formatProductPayload($variantById->product, $variantById, $warehouseId);
            }
        }

        return null;
    }

    /**
     * Targeted package scan.
     *
     * @return array<string, mixed>|null
     */
    public function scanPackage(string $code): ?array
    {
        if (Schema::hasTable('packages') === false) {
            return null;
        }

        $package = DB::table('packages')
            ->where('barcode', $code)
            ->orWhere('package_number', $code)
            ->first();

        if ($package === null) {
            return null;
        }

        $fulfillment = Schema::hasTable('fulfillments') && $package->fulfillment_id !== null
            ? DB::table('fulfillments')
                ->where('id', $package->fulfillment_id)
                ->first(['id', 'fulfillment_number', 'status', 'warehouse_id'])
            : null;

        return [
            'id' => $package->id,
            'package_number' => $package->package_number,
            'barcode' => $package->barcode,
            'status' => $package->status,
            'fulfillment_id' => $package->fulfillment_id,
            'fulfillment' => $fulfillment !== null ? [
                'id' => $fulfillment->id,
                'fulfillment_number' => $fulfillment->fulfillment_number,
                'status' => $fulfillment->status,
                'warehouse_id' => $fulfillment->warehouse_id,
            ] : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatProductPayload(?Model $product, ?Model $variant, ?int $warehouseId, ?string $barcodeType = null, ?int $piecesPerCarton = null): array
    {
        $productId = $variant !== null ? $variant->getAttribute('product_id') : $product?->getKey();
        $variantId = $variant?->getKey();
        $sku = (string) ($variant !== null ? $variant->getAttribute('sku') : $product?->getAttribute('sku'));
        $name = (string) ($product?->getAttribute('name') ?? 'Unknown');
        $price = (float) ($variant?->getAttribute('price') ?? $product?->getAttribute('price') ?? 0);

        $stock = (int) ($variant?->getAttribute('stock_quantity') ?? $product?->getAttribute('stock_quantity') ?? 0);
        $reserved = (int) ($variant?->getAttribute('reserved_quantity') ?? $product?->getAttribute('reserved_quantity') ?? 0);
        $available = max(0, $stock - $reserved);

        $placements = [];
        if ($productId) {
            $query = ProductLocation::forSku((int) $productId, $variantId)
                ->with('location:id,code,name,type,status,priority')
                ->where('quantity', '>', 0);

            if ($warehouseId !== null) {
                $query->where('warehouse_id', $warehouseId);
            }

            foreach ($query->get() as $pl) {
                $location = $pl->location;
                $placements[] = [
                    'placement_id' => $pl->id,
                    'location_id' => $pl->location_id,
                    'location_code' => $location->code,
                    'location_name' => $location->name,
                    'location_type' => $location->type,
                    'quantity' => (float) $pl->quantity,
                    'allocated_hint' => (float) $pl->allocated_hint,
                    'available_quantity' => $pl->availableQuantity(),
                ];
            }
        }

        return [
            'product_id' => $productId,
            'product_variant_id' => $variantId,
            'is_variant' => $variant !== null,
            'sku' => $sku,
            'name' => $name,
            'price' => $price,
            'product_type' => $product?->getAttribute('product_type') ?? 'simple',
            'stock_quantity' => $stock,
            'reserved_quantity' => $reserved,
            'available_quantity' => $available,
            'barcode_type' => $barcodeType,
            'pieces_per_carton' => $barcodeType !== null ? $piecesPerCarton : null,
            'warehouse_id' => $warehouseId,
            'placements_count' => count($placements),
            'placements' => $placements,
        ];
    }
}
