<?php

// B8i4: order inventory reservation — legacy app/Services/Inventory/OrderReservationService.php (233)
// and app/Exceptions/InsufficientStockException.php.

use App\Enums\ItemType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Order\Exceptions\InsufficientStockException;
use Modules\Order\Models\Order;
use Modules\Order\Models\OrderProduct;
use Modules\Order\Services\OrderReservationService;
use Modules\Product\Models\Product;
use Modules\Product\Models\ProductVariant;
use Modules\Users\Models\User;

uses(RefreshDatabase::class);

function orsUser(): User
{
    static $n = 0;
    $n++;

    return User::factory()->create(['type' => 'customer', 'email' => "ors{$n}@example.test"]);
}

function orsProduct(int $stock = 10, array $overrides = []): Product
{
    static $n = 0;
    $n++;

    return Product::create(array_merge([
        'name' => ['en' => "Reserve product {$n}", 'ar' => "منتج {$n}"],
        'slug' => "ors-product-{$n}",
        'description' => ['en' => 'd', 'ar' => 'و'],
        'price' => 100,
        'quantity' => $stock,
        'stock_quantity' => $stock,
        'reserved_quantity' => 0,
        'sold_quantity' => 0,
        'in_stock' => true,
        'status' => true,
        'product_type' => 'simple',
        'item_type' => ItemType::PHYSICAL,
    ], $overrides));
}

function orsOrder(array $overrides = []): Order
{
    static $n = 0;
    $n++;

    return Order::create(array_merge([
        'user_id' => orsUser()->id,
        'name' => 'Mohammed',
        'user_phone' => '+201151410813',
        'status' => 'pending',
        'price' => 100,
        'total_price' => 100,
        'shipping_type' => 'local',
    ], $overrides));
}

function orsLine(Order $order, Product $product, int $quantity = 1, ?int $variantId = null, string $itemType = ItemType::PHYSICAL): OrderProduct
{
    return OrderProduct::create([
        'order_id' => $order->id,
        'product_id' => $product->id,
        'product_variant_id' => $variantId,
        'product_name' => $product->name,
        'product_quantity' => $quantity,
        'product_price' => 100,
        'product_total_price' => 100 * $quantity,
        'item_type' => $itemType,
    ]);
}

function orsService(): OrderReservationService
{
    return app(OrderReservationService::class);
}

it('reserves the physical lines and starts the payment window', function () {
    $order = orsOrder();
    $product = orsProduct(10);
    orsLine($order, $product, 3);

    orsService()->reserveForOrder($order);

    $order->refresh();
    expect($order->inventory_state)->toBe(Order::INVENTORY_STATE_ACTIVE)
        ->and($order->inventory_reserved_at)->not->toBeNull()
        ->and($order->reservation_expires_at->timestamp)->toBe($order->created_at->copy()->addHours(24)->timestamp)
        ->and((int) $product->fresh()->reserved_quantity)->toBe(3)
        ->and((bool) $product->fresh()->in_stock)->toBeTrue();
});

it('gives a COD order the longer window', function () {
    $order = orsOrder(['payment_method' => 'cod']);
    orsLine($order, orsProduct(), 1);

    orsService()->reserveForOrder($order);

    expect(orsService()::timeoutHoursFor($order->fresh()))->toBe(24 * 7)
        ->and($order->fresh()->reservation_expires_at->timestamp)->toBe($order->created_at->copy()->addHours(24 * 7)->timestamp);
});

it('refuses a reservation the stock cannot cover', function () {
    $order = orsOrder();
    $product = orsProduct(2);
    orsLine($order, $product, 3);

    expect(fn () => orsService()->reserveForOrder($order))
        ->toThrow(InsufficientStockException::class, __(QUANTITY_EXCEEDS_STOCK));

    expect($order->fresh()->inventory_state)->toBe(Order::INVENTORY_STATE_NONE)
        ->and((int) $product->fresh()->reserved_quantity)->toBe(0);
});

it('never touches counters for digital lines', function () {
    $order = orsOrder();
    $product = orsProduct(10);
    orsLine($order, $product, 2, null, ItemType::DIGITAL);

    expect(orsService()->hasPhysicalLines($order))->toBeFalse();

    orsService()->reserveForOrder($order);

    expect($order->fresh()->inventory_state)->toBe(Order::INVENTORY_STATE_ACTIVE)
        ->and((int) $product->fresh()->reserved_quantity)->toBe(0);
});

it('aggregates duplicate lines into one reservation', function () {
    $order = orsOrder();
    $product = orsProduct(10);
    orsLine($order, $product, 2);
    orsLine($order, $product, 3);

    orsService()->reserveForOrder($order);

    expect((int) $product->fresh()->reserved_quantity)->toBe(5);
});

it('commits an active reservation exactly once', function () {
    $order = orsOrder();
    $product = orsProduct(10);
    orsLine($order, $product, 4);
    orsService()->reserveForOrder($order);

    expect(orsService()->commit($order))->toBeTrue();

    $stock = $product->fresh();
    expect($order->fresh()->inventory_state)->toBe(Order::INVENTORY_STATE_COMMITTED)
        ->and((int) $stock->stock_quantity)->toBe(6)
        ->and((int) $stock->reserved_quantity)->toBe(0)
        ->and((int) $stock->sold_quantity)->toBe(4)
        ->and(orsService()->commit($order->fresh()))->toBeFalse()
        ->and((int) $product->fresh()->stock_quantity)->toBe(6);
});

it('releases an active reservation exactly once', function () {
    $order = orsOrder();
    $product = orsProduct(10);
    orsLine($order, $product, 4);
    orsService()->reserveForOrder($order);

    expect(orsService()->release($order))->toBeTrue();

    $stock = $product->fresh();
    expect($order->fresh()->inventory_state)->toBe(Order::INVENTORY_STATE_RELEASED)
        ->and((int) $stock->stock_quantity)->toBe(10)
        ->and((int) $stock->reserved_quantity)->toBe(0)
        ->and(orsService()->release($order->fresh()))->toBeFalse();
});

it('reserves a pinned variant counter instead of the product', function () {
    $order = orsOrder();
    $product = orsProduct(10);
    $variant = ProductVariant::create([
        'product_id' => $product->id,
        'price' => 100,
        'stock_quantity' => 5,
        'reserved_quantity' => 0,
        'sold_quantity' => 0,
        'in_stock' => true,
    ]);
    orsLine($order, $product, 2, $variant->id);

    orsService()->reserveForOrder($order);

    expect((int) $variant->fresh()->reserved_quantity)->toBe(2)
        ->and((int) $product->fresh()->reserved_quantity)->toBe(0);

    orsService()->commit($order->fresh());

    expect((int) $variant->fresh()->stock_quantity)->toBe(3)
        ->and((int) $variant->fresh()->sold_quantity)->toBe(2);
});

it('does not re-reserve an order that is already active', function () {
    $order = orsOrder();
    $product = orsProduct(10);
    orsLine($order, $product, 2);
    orsService()->reserveForOrder($order);

    orsService()->reserveForOrder($order->fresh());

    expect((int) $product->fresh()->reserved_quantity)->toBe(2);
});
