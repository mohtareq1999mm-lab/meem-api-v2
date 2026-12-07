<?php

// B9c11: packing HTTP surface (legacy Rest/Routes.php 676-706, PackingController/PackingStationController/PackageController).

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
use Modules\Warehouse\Models\Package;
use Modules\Warehouse\Models\PackingStation;
use Modules\Warehouse\Models\PackingTask;
use Modules\Warehouse\Models\ProductLocation;
use Modules\Warehouse\Models\Warehouse;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

const PKG_ALL = [
    'manage-warehouse', 'view-fulfillment', 'manage-fulfillment', 'packing-execute', 'packing.complete',
    'packing-tasks.index', 'packing-tasks.show', 'packing-tasks.assign', 'packing-tasks.start',
    'packing-tasks.pack', 'packing-tasks.verify', 'packing-tasks.cancel',
    'packing-stations.index', 'packing-stations.create', 'packing-stations.show',
    'packing-stations.update', 'packing-stations.delete',
    'packages.index', 'packages.create', 'packages.show', 'packages.add-item', 'packages.seal', 'packages.void',
    'fulfillments.create-packing-task', 'fulfillments.create-packing-tasks',
];

function pkgUser(array $permissions = PKG_ALL, ?int $warehouseId = null): User
{
    $user = User::factory()->create(['type' => 'admin', 'warehouse_id' => $warehouseId]);
    foreach ($permissions as $p) {
        Permission::findOrCreate($p, 'api');
        $user->givePermissionTo($p);
    }
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function pkgWarehouse(): Warehouse
{
    static $n = 0;
    $n++;

    return Warehouse::create([
        'code' => "PKGW{$n}",
        'name' => "Packing HTTP warehouse {$n}",
        'is_default' => Warehouse::where('is_default', true)->doesntExist(),
    ]);
}

function pkgProduct(): Product
{
    static $n = 0;
    $n++;

    return Product::create([
        'name' => ['en' => "Pkg product {$n}", 'ar' => "منتج {$n}"],
        'slug' => "pkg-product-{$n}",
        'description' => ['en' => 'd', 'ar' => 'و'],
        'price' => 100,
        'quantity' => 50,
        'status' => true,
        'product_type' => 'simple',
        'item_type' => ItemType::PHYSICAL,
        'sku' => "PKG-SKU-{$n}",
    ]);
}

function pkgLocation(Warehouse $wh): Location
{
    static $n = 0;
    $n++;

    return Location::create([
        'warehouse_id' => $wh->id,
        'code' => "PKG-BIN-{$n}",
        'name' => "Bin {$n}",
        'barcode' => "PKG-LOC-BC-{$n}",
        'status' => 'active',
        'type' => 'storage',
        'priority' => 1,
    ]);
}

function pkgPlacement(Warehouse $wh, Product $product, Location $location): ProductLocation
{
    return ProductLocation::create([
        'product_id' => $product->id,
        'location_id' => $location->id,
        'warehouse_id' => $wh->id,
        'quantity' => 20,
    ]);
}

function pkgOrder(): Order
{
    static $n = 0;
    $n++;

    return Order::create([
        'user_id' => User::factory()->create(['type' => 'customer', 'email' => "pkg{$n}@example.test"])->id,
        'name' => 'Mohammed',
        'user_phone' => '+201151410813',
        'status' => 'processing',
        'price' => 100,
        'total_price' => 100,
        'shipping_type' => 'local',
    ]);
}

/**
 * A picked fulfillment with one fully picked physical item.
 *
 * @return array{0: Fulfillment, 1: FulfillmentItem}
 */
function pkgFulfillment(Warehouse $wh, string $status = 'picked', float $picked = 2): array
{
    static $n = 0;
    $n++;

    $product = pkgProduct();
    $placement = pkgPlacement($wh, $product, pkgLocation($wh));
    $order = pkgOrder();

    $fulfillment = Fulfillment::create([
        'order_id' => $order->id,
        'warehouse_id' => $wh->id,
        'warehouse_code' => $wh->code,
        'warehouse_name' => $wh->name,
        'fulfillment_number' => 'PKG-'.$n,
        'status' => $status,
        'priority' => 'normal',
    ]);

    $orderItem = OrderProduct::create([
        'order_id' => $order->id,
        'product_id' => $product->id,
        'product_name' => $product->name,
        'product_quantity' => (int) $picked,
        'product_price' => 100,
        'product_total_price' => 100 * $picked,
        'item_type' => ItemType::PHYSICAL,
    ]);

    $item = FulfillmentItem::create([
        'fulfillment_id' => $fulfillment->id,
        'order_item_id' => $orderItem->id,
        'product_id' => $product->id,
        'product_location_id' => $placement->id,
        'quantity' => $picked,
        'quantity_picked' => $picked,
        'status' => 'picked',
        'picked_at' => now(),
    ]);

    return [$fulfillment, $item];
}

function pkgStation(Warehouse $wh, string $status = 'active'): PackingStation
{
    static $n = 0;
    $n++;

    return PackingStation::create([
        'warehouse_id' => $wh->id,
        'code' => "PKG-ST-{$n}",
        'name' => "Station {$n}",
        'status' => $status,
    ]);
}

it('creates a packing task for a picked fulfillment, refuses a second one and validates', function () {
    $wh = pkgWarehouse();
    [$fulfillment] = pkgFulfillment($wh);

    pkgUser();

    $this->postJson('/api/v1/admin/fulfillments/'.$fulfillment->id.'/create-packing-task')
        ->assertCreated()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.fulfillment_id', $fulfillment->id);

    expect($fulfillment->fresh()->status)->toBe('packing');

    $this->postJson('/api/v1/admin/fulfillments/'.$fulfillment->id.'/create-packing-task')->assertStatus(409);

    [$picking] = pkgFulfillment($wh, 'picking');
    $this->postJson('/api/v1/admin/fulfillments/'.$picking->id.'/create-packing-task')->assertStatus(422);

    [$bulk] = pkgFulfillment($wh);
    $this->postJson('/api/v1/admin/fulfillments/create-packing-tasks', ['fulfillment_ids' => [$bulk->id]])
        ->assertOk();
});

it('lists packing tasks scoped to the warehouse with filters and 404s a foreign one', function () {
    $wh = pkgWarehouse();
    $other = pkgWarehouse();
    [$first] = pkgFulfillment($wh);
    [$second] = pkgFulfillment($wh);
    [$foreign] = pkgFulfillment($other);

    pkgUser();
    foreach ([$first, $second, $foreign] as $fulfillment) {
        $this->postJson('/api/v1/admin/fulfillments/'.$fulfillment->id.'/create-packing-task')->assertCreated();
    }
    $taskId = PackingTask::where('fulfillment_id', $first->id)->value('id');
    $foreignTaskId = PackingTask::where('fulfillment_id', $foreign->id)->value('id');

    pkgUser(['packing-tasks.index', 'packing-tasks.show', 'view-fulfillment'], $wh->id);

    $this->getJson('/api/v1/admin/packing-tasks')
        ->assertOk()
        ->assertJsonCount(2, 'data.data');

    $this->getJson('/api/v1/admin/packing-tasks?fulfillment_id='.$second->id)
        ->assertOk()
        ->assertJsonCount(1, 'data.data');

    $this->getJson('/api/v1/admin/packing-tasks?status=pending')
        ->assertOk()
        ->assertJsonCount(2, 'data.data');

    $this->getJson('/api/v1/admin/packing-tasks/'.$taskId)
        ->assertOk()
        ->assertJsonPath('data.id', $taskId)
        ->assertJsonPath('data.warehouse_id', $wh->id)
        ->assertJsonCount(1, 'data.items');

    $this->getJson('/api/v1/admin/packing-tasks/'.$foreignTaskId)->assertNotFound();
});

it('assigns a task to a station, starts it and refuses a foreign station', function () {
    $wh = pkgWarehouse();
    $other = pkgWarehouse();
    [$fulfillment] = pkgFulfillment($wh);
    $station = pkgStation($wh);
    $foreignStation = pkgStation($other);

    pkgUser();
    $taskId = $this->postJson('/api/v1/admin/fulfillments/'.$fulfillment->id.'/create-packing-task')
        ->json('data.id');

    $this->postJson('/api/v1/admin/packing-tasks/'.$taskId.'/assign', ['station_id' => $foreignStation->id])
        ->assertStatus(422);

    $this->postJson('/api/v1/admin/packing-tasks/'.$taskId.'/assign', [])
        ->assertStatus(422);

    $this->postJson('/api/v1/admin/packing-tasks/'.$taskId.'/assign', ['station_id' => $station->id])
        ->assertOk()
        ->assertJsonPath('data.status', 'assigned')
        ->assertJsonPath('data.packing_station_id', $station->id)
        ->assertJsonPath('data.assigned_to', auth()->id());

    $this->postJson('/api/v1/admin/packing-tasks/'.$taskId.'/start')
        ->assertOk()
        ->assertJsonPath('data.status', 'packing');
});

it('runs the package flow: create, add item, verify, pack and seal', function () {
    $wh = pkgWarehouse();
    [$fulfillment, $item] = pkgFulfillment($wh);
    $station = pkgStation($wh);

    pkgUser();
    $taskId = $this->postJson('/api/v1/admin/fulfillments/'.$fulfillment->id.'/create-packing-task')->json('data.id');
    $this->postJson('/api/v1/admin/packing-tasks/'.$taskId.'/assign', ['station_id' => $station->id])->assertOk();
    $this->postJson('/api/v1/admin/packing-tasks/'.$taskId.'/start')->assertOk();

    $this->postJson('/api/v1/admin/packing-tasks/'.$taskId.'/pack', [
        'weight' => 1.5, 'dimensions' => ['length' => 10, 'width' => 10, 'height' => 10],
    ])->assertStatus(422);

    $packageId = $this->postJson('/api/v1/admin/packages', [
        'fulfillment_id' => $fulfillment->id,
        'packing_task_id' => $taskId,
    ])
        ->assertCreated()
        ->assertJsonPath('data.fulfillment_id', $fulfillment->id)
        ->json('data.id');

    $this->postJson('/api/v1/admin/packages', ['fulfillment_id' => $fulfillment->id])->assertStatus(409);

    $this->postJson('/api/v1/admin/packages/'.$packageId.'/add-item', [
        'fulfillment_item_id' => $item->id,
        'quantity' => 2,
    ])
        ->assertOk()
        ->assertJsonPath('data.items.0.fulfillment_item_id', $item->id);

    $this->postJson('/api/v1/admin/packing-tasks/'.$taskId.'/verify', [])
        ->assertOk()
        ->assertJsonPath('data.status', 'verified');

    $this->postJson('/api/v1/admin/packing-tasks/'.$taskId.'/pack', [
        'weight' => 1.5, 'dimensions' => ['length' => 10, 'width' => 10, 'height' => 10],
    ])
        ->assertOk()
        ->assertJsonPath('data.status', 'verified');

    $this->postJson('/api/v1/admin/packages/'.$packageId.'/seal', ['weight' => 1.5])
        ->assertOk()
        ->assertJsonPath('data.status', Package::STATUS_SEALED);

    expect($fulfillment->fresh()->status)->toBe('ready_to_ship');
});

it('lists packages for a fulfillment and voids only open ones', function () {
    $wh = pkgWarehouse();
    [$fulfillment, $item] = pkgFulfillment($wh);

    pkgUser();
    $packageId = $this->postJson('/api/v1/admin/packages', ['fulfillment_id' => $fulfillment->id])
        ->assertCreated()
        ->json('data.id');

    $this->getJson('/api/v1/admin/packages?fulfillment_id='.$fulfillment->id)
        ->assertOk()
        ->assertJsonCount(1, 'data.data')
        ->assertJsonPath('data.data.0.id', $packageId);

    $this->getJson('/api/v1/admin/packages/'.$packageId)
        ->assertOk()
        ->assertJsonPath('data.id', $packageId);

    $this->postJson('/api/v1/admin/packages/'.$packageId.'/add-item', [
        'fulfillment_item_id' => $item->id,
        'quantity' => 2,
    ])->assertOk();

    $this->postJson('/api/v1/admin/packages/'.$packageId.'/seal', [])->assertOk();

    $this->postJson('/api/v1/admin/packages/'.$packageId.'/void', ['reason' => 'damaged'])->assertStatus(422);

    // One package per fulfillment (sealed rows still count), so the void path
    // uses a second fulfillment with a fresh open package.
    [$secondFulfillment] = pkgFulfillment($wh);
    $openId = $this->postJson('/api/v1/admin/packages', ['fulfillment_id' => $secondFulfillment->id])
        ->assertCreated()
        ->json('data.id');

    $this->postJson('/api/v1/admin/packages/'.$openId.'/void', [])->assertStatus(422);

    $this->postJson('/api/v1/admin/packages/'.$openId.'/void', ['reason' => 'replaced'])
        ->assertOk()
        ->assertJsonPath('data.status', Package::STATUS_VOIDED);
});

it('cancels a packing task with a reason', function () {
    $wh = pkgWarehouse();
    [$fulfillment] = pkgFulfillment($wh);

    pkgUser();
    $taskId = $this->postJson('/api/v1/admin/fulfillments/'.$fulfillment->id.'/create-packing-task')->json('data.id');

    $this->postJson('/api/v1/admin/packing-tasks/'.$taskId.'/cancel', [])->assertStatus(422);

    $this->postJson('/api/v1/admin/packing-tasks/'.$taskId.'/cancel', ['reason' => 'wrong stock'])
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled');
});

it('manages packing stations end to end and refuses deleting one with active tasks', function () {
    $wh = pkgWarehouse();
    [$fulfillment] = pkgFulfillment($wh);

    pkgUser();

    $stationId = $this->postJson('/api/v1/admin/packing-stations', [
        'code' => 'ST-NEW', 'name' => 'New station',
    ])
        ->assertCreated()
        ->assertJsonPath('data.status', 'active')
        ->assertJsonPath('data.warehouse_id', $wh->id)
        ->json('data.id');

    $this->getJson('/api/v1/admin/packing-stations')
        ->assertOk()
        ->assertJsonPath('data.data.0.id', $stationId);

    $this->getJson('/api/v1/admin/packing-stations/'.$stationId)
        ->assertOk()
        ->assertJsonPath('data.code', 'ST-NEW');

    $this->putJson('/api/v1/admin/packing-stations/'.$stationId, ['name' => 'Renamed station'])
        ->assertOk()
        ->assertJsonPath('data.name', 'Renamed station');

    $taskId = $this->postJson('/api/v1/admin/fulfillments/'.$fulfillment->id.'/create-packing-task')->json('data.id');
    $this->postJson('/api/v1/admin/packing-tasks/'.$taskId.'/assign', ['station_id' => $stationId])->assertOk();

    $this->deleteJson('/api/v1/admin/packing-stations/'.$stationId)->assertStatus(422);

    $spare = pkgStation($wh);
    $this->deleteJson('/api/v1/admin/packing-stations/'.$spare->id)->assertOk();
});

it('gates every packing route behind its permission', function () {
    pkgUser(['view-fulfillment']);

    $this->getJson('/api/v1/admin/packing-tasks')->assertForbidden();
    $this->getJson('/api/v1/admin/packing-tasks/1')->assertForbidden();
    $this->postJson('/api/v1/admin/packing-tasks/1/assign', ['station_id' => 1])->assertForbidden();
    $this->postJson('/api/v1/admin/packing-tasks/1/start')->assertForbidden();
    $this->postJson('/api/v1/admin/packing-tasks/1/pack', ['weight' => 1, 'dimensions' => []])->assertForbidden();
    $this->postJson('/api/v1/admin/packing-tasks/1/verify', [])->assertForbidden();
    $this->postJson('/api/v1/admin/packing-tasks/1/cancel', ['reason' => 'x'])->assertForbidden();
    $this->postJson('/api/v1/admin/fulfillments/1/create-packing-task')->assertForbidden();
    $this->postJson('/api/v1/admin/fulfillments/create-packing-tasks', ['fulfillment_ids' => [1]])->assertForbidden();
    $this->getJson('/api/v1/admin/packing-stations')->assertForbidden();
    $this->postJson('/api/v1/admin/packing-stations', ['code' => 'X', 'name' => 'X'])->assertForbidden();
    $this->getJson('/api/v1/admin/packing-stations/1')->assertForbidden();
    $this->putJson('/api/v1/admin/packing-stations/1', ['name' => 'X'])->assertForbidden();
    $this->deleteJson('/api/v1/admin/packing-stations/1')->assertForbidden();
    $this->getJson('/api/v1/admin/packages?fulfillment_id=1')->assertForbidden();
    $this->postJson('/api/v1/admin/packages', ['fulfillment_id' => 1])->assertForbidden();
    $this->getJson('/api/v1/admin/packages/1')->assertForbidden();
    $this->postJson('/api/v1/admin/packages/1/add-item', ['fulfillment_item_id' => 1, 'quantity' => 1])->assertForbidden();
    $this->postJson('/api/v1/admin/packages/1/seal', [])->assertForbidden();
    $this->postJson('/api/v1/admin/packages/1/void', ['reason' => 'x'])->assertForbidden();
});
