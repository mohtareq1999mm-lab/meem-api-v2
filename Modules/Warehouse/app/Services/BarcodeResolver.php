<?php

namespace Modules\Warehouse\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Order\Models\Order;
use Modules\Product\Models\Product;
use Modules\Product\Models\ProductVariant;
use Modules\Warehouse\Exceptions\UnknownBarcodeException;
use Modules\Warehouse\Models\Fulfillment;
use Modules\Warehouse\Models\Location;
use Modules\Warehouse\Models\Package;

/**
 * Parity port of App\Services\Warehouse\BarcodeResolver (legacy app/Services/Warehouse/BarcodeResolver.php lines 1-120).
 *
 * Phase 7: single barcode/identity resolution layer.
 *
 * Answers WHAT (product/variant SKU), WHERE (location barcode/code),
 * WHICH ORDER (order_number), WHICH FULFILLMENT (fulfillment_number).
 * Package/shipment kinds are added in P10/P11 when those tables exist.
 * Never encodes mutable location into product identity.
 */
class BarcodeResolver
{
    /**
     * @return array{kind: string, id: int|string, label: string}
     *
     * @throws UnknownBarcodeException
     */
    public function resolve(string $code, ?int $warehouseId = null): array
    {
        $code = trim($code);
        if ($code === '') {
            throw new UnknownBarcodeException('empty');
        }

        // WHERE - location barcode first, then warehouse-scoped code.
        $locationQuery = Location::where('barcode', $code);
        if ($warehouseId !== null) {
            $locationQuery->where('warehouse_id', $warehouseId);
        }
        $location = $locationQuery->first();
        if (! $location && $warehouseId !== null) {
            $location = Location::where('warehouse_id', $warehouseId)->where('code', $code)->first();
        }
        if (! $location) {
            $location = Location::where('code', $code)->first();
        }
        if ($location) {
            return ['kind' => 'location', 'id' => $location->id, 'label' => $location->code];
        }

        // WHAT - product / variant SKU (exact match), or primary key ID if numeric.
        try {
            return $this->resolveProduct($code);
        } catch (UnknownBarcodeException) {
            // Continue down to fulfillment / package / order
        }

        // WHICH FULFILLMENT / WHICH ORDER / WHICH PACKAGE.
        $fulfillment = Fulfillment::where('fulfillment_number', $code)->first();
        if ($fulfillment) {
            return ['kind' => 'fulfillment', 'id' => $fulfillment->id, 'label' => $fulfillment->fulfillment_number];
        }
        $package = Package::where('barcode', $code)->orWhere('package_number', $code)->first();
        if ($package) {
            return ['kind' => 'package', 'id' => $package->id, 'label' => $package->barcode ?? $package->package_number];
        }
        $order = Order::where('order_number', $code)->first();
        if ($order) {
            return ['kind' => 'order', 'id' => $order->id, 'label' => (string) $order->order_number];
        }

        throw new UnknownBarcodeException($code);
    }

    /**
     * Resolve WHAT specifically: by SKU or by primary key ID.
     *
     * @return array{kind: string, id: int|string, label: string}
     *
     * @throws UnknownBarcodeException
     */
    public function resolveProduct(string $code): array
    {
        $code = trim($code);
        if ($code === '') {
            throw new UnknownBarcodeException('empty');
        }

        $product = Product::where('sku', $code)->first();
        if (! $product && ctype_digit($code)) {
            $product = Product::find((int) $code);
        }
        if (! $product && Schema::hasTable('product_barcodes')) {
            // The legacy piece/carton barcode table has no v2 model; the probe keeps the
            // lookup identical where the table exists (see the ticket doc, deviation D3).
            $barcodeRow = DB::table('product_barcodes')
                ->where('piece_barcode', $code)
                ->orWhere('carton_barcode', $code)
                ->first();
            if ($barcodeRow && isset($barcodeRow->product_id)) {
                $product = Product::find((int) $barcodeRow->product_id);
            }
        }
        if ($product) {
            return ['kind' => 'product', 'id' => $product->id, 'label' => (string) $product->sku];
        }

        $variant = ProductVariant::where('sku', $code)->first();
        if (! $variant && ctype_digit($code)) {
            $variant = ProductVariant::find((int) $code);
        }
        if ($variant) {
            return [
                'kind' => 'variant',
                'id' => $variant->id,
                'label' => (string) $variant->sku,
                'product_id' => $variant->product_id ?? null,
            ];
        }

        throw new UnknownBarcodeException($code);
    }
}
