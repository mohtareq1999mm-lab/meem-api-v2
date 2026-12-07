<?php

// B9c9: picking HTTP surface (legacy Rest/Routes.php 646-661, PickingController + requests + detail resource).

use App\Enums\ItemType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\Order\Models\Order;
use Modules\Order\Models\OrderProduct;
use Modules\Product\Models\Product;
use Modules\Users\Models\User;
use Modules\Warehouse\Models\Fulfillment;
use Modules\Warehouse\Models\FulfillmentItem;
use Modules\Warehouse\Models\Location;
use Modules\Warehouse\Models\PickingTask;
use Modules\Warehouse\Models\ProductLocation;
use Modules\Warehouse\Models\Warehouse;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

const PKR_ALL = [
    'manage-warehouse', 'picking-execute', 'manage-fulfillment',
    'picking-tasks.index', 'picking-tasks.show', 'picking-tasks.claim', 'picking-tasks.release',
    'picking-tasks.confirm', 'picking-tasks.record-pick', 'picking-tasks.skip', 'picking-tasks.reallocate',
    'fulfillments.create-tasks', 'fulfillments.complete-picking', 'fulfillment-items.assign-placement',
];

function pkrUser(array $permissions = PKR_ALL, ?int $warehouseId = null): User
{
    $user = User::factory()->create(['type' => 'admin', 'warehouse_id' => $warehouseId]);
    foreach ($permissions as $p) {
        Permission::findOrCreate($p, 'api');
        $user->givePermissionTo($p);
    }
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function pkrWarehouse(): Warehouse
{
    static $n = 0;
    $n++;

    return Warehouse::create([
        'code' => "PKRW{$n}",
        'name' => "Picking HTTP warehouse {$n}",
        'is_default' => Warehouse::where('is_default', true)->doesntExist(),
    ]);
}

function pkrProduct(): Product
{
    static $n = 0;
    $n++;

    return Product::create([
        'name' => ['en' => "Pkr product {$n}", 'ar' => "منتج {$n}"],
        'slug' => "pkr-product-{$n}",
        'description' => ['en' => 'd', 'ar' => 'و'],
        'price' => 100,
        'quantity' => 40,
        'status' => true,
        'product_type' => 'simple',
        'item_type' => ItemType::PHYSICAL,
        'sku' => "PKR-SKU-{$n}",
    ]);
}

function pkrLocation(Warehouse $wh): Location
{
    static $n = 0;
    $n++;

    return Location::create([
        'warehouse_id' => $wh->id,
        'code' => "PKR-BIN-{$n}",
        'name' => "Bin {$n}",
        'barcode' => "PKR-LOC-BC-{$n}",
        'status' => 'active',
        'type' => 'storage',
        'priority' => 1,
    ]);
}

function pkrPlacement(Warehouse $wh, Product $product, Location $location, int $quantity = 20): ProductLocation
{
    return ProductLocation::create([
        'product_id' => $product->id,
        'location_id' => $location->id,
        'warehouse_id' => $wh->id,
        'quantity' => $quantity,
    ]);
}

function pkrOrder(): Order
{
    static $n = 0;
    $n++;

    return Order::create([
        'user_id' => User::factory()->create(['type' => 'customer', 'email' => "pkr{$n}@example.test"])->id,
        'name' => 'Mohammed',
        'user_phone' => '+201151410813',
        'status' => 'processing',
        'price' => 100,
        'total_price' => 100,
        'shipping_type' => 'local',
        'payment_method' => 'online',
        'payment_status' => Order::PAYMENT_STATUS_SUCCESS,
        'inventory_state' => Order::INVENTORY_STATE_COMMITTED,
    ]);
}

function pkrFulfillment(Warehouse $wh, string $status = 'pending'): Fulfillment
{
    static $n = 0;
    $n++;

    return Fulfillment::create([
        'order_id' => pkrOrder()->id,
        'warehouse_id' => $wh->id,
        'warehouse_code' => $wh->code,
        'warehouse_name' => $wh->name,
        'fulfillment_number' => 'PKR-'.$n,
        'status' => $status,
        'priority' => 'normal',
    ]);
}

function pkrItem(Fulfillment $fulfillment, Product $product, float $quantity = 3, ?ProductLocation $placement = null): FulfillmentItem
{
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

function pkrTask(FulfillmentItem $item, ProductLocation $placement, float $quantity = 3, array $overrides = []): PickingTask
{
    return PickingTask::create(array_merge([
        'batch_id' => null,
        'fulfillment_item_id' => $item->id,
        'product_location_id' => $placement->id,
        'order_id' => $item->fulfillment->order_id,
        'order_item_id' => $item->order_item_id,
        'quantity_to_pick' => $quantity,
        'quantity_picked' => 0,
        'status' => 'pending',
        'sequence' => 1,
    ], $overrides));
}

it('lists picking tasks scoped to the actor warehouse with the documented filters', function () {
    $wh = pkrWarehouse();
    $other = pkrWarehouse();
    $product = pkrProduct();
    $placement = pkrPlacement($wh, $product, pkrLocation($wh));
    $otherPlacement = pkrPlacement($other, $product, pkrLocation($other));

    $first = pkrFulfillment($wh, 'picking');
    $firstItem = pkrItem($first, $product, 3, $placement);
    $task = pkrTask($firstItem, $placement, 3);

    $second = pkrFulfillment($wh, 'picking');
    $secondItem = pkrItem($second, $product, 2, $placement);
    $pending = pkrTask($secondItem, $placement, 2, ['status' => 'pending', 'sequence' => 2]);

    $foreign = pkrFulfillment($other, 'picking');
    pkrTask(pkrItem($foreign, $product, 1, $otherPlacement), $otherPlacement, 1);

    pkrUser(['picking-tasks.index', 'picking-execute'], $wh->id);

    $this->getJson('/api/v1/admin/picking-tasks')
        ->assertOk()
        ->assertJsonCount(2, 'data.data');

    $this->getJson('/api/v1/admin/picking-tasks?fulfillment_id='.$first->id)
        ->assertOk()
        ->assertJsonCount(1, 'data.data')
        ->assertJsonPath('data.data.0.id', $task->id);

    expect((float) $this->getJson('/api/v1/admin/picking-tasks?fulfillment_id='.$first->id)->json('data.data.0.remaining'))->toBe(3.0);

    $this->getJson('/api/v1/admin/picking-tasks?status=pending&limit=1')
        ->assertOk()
        ->assertJsonCount(1, 'data.data')
        ->assertJsonPath('data.data.0.id', $pending->id);

    $task->update(['claimed_by' => auth()->id()]);
    $this->getJson('/api/v1/admin/picking-tasks?mine=1')
        ->assertOk()
        ->assertJsonCount(1, 'data.data')
        ->assertJsonPath('data.data.0.id', $task->id);
});

it('shows the picking task detail and 404s a foreign warehouse task', function () {
    $wh = pkrWarehouse();
    $other = pkrWarehouse();
    $product = pkrProduct();
    $location = pkrLocation($wh);
    $placement = pkrPlacement($wh, $product, $location);
    $fulfillment = pkrFulfillment($wh, 'picking');
    $item = pkrItem($fulfillment, $product, 3, $placement);
    $task = pkrTask($item, $placement, 3);

    pkrUser(['picking-tasks.show', 'picking-execute'], $wh->id);

    $this->getJson('/api/v1/admin/picking-tasks/'.$task->id)
        ->assertOk()
        ->assertJsonPath('data.id', $task->id)
        ->assertJsonPath('data.fulfillment.id', $fulfillment->id)
        ->assertJsonPath('data.fulfillment.warehouse_id', $wh->id)
        ->assertJsonPath('data.location.code', $location->code)
        ->assertJsonPath('data.location.barcode', $location->barcode)
        ->assertJsonPath('data.items.0.product_id', $product->id)
        ->assertJsonPath('data.items.0.status', 'pending');

    $foreignFulfillment = pkrFulfillment($other, 'picking');
    $foreignPlacement = pkrPlacement($other, $product, pkrLocation($other));
    $foreignTask = pkrTask(pkrItem($foreignFulfillment, $product, 1, $foreignPlacement), $foreignPlacement, 1);

    $this->getJson('/api/v1/admin/picking-tasks/'.$foreignTask->id)->assertNotFound();
});

it('creates picking tasks for a fulfillment and refuses an empty or unplaced one', function () {
    $wh = pkrWarehouse();
    $product = pkrProduct();
    $placement = pkrPlacement($wh, $product, pkrLocation($wh));
    $fulfillment = pkrFulfillment($wh);
    pkrItem($fulfillment, $product, 3, $placement);

    pkrUser();

    $created = $this->postJson('/api/v1/admin/fulfillments/'.$fulfillment->id.'/create-tasks')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.status', 'pending');

    expect((float) $created->json('data.0.quantity_to_pick'))->toBe(3.0);

    expect($fulfillment->fresh()->status)->toBe('picking');

    $empty = pkrFulfillment($wh);
    $this->postJson('/api/v1/admin/fulfillments/'.$empty->id.'/create-tasks')->assertStatus(422);

    $unplaced = pkrFulfillment($wh);
    pkrItem($unplaced, pkrProduct(), 2);
    $this->postJson('/api/v1/admin/fulfillments/'.$unplaced->id.'/create-tasks')->assertStatus(422);
});

it('claims a task once, conflicts for a second worker and refuses a terminal task', function () {
    $wh = pkrWarehouse();
    $product = pkrProduct();
    $placement = pkrPlacement($wh, $product, pkrLocation($wh));
    $fulfillment = pkrFulfillment($wh, 'picking');
    $task = pkrTask(pkrItem($fulfillment, $product, 3, $placement), $placement, 3);

    pkrUser();

    $this->postJson('/api/v1/admin/picking-tasks/'.$task->id.'/claim')
        ->assertOk()
        ->assertJsonPath('data.status', 'assigned')
        ->assertJsonPath('data.claimed_by', auth()->id());

    $second = User::factory()->create(['type' => 'admin', 'warehouse_id' => $wh->id]);
    foreach (['picking-tasks.claim', 'picking-execute'] as $p) {
        $second->givePermissionTo($p);
    }
    Sanctum::actingAs($second, ['*'], 'sanctum');

    $this->postJson('/api/v1/admin/picking-tasks/'.$task->id.'/claim')->assertStatus(409);

    $task->update(['status' => 'picked']);
    Sanctum::actingAs($second, ['*'], 'sanctum');
    $this->postJson('/api/v1/admin/picking-tasks/'.$task->id.'/claim')->assertStatus(422);
});

it('releases a claim for its owner and refuses another worker', function () {
    $wh = pkrWarehouse();
    $product = pkrProduct();
    $placement = pkrPlacement($wh, $product, pkrLocation($wh));
    $fulfillment = pkrFulfillment($wh, 'picking');
    $task = pkrTask(pkrItem($fulfillment, $product, 3, $placement), $placement, 3);

    $owner = pkrUser();

    $this->postJson('/api/v1/admin/picking-tasks/'.$task->id.'/claim')->assertOk();

    $other = User::factory()->create(['type' => 'admin']);
    foreach (['picking-tasks.release', 'picking-execute'] as $p) {
        $other->givePermissionTo($p);
    }
    Sanctum::actingAs($other, ['*'], 'sanctum');
    $this->postJson('/api/v1/admin/picking-tasks/'.$task->id.'/release')->assertForbidden();

    Sanctum::actingAs($owner, ['*'], 'sanctum');
    $this->postJson('/api/v1/admin/picking-tasks/'.$task->id.'/release')
        ->assertOk()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.claimed_by', null);
});

it('confirms a scanned pick and rejects a mismatched location', function () {
    $wh = pkrWarehouse();
    $product = pkrProduct();
    $location = pkrLocation($wh);
    $placement = pkrPlacement($wh, $product, $location);
    $fulfillment = pkrFulfillment($wh, 'picking');
    $task = pkrTask(pkrItem($fulfillment, $product, 3, $placement), $placement, 3);

    pkrUser();
    $this->postJson('/api/v1/admin/picking-tasks/'.$task->id.'/claim')->assertOk();

    $this->postJson('/api/v1/admin/picking-tasks/'.$task->id.'/confirm', [
        'location' => $location->barcode,
        'product' => $product->sku,
        'quantity' => 3,
        'op_seq' => 1,
    ])
        ->assertOk()
        ->assertJsonPath('data.status', 'picked');

    expect((float) $this->getJson('/api/v1/admin/picking-tasks/'.$task->id)->json('data.quantity_picked'))->toBe(3.0);

    $second = pkrFulfillment($wh, 'picking');
    $secondTask = pkrTask(pkrItem($second, $product, 2, $placement), $placement, 2);
    $this->postJson('/api/v1/admin/picking-tasks/'.$secondTask->id.'/claim')->assertOk();

    $this->postJson('/api/v1/admin/picking-tasks/'.$secondTask->id.'/confirm', [
        'location' => 'WRONG-BARCODE',
        'product' => $product->sku,
        'quantity' => 2,
        'op_seq' => 1,
    ])->assertStatus(422);
});

it('records a pick, skips a task and reallocates it', function () {
    $wh = pkrWarehouse();
    $product = pkrProduct();
    $location = pkrLocation($wh);
    $placement = pkrPlacement($wh, $product, $location);
    $fulfillment = pkrFulfillment($wh, 'picking');
    $task = pkrTask(pkrItem($fulfillment, $product, 4, $placement), $placement, 4);

    pkrUser();

    $this->postJson('/api/v1/admin/picking-tasks/'.$task->id.'/claim')->assertOk();

    $recorded = $this->postJson('/api/v1/admin/picking-tasks/'.$task->id.'/record-pick', ['quantity' => 1])
        ->assertOk();

    expect((float) $recorded->json('data.quantity_picked'))->toBe(1.0);

    $this->postJson('/api/v1/admin/picking-tasks/'.$task->id.'/record-pick', ['quantity' => 0])
        ->assertStatus(422);

    $secondPlacement = pkrPlacement($wh, $product, pkrLocation($wh), 5);
    $this->postJson('/api/v1/admin/picking-tasks/'.$task->id.'/reallocate', ['product_location_id' => $secondPlacement->id])
        ->assertOk()
        ->assertJsonPath('data.product_location_id', $secondPlacement->id);

    $this->postJson('/api/v1/admin/picking-tasks/'.$task->id.'/skip', [])
        ->assertStatus(422);

    $this->postJson('/api/v1/admin/picking-tasks/'.$task->id.'/skip', ['reason' => 'damaged stock'])
        ->assertOk()
        ->assertJsonPath('data.status', 'skipped');
});

it('completes picking for a fulfillment and assigns an item placement', function () {
    $wh = pkrWarehouse();
    $product = pkrProduct();
    $location = pkrLocation($wh);
    $placement = pkrPlacement($wh, $product, $location);
    $fulfillment = pkrFulfillment($wh, 'picking');
    $item = pkrItem($fulfillment, $product, 2, $placement);
    $task = pkrTask($item, $placement, 2, ['status' => 'picked', 'quantity_picked' => 2]);
    $item->update(['quantity_picked' => 2, 'status' => 'picked']);

    pkrUser();

    $this->postJson('/api/v1/admin/fulfillments/'.$fulfillment->id.'/complete-picking')
        ->assertOk()
        ->assertJsonPath('data.status', 'picked');

    $unplacedFulfillment = pkrFulfillment($wh);
    $unplacedItem = pkrItem($unplacedFulfillment, $product, 1);

    $this->postJson('/api/v1/admin/fulfillment-items/'.$unplacedItem->id.'/assign-placement', ['product_location_id' => $placement->id])
        ->assertOk()
        ->assertJsonPath('data.product_location_id', $placement->id);

    $this->postJson('/api/v1/admin/fulfillment-items/'.$unplacedItem->id.'/assign-placement', [])
        ->assertStatus(422);
});

it('gates every picking route behind its permission', function () {
    pkrUser(['picking-execute']);

    $this->getJson('/api/v1/admin/picking-tasks')->assertForbidden();
    $this->getJson('/api/v1/admin/picking-tasks/1')->assertForbidden();
    $this->postJson('/api/v1/admin/picking-tasks/1/claim')->assertForbidden();
    $this->postJson('/api/v1/admin/picking-tasks/1/release')->assertForbidden();
    $this->postJson('/api/v1/admin/picking-tasks/1/confirm', [])->assertForbidden();
    $this->postJson('/api/v1/admin/picking-tasks/1/record-pick', ['quantity' => 1])->assertForbidden();
    $this->postJson('/api/v1/admin/picking-tasks/1/skip', ['reason' => 'x'])->assertForbidden();
    $this->postJson('/api/v1/admin/picking-tasks/1/reallocate', ['product_location_id' => 1])->assertForbidden();
    $this->postJson('/api/v1/admin/fulfillments/1/create-tasks')->assertForbidden();
    $this->postJson('/api/v1/admin/fulfillments/1/complete-picking')->assertForbidden();
    $this->postJson('/api/v1/admin/fulfillment-items/1/assign-placement', ['product_location_id' => 1])->assertForbidden();
});
