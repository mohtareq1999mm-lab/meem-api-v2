<?php

// B9c8b: the fulfillment admin HTTP surface (legacy Rest/Routes.php 639-646, controller + requests + resources).

use App\Enums\ItemType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\Order\Models\Order;
use Modules\Order\Models\OrderProduct;
use Modules\Product\Models\Product;
use Modules\Users\Models\User;
use Modules\Warehouse\Models\Fulfillment;
use Modules\Warehouse\Models\FulfillmentBatch;
use Modules\Warehouse\Models\FulfillmentItem;
use Modules\Warehouse\Models\Location;
use Modules\Warehouse\Models\Package;
use Modules\Warehouse\Models\PickingTask;
use Modules\Warehouse\Models\ProductLocation;
use Modules\Warehouse\Models\Warehouse;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

const FULH_ALL = ['manage-warehouse', 'view-fulfillment', 'manage-fulfillment', 'fulfillments.index', 'fulfillments.show', 'fulfillment.create', 'fulfillment.cancel', 'fulfillments.assign'];

function fulhAdmin(array $permissions = FULH_ALL, ?int $warehouseId = null): User
{
    $user = User::factory()->create(['type' => 'admin', 'warehouse_id' => $warehouseId]);
    foreach ($permissions as $p) {
        Permission::findOrCreate($p, 'api');
        $user->givePermissionTo($p);
    }
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function fulhWarehouse(): Warehouse
{
    static $n = 0;
    $n++;

    return Warehouse::create([
        'code' => "FHW{$n}",
        'name' => "Fulfillment HTTP warehouse {$n}",
        'is_default' => Warehouse::where('is_default', true)->doesntExist(),
    ]);
}

function fulhProduct(): Product
{
    static $n = 0;
    $n++;

    return Product::create([
        'name' => ['en' => "Fulh product {$n}", 'ar' => "منتج {$n}"],
        'slug' => "fulh-product-{$n}",
        'description' => ['en' => 'd', 'ar' => 'و'],
        'price' => 100,
        'quantity' => 50,
        'status' => true,
        'product_type' => 'simple',
        'item_type' => ItemType::PHYSICAL,
        'sku' => "FULH-SKU-{$n}",
    ]);
}

function fulhLocation(Warehouse $wh): Location
{
    static $n = 0;
    $n++;

    return Location::create([
        'warehouse_id' => $wh->id,
        'code' => "FH-BIN-{$n}",
        'name' => "Bin {$n}",
        'barcode' => "FH-LOC-BC-{$n}",
        'status' => 'active',
        'type' => 'storage',
        'priority' => 1,
    ]);
}

function fulhPlacement(Warehouse $wh, Product $product, Location $location, int $quantity = 20): ProductLocation
{
    return ProductLocation::create([
        'product_id' => $product->id,
        'location_id' => $location->id,
        'warehouse_id' => $wh->id,
        'quantity' => $quantity,
    ]);
}

function fulhOrder(array $overrides = []): Order
{
    static $n = 0;
    $n++;

    return Order::create(array_merge([
        'user_id' => User::factory()->create(['type' => 'customer', 'email' => "fulh{$n}@example.test"])->id,
        'name' => 'Mohammed',
        'user_phone' => '+201151410813',
        'status' => 'processing',
        'price' => 100,
        'total_price' => 100,
        'shipping_type' => 'local',
        'payment_method' => 'online',
        'payment_status' => Order::PAYMENT_STATUS_SUCCESS,
        'inventory_state' => Order::INVENTORY_STATE_COMMITTED,
    ], $overrides));
}

function fulhOrderItem(Order $order, Product $product, int $quantity = 2): OrderProduct
{
    return OrderProduct::create([
        'order_id' => $order->id,
        'product_id' => $product->id,
        'product_name' => $product->name,
        'product_quantity' => $quantity,
        'product_price' => 100,
        'product_total_price' => 100 * $quantity,
        'item_type' => ItemType::PHYSICAL,
    ]);
}

function fulhFulfillment(Warehouse $wh, Order $order, string $status = 'pending'): Fulfillment
{
    static $n = 0;
    $n++;

    return Fulfillment::create([
        'order_id' => $order->id,
        'warehouse_id' => $wh->id,
        'warehouse_code' => $wh->code,
        'warehouse_name' => $wh->name,
        'fulfillment_number' => 'FULH-'.$n,
        'status' => $status,
        'priority' => 'normal',
    ]);
}

function fulhItem(Fulfillment $fulfillment, Product $product, ?ProductLocation $placement, float $quantity = 2): FulfillmentItem
{
    static $n = 0;
    $n++;

    $orderItem = OrderProduct::create([
        'order_id' => $fulfillment->order_id,
        'product_id' => $product->id,
        'product_name' => $product->name,
        'product_quantity' => (int) $quantity,
        'product_price' => 100,
        'product_total_price' => 100 * $quantity,
        'item_type' => ItemType::PHYSICAL,
    ]);

    return FulfillmentItem::create([
        'fulfillment_id' => $fulfillment->id,
        'order_item_id' => $orderItem->id,
        'product_id' => $product->id,
        'product_location_id' => $placement?->id,
        'quantity' => $quantity,
        'quantity_picked' => 0,
        'status' => 'pending',
    ]);
}

it('lists fulfillments with counts and the documented filters', function () {
    fulhAdmin();
    $wh = fulhWarehouse();
    $product = fulhProduct();
    $placement = fulhPlacement($wh, $product, fulhLocation($wh));
    $order = fulhOrder();
    $first = fulhFulfillment($wh, $order, 'picking');
    fulhItem($first, $product, $placement, 2);
    $second = fulhFulfillment($wh, $order, 'packing');
    fulhItem($second, $product, $placement, 1);

    $response = $this->getJson('/api/v1/admin/fulfillments');

    $response->assertOk()
        ->assertJsonPath('data.data.0.id', $second->id)
        ->assertJsonPath('data.data.0.items_count', 1)
        ->assertJsonPath('data.data.0.shipments_count', 0);

    $this->getJson('/api/v1/admin/fulfillments?status=picking')
        ->assertOk()
        ->assertJsonCount(1, 'data.data')
        ->assertJsonPath('data.data.0.id', $first->id);

    $this->getJson('/api/v1/admin/fulfillments?order_id='.$order->id.'&limit=1')
        ->assertOk()
        ->assertJsonCount(1, 'data.data');

    $batch = FulfillmentBatch::create([
        'warehouse_id' => $wh->id,
        'batch_number' => 'BATCH-FULH-1',
        'status' => 'picking',
        'type' => 'wave',
        'total_items' => 1,
        'picked_items' => 0,
    ]);
    $item = $first->items()->first();
    PickingTask::create([
        'batch_id' => $batch->id,
        'fulfillment_item_id' => $item->id,
        'product_location_id' => $placement->id,
        'quantity_to_pick' => 2,
        'quantity_picked' => 0,
        'status' => 'pending',
        'sequence' => 1,
    ]);

    $this->getJson('/api/v1/admin/fulfillments?batch_id='.$batch->id)
        ->assertOk()
        ->assertJsonCount(1, 'data.data')
        ->assertJsonPath('data.data.0.id', $first->id);
});

it('scopes a non-global actor to their home warehouse', function () {
    $wh = fulhWarehouse();
    $other = fulhWarehouse();
    fulhAdmin(['view-fulfillment', 'fulfillments.index', 'fulfillments.show'], $wh->id);

    $own = fulhFulfillment($wh, fulhOrder());
    fulhFulfillment($other, fulhOrder());

    $this->getJson('/api/v1/admin/fulfillments')
        ->assertOk()
        ->assertJsonCount(1, 'data.data')
        ->assertJsonPath('data.data.0.id', $own->id);

    $foreign = Fulfillment::where('warehouse_id', $other->id)->first();
    $this->getJson('/api/v1/admin/fulfillments/'.$foreign->id)->assertNotFound();
});

it('shows the bounded fulfillment detail', function () {
    fulhAdmin();
    $wh = fulhWarehouse();
    $product = fulhProduct();
    $placement = fulhPlacement($wh, $product, fulhLocation($wh));
    $fulfillment = fulhFulfillment($wh, fulhOrder(), 'packing');
    fulhItem($fulfillment, $product, $placement, 3);
    Package::create([
        'fulfillment_id' => $fulfillment->id,
        'order_id' => $fulfillment->order_id,
        'package_number' => 'PCK-FULH-1',
        'status' => Package::STATUS_OPEN,
    ]);

    $response = $this->getJson('/api/v1/admin/fulfillments/'.$fulfillment->id);

    $response->assertOk()
        ->assertJsonPath('data.id', $fulfillment->id)
        ->assertJsonPath('data.fulfillment_number', $fulfillment->fulfillment_number)
        ->assertJsonPath('data.warehouse.id', $wh->id)
        ->assertJsonPath('data.order.id', $fulfillment->order_id)
        ->assertJsonCount(1, 'data.items')
        ->assertJsonPath('data.items.0.quantity', 3)
        ->assertJsonCount(1, 'data.packages')
        ->assertJsonPath('data.packages.0.package_number', 'PCK-FULH-1')
        ->assertJsonPath('data.picking_tasks', []);

    $this->getJson('/api/v1/admin/fulfillments/999999')->assertNotFound();
});

it('releases a single order and reports the replay with 200', function () {
    fulhAdmin();
    $wh = fulhWarehouse();
    $product = fulhProduct();
    fulhPlacement($wh, $product, fulhLocation($wh));
    $order = fulhOrder();
    fulhOrderItem($order, $product, 2);

    $this->postJson('/api/v1/admin/fulfillments/release', ['order_id' => $order->id])
        ->assertCreated()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonCount(1, 'data.items');

    $this->postJson('/api/v1/admin/fulfillments/release', ['order_id' => $order->id])
        ->assertOk()
        ->assertJsonPath('data.status', 'pending');

    expect(Fulfillment::count())->toBe(1);

    $this->postJson('/api/v1/admin/fulfillments/release', [])
        ->assertStatus(422);
});

it('releases a bulk of orders with per-order failures', function () {
    fulhAdmin();
    $wh = fulhWarehouse();
    $product = fulhProduct();
    fulhPlacement($wh, $product, fulhLocation($wh), 50);
    $good = fulhOrder();
    fulhOrderItem($good, $product, 1);
    $unpaid = fulhOrder(['payment_status' => 'pending']);
    fulhOrderItem($unpaid, $product, 1);

    $response = $this->postJson('/api/v1/admin/fulfillments/release', ['order_ids' => [$good->id, $unpaid->id, 999999]]);

    $response->assertOk()
        ->assertJsonPath('data.summary.total', 3)
        ->assertJsonPath('data.summary.released_count', 1)
        ->assertJsonPath('data.summary.failed_count', 2)
        ->assertJsonPath('data.released.0.order_id', $good->id)
        ->assertJsonPath('data.failed.0.order_id', $unpaid->id);
});

it('refuses an unreleasable order with 422', function () {
    fulhAdmin();
    $wh = fulhWarehouse();
    $product = fulhProduct();
    fulhPlacement($wh, $product, fulhLocation($wh));
    $cancelled = fulhOrder(['status' => 'cancelled']);
    fulhOrderItem($cancelled, $product, 1);

    $this->postJson('/api/v1/admin/fulfillments/release', ['order_id' => $cancelled->id])
        ->assertStatus(422);
});

it('cancels a fulfillment and validates the reason', function () {
    fulhAdmin();
    $wh = fulhWarehouse();
    $product = fulhProduct();
    $placement = fulhPlacement($wh, $product, fulhLocation($wh));
    $fulfillment = fulhFulfillment($wh, fulhOrder(), 'picking');
    fulhItem($fulfillment, $product, $placement, 2);

    $this->postJson('/api/v1/admin/fulfillments/'.$fulfillment->id.'/cancel', [])
        ->assertStatus(422);

    $this->postJson('/api/v1/admin/fulfillments/'.$fulfillment->id.'/cancel', ['reason' => 'customer asked'])
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled')
        ->assertJsonPath('data.cancel_source', 'admin_api')
        ->assertJsonPath('data.notes', null);

    expect($fulfillment->fresh()->cancelled_by)->not->toBeNull();
});

it('assigns a fulfillment and maps a first-winner conflict to 409', function () {
    fulhAdmin();
    $wh = fulhWarehouse();
    $fulfillment = fulhFulfillment($wh, fulhOrder());
    $first = User::factory()->create(['type' => 'admin']);
    $second = User::factory()->create(['type' => 'admin']);

    $this->postJson('/api/v1/admin/fulfillments/'.$fulfillment->id.'/assign', ['user_id' => $first->id])
        ->assertOk()
        ->assertJsonPath('data.assigned_to', $first->id);

    $this->postJson('/api/v1/admin/fulfillments/'.$fulfillment->id.'/assign', ['user_id' => $second->id])
        ->assertStatus(409);

    $this->postJson('/api/v1/admin/fulfillments/'.$fulfillment->id.'/assign', [])
        ->assertStatus(422);
});

it('gates every route behind its permission', function () {
    fulhAdmin(['view-fulfillment']);

    $this->getJson('/api/v1/admin/fulfillments')->assertForbidden();
    $this->getJson('/api/v1/admin/fulfillments/1')->assertForbidden();
    $this->postJson('/api/v1/admin/fulfillments/release', ['order_id' => 1])->assertForbidden();
    $this->postJson('/api/v1/admin/fulfillments/1/cancel', ['reason' => 'x'])->assertForbidden();
    $this->postJson('/api/v1/admin/fulfillments/1/assign', ['user_id' => 1])->assertForbidden();
});
