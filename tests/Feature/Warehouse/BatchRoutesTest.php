<?php

// B9c10: batch (wave) HTTP surface (legacy Rest/Routes.php 663-675, BatchController + requests + resources).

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
use Modules\Warehouse\Models\PickingTask;
use Modules\Warehouse\Models\ProductLocation;
use Modules\Warehouse\Models\Warehouse;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

const BTR_ALL = [
    'manage-warehouse', 'view-fulfillment', 'batch.manage', 'batch.operate',
    'batch.index', 'batch.show', 'batch.pending-fulfillments', 'batch.next-task', 'batch.create',
    'batch.assign', 'batch.start', 'batch.refresh-progress', 'batch.complete', 'batch.cancel',
    'batch.retry', 'batch.confirm-location',
];

function btrUser(array $permissions = BTR_ALL, ?int $warehouseId = null): User
{
    $user = User::factory()->create(['type' => 'admin', 'warehouse_id' => $warehouseId]);
    foreach ($permissions as $p) {
        Permission::findOrCreate($p, 'api');
        $user->givePermissionTo($p);
    }
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function btrWarehouse(): Warehouse
{
    static $n = 0;
    $n++;

    return Warehouse::create([
        'code' => "BTRW{$n}",
        'name' => "Batch HTTP warehouse {$n}",
        'is_default' => Warehouse::where('is_default', true)->doesntExist(),
    ]);
}

function btrProduct(): Product
{
    static $n = 0;
    $n++;

    return Product::create([
        'name' => ['en' => "Btr product {$n}", 'ar' => "منتج {$n}"],
        'slug' => "btr-product-{$n}",
        'description' => ['en' => 'd', 'ar' => 'و'],
        'price' => 100,
        'quantity' => 50,
        'status' => true,
        'product_type' => 'simple',
        'item_type' => ItemType::PHYSICAL,
        'sku' => "BTR-SKU-{$n}",
    ]);
}

function btrLocation(Warehouse $wh): Location
{
    static $n = 0;
    $n++;

    return Location::create([
        'warehouse_id' => $wh->id,
        'code' => "BTR-BIN-{$n}",
        'name' => "Bin {$n}",
        'barcode' => "BTR-LOC-BC-{$n}",
        'status' => 'active',
        'type' => 'storage',
        'priority' => 1,
    ]);
}

function btrPlacement(Warehouse $wh, Product $product, Location $location, int $quantity = 20): ProductLocation
{
    return ProductLocation::create([
        'product_id' => $product->id,
        'location_id' => $location->id,
        'warehouse_id' => $wh->id,
        'quantity' => $quantity,
    ]);
}

function btrOrder(string $status = 'processing'): Order
{
    static $n = 0;
    $n++;

    return Order::create([
        'user_id' => User::factory()->create(['type' => 'customer', 'email' => "btr{$n}@example.test"])->id,
        'name' => 'Mohammed',
        'user_phone' => '+201151410813',
        'status' => $status,
        'price' => 100,
        'total_price' => 100,
        'shipping_type' => 'local',
    ]);
}

function btrFulfillment(Warehouse $wh, string $status = 'pending', ?Order $order = null): Fulfillment
{
    static $n = 0;
    $n++;

    return Fulfillment::create([
        'order_id' => ($order ?? btrOrder())->id,
        'warehouse_id' => $wh->id,
        'warehouse_code' => $wh->code,
        'warehouse_name' => $wh->name,
        'fulfillment_number' => 'BTR-'.$n,
        'status' => $status,
        'priority' => 'normal',
    ]);
}

function btrItem(Fulfillment $fulfillment, Product $product, ?ProductLocation $placement, float $quantity = 2): FulfillmentItem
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

it('creates a batch, replays the idempotency key and validates the payload', function () {
    $wh = btrWarehouse();
    $product = btrProduct();
    $placement = btrPlacement($wh, $product, btrLocation($wh));
    $fulfillment = btrFulfillment($wh);
    btrItem($fulfillment, $product, $placement, 2);

    btrUser();

    $created = $this->postJson('/api/v1/admin/batches', [
        'fulfillment_ids' => [$fulfillment->id],
        'idempotency_key' => 'btr-key-1',
    ])
        ->assertCreated()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonCount(1, 'data.tasks');

    expect($fulfillment->fresh()->status)->toBe('picking');

    $this->postJson('/api/v1/admin/batches', [
        'fulfillment_ids' => [$fulfillment->id],
        'idempotency_key' => 'btr-key-1',
    ])
        ->assertOk()
        ->assertJsonPath('data.id', $created->json('data.id'));

    expect(FulfillmentBatch::count())->toBe(1);

    $this->postJson('/api/v1/admin/batches', [])->assertStatus(422);
});

it('lists batches scoped to the actor warehouse with filters', function () {
    $wh = btrWarehouse();
    $other = btrWarehouse();
    $product = btrProduct();
    $placement = btrPlacement($wh, $product, btrLocation($wh));

    $mine = btrFulfillment($wh);
    btrItem($mine, $product, $placement, 1);
    $foreign = btrFulfillment($other);
    btrItem($foreign, $product, btrPlacement($other, $product, btrLocation($other)), 1);

    btrUser();

    $this->postJson('/api/v1/admin/batches', ['fulfillment_ids' => [$mine->id]])->assertCreated();
    $this->postJson('/api/v1/admin/batches', ['fulfillment_ids' => [$foreign->id], 'warehouse_id' => $other->id])->assertCreated();

    btrUser(['batch.index', 'view-fulfillment', 'batch.operate'], $wh->id);

    $this->getJson('/api/v1/admin/batches')
        ->assertOk()
        ->assertJsonCount(1, 'data.data')
        ->assertJsonPath('data.data.0.warehouse_id', $wh->id);

    $this->getJson('/api/v1/admin/batches?status=pending')
        ->assertOk()
        ->assertJsonCount(1, 'data.data');

    $this->getJson('/api/v1/admin/batches?status=cancelled')
        ->assertOk()
        ->assertJsonCount(0, 'data.data');
});

it('shows a batch with its tasks and returns the next task', function () {
    $wh = btrWarehouse();
    $product = btrProduct();
    $placement = btrPlacement($wh, $product, btrLocation($wh));
    $fulfillment = btrFulfillment($wh);
    btrItem($fulfillment, $product, $placement, 2);

    btrUser();
    $batchId = $this->postJson('/api/v1/admin/batches', ['fulfillment_ids' => [$fulfillment->id]])
        ->assertCreated()
        ->json('data.id');

    $this->getJson('/api/v1/admin/batches/'.$batchId)
        ->assertOk()
        ->assertJsonPath('data.id', $batchId)
        ->assertJsonCount(1, 'data.tasks')
        ->assertJsonPath('data.tasks.0.status', 'pending');

    $this->getJson('/api/v1/admin/batches/'.$batchId.'/next-task')
        ->assertOk()
        ->assertJsonPath('data.batch_id', $batchId)
        ->assertJsonPath('data.status', 'pending');

    $this->getJson('/api/v1/admin/batches/999999')->assertNotFound();
});

it('lists pending fulfillments for the resolved warehouse', function () {
    $wh = btrWarehouse();
    $product = btrProduct();
    $placement = btrPlacement($wh, $product, btrLocation($wh));
    $fulfillment = btrFulfillment($wh);
    btrItem($fulfillment, $product, $placement, 2);

    btrUser();

    $this->getJson('/api/v1/admin/batches/pending-fulfillments')
        ->assertOk()
        ->assertJsonPath('data.0.id', $fulfillment->id);

    $this->getJson('/api/v1/admin/batches/pending-fulfillments?warehouse_id='.$wh->id.'&limit=5')
        ->assertOk()
        ->assertJsonPath('data.0.id', $fulfillment->id);
});

it('assigns, starts and refuses a second assignment with 409', function () {
    $wh = btrWarehouse();
    $product = btrProduct();
    $placement = btrPlacement($wh, $product, btrLocation($wh));
    $fulfillment = btrFulfillment($wh);
    btrItem($fulfillment, $product, $placement, 2);

    btrUser();
    $batchId = $this->postJson('/api/v1/admin/batches', ['fulfillment_ids' => [$fulfillment->id]])->json('data.id');

    $first = User::factory()->create(['type' => 'admin', 'warehouse_id' => $wh->id]);
    $second = User::factory()->create(['type' => 'admin', 'warehouse_id' => $wh->id]);

    $this->postJson('/api/v1/admin/batches/'.$batchId.'/assign', ['user_id' => $first->id])
        ->assertOk()
        ->assertJsonPath('data.assigned_to', $first->id)
        ->assertJsonPath('data.status', 'assigned');

    $this->postJson('/api/v1/admin/batches/'.$batchId.'/assign', ['user_id' => $second->id])
        ->assertStatus(409);

    $this->postJson('/api/v1/admin/batches/'.$batchId.'/assign', [])
        ->assertStatus(422);

    $this->postJson('/api/v1/admin/batches/'.$batchId.'/start')
        ->assertOk()
        ->assertJsonPath('data.started_at', fn ($value) => $value !== null);
});

it('refuses reassignment without batch.manage and allows it with it', function () {
    $wh = btrWarehouse();
    $product = btrProduct();
    $placement = btrPlacement($wh, $product, btrLocation($wh));
    $fulfillment = btrFulfillment($wh);
    btrItem($fulfillment, $product, $placement, 2);

    btrUser();
    $batchId = $this->postJson('/api/v1/admin/batches', ['fulfillment_ids' => [$fulfillment->id]])->json('data.id');

    $first = User::factory()->create(['type' => 'admin', 'warehouse_id' => $wh->id]);
    $second = User::factory()->create(['type' => 'admin', 'warehouse_id' => $wh->id]);
    $this->postJson('/api/v1/admin/batches/'.$batchId.'/assign', ['user_id' => $first->id])->assertOk();

    btrUser(['batch.assign', 'batch.operate', 'view-fulfillment'], $wh->id);

    $this->postJson('/api/v1/admin/batches/'.$batchId.'/assign', ['user_id' => $second->id, 'reassign' => true])
        ->assertForbidden();

    btrUser(['batch.assign', 'batch.manage', 'batch.operate', 'view-fulfillment'], $wh->id);

    $this->postJson('/api/v1/admin/batches/'.$batchId.'/assign', ['user_id' => $second->id, 'reassign' => true])
        ->assertOk()
        ->assertJsonPath('data.assigned_to', $second->id);
});

it('refreshes progress, refuses strict completion while tasks are open and completes when picked', function () {
    $wh = btrWarehouse();
    $product = btrProduct();
    $placement = btrPlacement($wh, $product, btrLocation($wh));
    $fulfillment = btrFulfillment($wh);
    $item = btrItem($fulfillment, $product, $placement, 2);

    btrUser();
    $batchId = $this->postJson('/api/v1/admin/batches', ['fulfillment_ids' => [$fulfillment->id]])->json('data.id');
    $picker = User::factory()->create(['type' => 'admin', 'warehouse_id' => $wh->id]);
    $this->postJson('/api/v1/admin/batches/'.$batchId.'/assign', ['user_id' => $picker->id])->assertOk();
    $this->postJson('/api/v1/admin/batches/'.$batchId.'/start')->assertOk();

    $this->postJson('/api/v1/admin/batches/'.$batchId.'/refresh-progress')
        ->assertOk()
        ->assertJsonPath('data.status', 'picking');

    $this->postJson('/api/v1/admin/batches/'.$batchId.'/complete')->assertStatus(422);

    PickingTask::where('batch_id', $batchId)->update(['status' => 'picked', 'quantity_picked' => 2]);
    $item->update(['quantity_picked' => 2, 'status' => 'picked']);

    $this->postJson('/api/v1/admin/batches/'.$batchId.'/refresh-progress')
        ->assertOk()
        ->assertJsonPath('data.status', 'completed');
});

it('cancels with a reason, retries skipped tasks and confirms a location pick', function () {
    $wh = btrWarehouse();
    $product = btrProduct();
    $location = btrLocation($wh);
    $placement = btrPlacement($wh, $product, $location);
    $fulfillment = btrFulfillment($wh);
    $item = btrItem($fulfillment, $product, $placement, 4);

    btrUser();
    $batchId = $this->postJson('/api/v1/admin/batches', ['fulfillment_ids' => [$fulfillment->id]])->json('data.id');
    $picker = User::factory()->create(['type' => 'admin', 'warehouse_id' => $wh->id]);
    $this->postJson('/api/v1/admin/batches/'.$batchId.'/assign', ['user_id' => $picker->id])->assertOk();
    $this->postJson('/api/v1/admin/batches/'.$batchId.'/start')->assertOk();

    $task = PickingTask::where('batch_id', $batchId)->firstOrFail();
    $task->update(['status' => 'skipped']);

    $this->postJson('/api/v1/admin/batches/'.$batchId.'/retry', [])->assertStatus(422);

    $this->postJson('/api/v1/admin/batches/'.$batchId.'/retry', ['reason' => 'found stock'])
        ->assertOk()
        ->assertJsonCount(1, 'data');

    $this->postJson('/api/v1/admin/batches/'.$batchId.'/confirm-location', [
        'location' => $location->barcode,
        'product' => $product->sku,
        'quantity' => 1,
    ])
        ->assertOk()
        ->assertJsonPath('data.updated_task_ids', fn ($ids) => is_array($ids) && count($ids) >= 1);

    $this->postJson('/api/v1/admin/batches/'.$batchId.'/cancel', [])->assertStatus(422);

    $this->postJson('/api/v1/admin/batches/'.$batchId.'/cancel', ['reason' => 'wave abandoned'])
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled');
});

it('gates every batch route behind its permission', function () {
    btrUser(['view-fulfillment']);

    $this->getJson('/api/v1/admin/batches')->assertForbidden();
    $this->getJson('/api/v1/admin/batches/1')->assertForbidden();
    $this->getJson('/api/v1/admin/batches/pending-fulfillments')->assertForbidden();
    $this->getJson('/api/v1/admin/batches/1/next-task')->assertForbidden();
    $this->postJson('/api/v1/admin/batches', ['fulfillment_ids' => [1]])->assertForbidden();
    $this->postJson('/api/v1/admin/batches/1/assign', ['user_id' => 1])->assertForbidden();
    $this->postJson('/api/v1/admin/batches/1/start')->assertForbidden();
    $this->postJson('/api/v1/admin/batches/1/refresh-progress')->assertForbidden();
    $this->postJson('/api/v1/admin/batches/1/complete')->assertForbidden();
    $this->postJson('/api/v1/admin/batches/1/cancel', ['reason' => 'x'])->assertForbidden();
    $this->postJson('/api/v1/admin/batches/1/retry', ['reason' => 'x'])->assertForbidden();
    $this->postJson('/api/v1/admin/batches/1/confirm-location', [
        'location' => 'L', 'product' => 'P', 'quantity' => 1,
    ])->assertForbidden();
});
