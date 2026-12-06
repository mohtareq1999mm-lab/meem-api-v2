<?php

// B9c2: the fulfillment transition owner plus the barcode resolver and the two picking exceptions.
// Legacy sources: app/Services/Fulfillment/FulfillmentTransition.php (74), app/Services/Warehouse/
// BarcodeResolver.php (120), app/Exceptions/{PickingValidationException,UnknownBarcodeException}.php.

use App\Enums\ItemType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Order\Models\Order;
use Modules\Product\Models\Product;
use Modules\Product\Models\ProductVariant;
use Modules\Users\Models\User;
use Modules\Warehouse\Exceptions\PickingValidationException;
use Modules\Warehouse\Exceptions\UnknownBarcodeException;
use Modules\Warehouse\Models\Fulfillment;
use Modules\Warehouse\Models\Location;
use Modules\Warehouse\Models\Package;
use Modules\Warehouse\Models\Warehouse;
use Modules\Warehouse\Services\BarcodeResolver;
use Modules\Warehouse\Services\FulfillmentTransition;

uses(RefreshDatabase::class);

function ftrWarehouse(): Warehouse
{
    static $n = 0;
    $n++;

    return Warehouse::create(['code' => "FTW{$n}", 'name' => "Transition warehouse {$n}"]);
}

function ftrOrder(): Order
{
    static $n = 0;
    $n++;

    return Order::create([
        'user_id' => User::factory()->create(['type' => 'customer', 'email' => "ftr{$n}@example.test"])->id,
        'name' => 'Mohammed',
        'user_phone' => '+201151410813',
        'status' => 'pending',
        'price' => 100,
        'total_price' => 100,
        'shipping_type' => 'local',
    ]);
}

function ftrFulfillment(string $status = 'pending'): Fulfillment
{
    static $n = 0;
    $n++;
    $wh = ftrWarehouse();

    return Fulfillment::create([
        'order_id' => ftrOrder()->id,
        'warehouse_id' => $wh->id,
        'warehouse_code' => $wh->code,
        'warehouse_name' => $wh->name,
        'fulfillment_number' => 'FTR-'.$n,
        'status' => $status,
        'priority' => 'normal',
    ]);
}

function ftrProduct(): Product
{
    static $n = 0;
    $n++;

    return Product::create([
        'name' => ['en' => "Ftr product {$n}", 'ar' => "منتج {$n}"],
        'slug' => "ftr-product-{$n}",
        'description' => ['en' => 'd', 'ar' => 'و'],
        'price' => 100,
        'quantity' => 10,
        'status' => true,
        'product_type' => 'simple',
        'item_type' => ItemType::PHYSICAL,
        'sku' => "FTR-SKU-{$n}",
    ]);
}

it('moves a fulfillment through the DAG and stamps the transition timestamps', function () {
    $fulfillment = ftrFulfillment();
    $transitions = new FulfillmentTransition;

    $picking = $transitions->transition($fulfillment, 'picking', ['reason' => 'test', 'actor_type' => 'system']);
    expect($picking->status)->toBe('picking')
        ->and($picking->picking_started_at)->not->toBeNull();

    $picked = $transitions->transition($picking, 'picked');
    expect($picked->status)->toBe('picked')
        ->and($picked->picking_completed_at)->not->toBeNull();

    $packing = $transitions->transition($picked, 'packing');
    $ready = $transitions->transition($packing, 'ready_to_ship');
    expect($ready->status)->toBe('ready_to_ship')
        ->and($ready->packing_started_at)->not->toBeNull()
        ->and($ready->packing_completed_at)->not->toBeNull()
        ->and($ready->ready_to_ship_at)->not->toBeNull();

    $shipped = $transitions->transition($ready, 'shipped');
    $delivered = $transitions->transition($shipped, 'delivered');
    expect($delivered->status)->toBe('delivered')
        ->and($delivered->shipped_at)->not->toBeNull()
        ->and($delivered->delivered_at)->not->toBeNull();
});

it('treats a same-state transition as an idempotent no-op', function () {
    $fulfillment = ftrFulfillment('picking');
    $transitions = new FulfillmentTransition;

    $again = $transitions->transition($fulfillment, 'picking');

    expect($again->status)->toBe('picking')
        ->and($again->id)->toBe($fulfillment->id)
        ->and($again->picking_started_at)->toBeNull();
});

it('refuses an illegal transition with the legacy message', function () {
    $fulfillment = ftrFulfillment();
    $transitions = new FulfillmentTransition;

    expect(fn () => $transitions->transition($fulfillment, 'shipped'))
        ->toThrow(RuntimeException::class, __('wms.fulfillment.invalid_transition', [
            'from' => 'pending', 'to' => 'shipped', 'id' => $fulfillment->id,
        ]));

    expect($fulfillment->fresh()->status)->toBe('pending');
});

it('cancels from any open state and stamps cancelled_at', function () {
    $transitions = new FulfillmentTransition;

    foreach (['pending', 'picking', 'picked', 'packing', 'ready_to_ship'] as $status) {
        $fulfillment = ftrFulfillment($status);
        $cancelled = $transitions->transition($fulfillment, 'cancelled', ['reason' => 'ops']);

        expect($cancelled->status)->toBe('cancelled')
            ->and($cancelled->cancelled_at)->not->toBeNull();
    }
});

it('resolves a location barcode and code before product identity', function () {
    $wh = ftrWarehouse();
    $location = Location::create([
        'warehouse_id' => $wh->id,
        'code' => 'BIN-RES-1',
        'name' => 'Resolver bin',
        'barcode' => 'LOC-BC-1',
    ]);

    $resolver = new BarcodeResolver;

    expect($resolver->resolve('LOC-BC-1'))->toBe(['kind' => 'location', 'id' => $location->id, 'label' => 'BIN-RES-1'])
        ->and($resolver->resolve('BIN-RES-1')['kind'])->toBe('location');
});

it('resolves products and variants by sku and by numeric id', function () {
    $product = ftrProduct();
    $variant = ProductVariant::create(['product_id' => $product->id, 'price' => 100, 'stock_quantity' => 3, 'sku' => 'FTR-VAR-1']);

    $resolver = new BarcodeResolver;

    expect($resolver->resolve($product->sku))->toBe(['kind' => 'product', 'id' => $product->id, 'label' => (string) $product->sku])
        ->and($resolver->resolve((string) $product->id)['kind'])->toBe('product')
        ->and($resolver->resolve('FTR-VAR-1'))->toMatchArray(['kind' => 'variant', 'id' => $variant->id, 'label' => 'FTR-VAR-1']);
});

it('resolves fulfillment numbers, package barcodes and order numbers', function () {
    $fulfillment = ftrFulfillment();
    $package = Package::create([
        'fulfillment_id' => $fulfillment->id,
        'order_id' => $fulfillment->order_id,
        'package_number' => 'PKG-RES-1',
        'barcode' => 'PKG-BC-RES-1',
    ]);

    $resolver = new BarcodeResolver;

    expect($resolver->resolve($fulfillment->fulfillment_number))->toBe([
        'kind' => 'fulfillment', 'id' => $fulfillment->id, 'label' => $fulfillment->fulfillment_number,
    ])->and($resolver->resolve('PKG-BC-RES-1'))->toBe([
        'kind' => 'package', 'id' => $package->id, 'label' => 'PKG-BC-RES-1',
    ])->and($resolver->resolve((string) Order::find($fulfillment->order_id)->order_number)['kind'])->toBe('order');
});

it('throws the legacy unknown-barcode exception for an unresolvable code', function () {
    $resolver = new BarcodeResolver;

    expect(fn () => $resolver->resolve('NOPE-404'))
        ->toThrow(UnknownBarcodeException::class, __('wms.barcode.unknown', ['code' => 'NOPE-404']));

    expect(fn () => $resolver->resolve('   '))
        ->toThrow(UnknownBarcodeException::class, __('wms.barcode.unknown', ['code' => 'empty']));
});

it('keeps the picking validation exception reason machine-stable', function () {
    $exception = new PickingValidationException('wrong_product', ['task' => 7]);

    expect($exception)->toBeInstanceOf(RuntimeException::class)
        ->and($exception->context)->toBe(['reason' => 'wrong_product', 'task' => 7])
        ->and($exception->getMessage())->toBe(__('wms.picking.validation_failed', ['reason' => 'wrong_product']));
});
