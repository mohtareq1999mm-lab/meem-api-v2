<?php

namespace Modules\Warehouse\Services;

use Illuminate\Database\Eloquent\Collection;
use Modules\Warehouse\Models\Location;
use Modules\Warehouse\Models\ProductLocation;
use Throwable;

// Parity port of App\Services\Fulfillment\LocationOccupancyService (all lines).
class LocationOccupancyService
{
    public function __construct(
        private WarehouseAccess $access
    ) {}

    /**
     * Categorizes bins into empty, occupied (with product and variant details) and not_found.
     *
     * @param  array<int>  $locationIds
     * @return array{empty: array<int, array<string, mixed>>, occupied: array<int, array<string, mixed>>, not_found: array<int>}
     */
    public function checkOccupancy(array $locationIds, ?int $warehouseId = null, mixed $user = null): array
    {
        if ($locationIds === []) {
            return ['empty' => [], 'occupied' => [], 'not_found' => []];
        }

        $query = Location::query()->whereIn('id', $locationIds);

        if ($user !== null) {
            $isGlobalManager = false;
            try {
                $isGlobalManager = method_exists($user, 'hasPermissionTo') && $user->hasPermissionTo('manage-warehouse', 'api');
            } catch (Throwable) {
                $isGlobalManager = false;
            }

            if ($isGlobalManager === false) {
                $home = $this->access->warehouseIdFor($user);
                if ($home !== null) {
                    $query->where('warehouse_id', $home);
                }
            }
        }

        if ($warehouseId !== null) {
            $query->where('warehouse_id', $warehouseId);
        }

        $locations = $query
            ->with([
                'productLocations' => function ($q) {
                    $q->where(function ($sub) {
                        $sub->where('quantity', '>', 0)
                            ->orWhere('allocated_hint', '>', 0);
                    })->with([
                        'product:id,name,slug,sku,product_type,status',
                        'variant.attributeProducts.attributeValue.attribute',
                    ]);
                },
            ])
            ->get()
            ->keyBy('id');

        $empty = [];
        $occupied = [];
        $notFoundIds = array_values(array_diff($locationIds, $locations->keys()->all()));

        foreach ($locations as $location) {
            $activePlacements = $location->productLocations;

            if ($activePlacements->isEmpty()) {
                $empty[] = $this->formatEmptyLocation($location);

                continue;
            }

            $totalQuantity = (float) $activePlacements->sum('quantity');

            if ($totalQuantity <= 0) {
                $empty[] = $this->formatEmptyLocation($location);

                continue;
            }

            $occupied[] = $this->formatOccupiedLocation($location, $activePlacements, $totalQuantity);
        }

        return ['empty' => $empty, 'occupied' => $occupied, 'not_found' => $notFoundIds];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatEmptyLocation(Location $location): array
    {
        return [
            'id' => $location->id,
            'warehouse_id' => $location->warehouse_id,
            'code' => $location->code,
            'barcode' => $location->barcode,
            'name' => $location->name,
            'type' => $location->type,
            'status' => $location->status,
        ];
    }

    /**
     * @param  Collection<int, ProductLocation>  $placements
     * @return array<string, mixed>
     */
    private function formatOccupiedLocation(Location $location, Collection $placements, float $totalQuantity): array
    {
        $products = $placements->map(function (ProductLocation $p): array {
            $product = $p->product;
            $variant = $p->variant;

            $variantData = null;
            if ($variant !== null) {
                $attributes = [];
                foreach ($variant->getRelation('attributeProducts') as $ap) {
                    $av = $ap->getRelation('attributeValue');
                    if ($av === null) {
                        continue;
                    }
                    $attr = $av->attribute;

                    $attrName = null;
                    if ($attr !== null) {
                        $trans = $attr->getTranslations('name');
                        $attrName = $trans[app()->getLocale()] ?? ($trans['en'] ?? (count($trans) > 0 ? reset($trans) : null));
                        if ($attrName === null || $attrName === '') {
                            $attrName = $attr->getAttribute('name') ?: $attr->getAttribute('slug');
                        }
                        if (is_array($attrName)) {
                            $attrName = $attrName[app()->getLocale()] ?? ($attrName['en'] ?? reset($attrName));
                        }
                    }

                    $transValue = $av->getTranslations('value');
                    $val = $transValue[app()->getLocale()] ?? ($transValue['en'] ?? (count($transValue) > 0 ? reset($transValue) : null));
                    if ($val === null || $val === '') {
                        $val = $av->getAttribute('value') ?: $av->getAttribute('name');
                    }
                    if (is_array($val)) {
                        $val = $val[app()->getLocale()] ?? ($val['en'] ?? reset($val));
                    }

                    $attributes[] = [
                        'name' => (string) ($attrName ?: ''),
                        'value' => (string) ($val ?: ''),
                        'attribute_id' => $attr?->id,
                        'attribute_value_id' => $av->id,
                    ];
                }

                $variantData = [
                    'id' => $variant->getKey(),
                    'sku' => $variant->getAttribute('sku'),
                    'price' => $variant->getAttribute('price') !== null ? (float) $variant->getAttribute('price') : null,
                    'sale_price' => $variant->getAttribute('sale_price') !== null ? (float) $variant->getAttribute('sale_price') : null,
                    'stock_quantity' => $variant->getAttribute('stock_quantity') !== null ? (int) $variant->getAttribute('stock_quantity') : (int) $variant->getAttribute('quantity'),
                    'attributes' => $attributes,
                ];
            }

            return [
                'placement_id' => $p->id,
                'product_id' => $p->product_id,
                'product_name' => $product?->getAttribute('name'),
                'product_slug' => $product?->getAttribute('slug'),
                'product_sku' => $product?->getAttribute('sku'),
                'quantity' => (float) $p->quantity,
                'allocated_hint' => (float) $p->allocated_hint,
                'available_quantity' => $p->availableQuantity(),
                'has_variant' => $p->product_variant_id !== null,
                'variant' => $variantData,
            ];
        })->values()->all();

        return [
            'id' => $location->id,
            'warehouse_id' => $location->warehouse_id,
            'code' => $location->code,
            'barcode' => $location->barcode,
            'name' => $location->name,
            'type' => $location->type,
            'status' => $location->status,
            'total_quantity' => $totalQuantity,
            'products_count' => count($products),
            'products' => $products,
        ];
    }
}
