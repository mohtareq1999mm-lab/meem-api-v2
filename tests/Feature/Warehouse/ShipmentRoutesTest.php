<?php

// B9c14: the WMS shipment HTTP surface (legacy Rest/Routes.php 708-728, Wms\ShipmentController and
// ShippingProviderOverrideController).

use App\Enums\ItemType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\Order\Models\Order;
use Modules\Order\Models\OrderProduct;
use Modules\Order\Models\Shipment;
use Modules\Order\Services\ShipmentService;
use Modules\Product\Models\Product;
use Modules\Users\Models\User;
use Modules\Warehouse\Models\Fulfillment;
use Modules\Warehouse\Models\FulfillmentItem;
use Modules\Warehouse\Models\Location;
use Modules\Warehouse\Models\ProductLocation;
use Modules\Warehouse\Models\Warehouse;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

const WSHP_ALL = [
    'view-shipment', 'create-shipment', 'update-shipment', 'shipping-provider.override',
    'wms-shipments.index', 'wms-shipments.show', 'wms-shipments.create', 'wms-shipments.bulk-create',
    'wms-shipments.bulk-dispatch', 'wms-shipments.bulk-deliver', 'wms-shipments.dispatch',
    'wms-shipments.deliver', 'wms-shipments.cancel', 'wms-shipments.manual-correct',
];

function wshpUser(?int $warehouseId = null, array $permissions = WSHP_ALL): User
{
    $user = User::factory()->create(['type' => 'admin', 'warehouse_id' => $warehouseId]);
    foreach ($permissions as $p) {
        Permission::findOrCreate($p, 'api');
        $user->givePermissionTo($p);
    }
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function wshpWarehouse(): Warehouse
{
    static $n = 0;
    $n++;

    return Warehouse::create([
        'code' => "WSHPW{$n}",
        'name' => "Shipment HTTP warehouse {$n}",
        'is_default' => Warehouse::where('is_default', true)->doesntExist(),
    ]);
}

function wshpFulfillment(string $status = 'ready_to_ship', ?Warehouse $warehouse = null): Fulfillment
{
    static $n = 0;
    $n++;

    $warehouse ??= wshpWarehouse();

    $product = Product::create([
        'name' => ['en' => "Shipment HTTP product {$n}", 'ar' => "منتج {$n}"],
        'slug' => "wsh-product-{$n}",
        'description' => ['en' => 'd', 'ar' => 'و'],
        'price' => 100,
        'quantity' => 50,
        'status' => true,
        'product_type' => 'simple',
        'item_type' => ItemType::PHYSICAL,
        'sku' => "WSHP-SKU-{$n}",
    ]);

    $order = Order::create([
        'user_id' => User::factory()->create(['type' => 'customer', 'email' => "wsh{$n}@example.test"])->id,
        'name' => 'Mohammed',
        'user_phone' => '+201151410813',
        'status' => 'processing',
        'price' => 100,
        'total_price' => 100,
        'shipping_type' => 'local',
    ]);

    $location = Location::create([
        'warehouse_id' => $warehouse->id,
        'code' => "WSHP-BIN-{$n}",
        'name' => "Bin {$n}",
        'barcode' => "WSHP-LOC-BC-{$n}",
        'status' => 'active',
        'type' => 'storage',
        'priority' => 1,
    ]);

    $placement = ProductLocation::create([
        'product_id' => $product->id,
        'location_id' => $location->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => 20,
    ]);

    $fulfillment = Fulfillment::create([
        'order_id' => $order->id,
        'warehouse_id' => $warehouse->id,
        'warehouse_code' => $warehouse->code,
        'warehouse_name' => $warehouse->name,
        'fulfillment_number' => 'WSHP-'.$n,
        'status' => $status,
        'priority' => 'normal',
    ]);

    $orderItem = OrderProduct::create([
        'order_id' => $order->id,
        'product_id' => $product->id,
        'product_name' => $product->name,
        'product_quantity' => 2,
        'product_price' => 100,
        'product_total_price' => 200,
        'item_type' => ItemType::PHYSICAL,
    ]);

    FulfillmentItem::create([
        'fulfillment_id' => $fulfillment->id,
        'order_item_id' => $orderItem->id,
        'product_id' => $product->id,
        'product_location_id' => $placement->id,
        'quantity' => 2,
        'quantity_picked' => 2,
        'status' => 'picked',
        'picked_at' => now(),
    ]);

    return $fulfillment;
}

function wshpShipment(Fulfillment $fulfillment, ?string $key = null): Shipment
{
    return app(ShipmentService::class)->createForFulfillment($fulfillment, ['courier' => 'internal'], $key);
}

it('creates a shipment over HTTP, replays it as 200 and refuses a key bound elsewhere with 409', function () {
    $warehouse = wshpWarehouse();
    $fulfillment = wshpFulfillment('ready_to_ship', $warehouse);
    wshpUser((int) $warehouse->id);

    $created = $this->postJson("/api/v1/admin/fulfillments/{$fulfillment->id}/shipments", [
        'courier' => 'internal',
        'idempotency_key' => 'http-key-1',
    ]);

    $created->assertStatus(201);
    expect($created->json('data.fulfillment_id'))->toBe($fulfillment->id)
        ->and($created->json('data.status'))->toBe('label_created');

    $replay = $this->postJson("/api/v1/admin/fulfillments/{$fulfillment->id}/shipments", [
        'courier' => 'internal',
        'idempotency_key' => 'http-key-1',
    ]);
    $replay->assertStatus(200);
    expect($replay->json('data.id'))->toBe($created->json('data.id'));

    $other = wshpFulfillment('ready_to_ship', $warehouse);
    $this->postJson("/api/v1/admin/fulfillments/{$other->id}/shipments", ['idempotency_key' => 'http-key-1'])
        ->assertStatus(409);

    $notReady = wshpFulfillment('picked', $warehouse);
    $this->postJson("/api/v1/admin/fulfillments/{$notReady->id}/shipments", [])
        ->assertStatus(422);
});

it('lists and shows shipments inside the actor warehouse and hides a foreign warehouse shipment', function () {
    $fulfillment = wshpFulfillment();
    $shipment = wshpShipment($fulfillment);

    wshpUser((int) $fulfillment->warehouse_id);

    $this->getJson('/api/v1/admin/shipments?fulfillment_id='.$fulfillment->id)
        ->assertStatus(200)
        ->assertJsonPath('data.0.id', $shipment->id);

    $this->getJson("/api/v1/admin/shipments/{$shipment->id}")
        ->assertStatus(200)
        ->assertJsonPath('data.fulfillment_id', $fulfillment->id);

    // A foreign warehouse actor cannot see the row (404 anti-enumeration on reads).
    $foreign = wshpWarehouse();
    wshpUser((int) $foreign->id);

    $this->getJson("/api/v1/admin/shipments/{$shipment->id}")->assertStatus(404);
});

it('dispatches, delivers and cancels a shipment over HTTP', function () {
    $warehouse = wshpWarehouse();
    $fulfillment = wshpFulfillment('ready_to_ship', $warehouse);
    $shipment = wshpShipment($fulfillment);
    wshpUser((int) $warehouse->id);

    $this->postJson("/api/v1/admin/shipments/{$shipment->id}/dispatch", ['notes' => 'handed over'])
        ->assertStatus(200)
        ->assertJsonPath('data.status', 'picked_up');

    $this->postJson("/api/v1/admin/shipments/{$shipment->id}/deliver", ['notes' => 'signed'])
        ->assertStatus(200)
        ->assertJsonPath('data.status', 'delivered');

    // A delivered shipment is terminal: cancellation refuses loudly.
    $this->postJson("/api/v1/admin/shipments/{$shipment->id}/cancel", ['reason' => 'customer changed mind'])
        ->assertStatus(422);

    $second = wshpShipment(wshpFulfillment('ready_to_ship', $warehouse));
    $this->postJson("/api/v1/admin/shipments/{$second->id}/cancel", ['reason' => 'address wrong'])
        ->assertStatus(200)
        ->assertJsonPath('data.status', 'cancelled')
        ->assertJsonPath('data.cancel_reason', 'address wrong');
});

it('runs the bulk create, dispatch and deliver commands with per-row reporting', function () {
    $warehouse = wshpWarehouse();
    $first = wshpFulfillment('ready_to_ship', $warehouse);
    $second = wshpFulfillment('ready_to_ship', $warehouse);
    wshpUser((int) $warehouse->id);

    $bulk = $this->postJson('/api/v1/admin/fulfillments/create-shipments', [
        'fulfillment_ids' => [$first->id, $second->id],
        'courier' => 'internal',
    ]);
    $bulk->assertStatus(200);

    $ids = Shipment::whereIn('fulfillment_id', [$first->id, $second->id])->pluck('id')->all();
    expect($ids)->toHaveCount(2);

    $this->postJson('/api/v1/admin/shipments/bulk-dispatch', ['shipment_ids' => $ids])->assertStatus(200);
    expect(Shipment::whereIn('id', $ids)->pluck('status')->unique()->all())->toBe(['picked_up']);

    $this->postJson('/api/v1/admin/shipments/bulk-deliver', ['shipment_ids' => $ids])->assertStatus(200);
    expect(Shipment::whereIn('id', $ids)->pluck('status')->unique()->all())->toBe(['delivered']);
});

it('records a manual correction and refuses a reasonless one', function () {
    $warehouse = wshpWarehouse();
    $fulfillment = wshpFulfillment('ready_to_ship', $warehouse);
    $shipment = wshpShipment($fulfillment);
    wshpUser((int) $warehouse->id);

    $this->postJson("/api/v1/admin/shipments/{$shipment->id}/manual-correction", [
        'status' => 'picked_up',
        'reason' => 'carrier scan missed',
    ])
        ->assertStatus(200)
        ->assertJsonPath('data.correction.new_status', 'picked_up')
        ->assertJsonPath('data.correction.reason', 'carrier scan missed');

    $this->postJson("/api/v1/admin/shipments/{$shipment->id}/manual-correction", ['status' => 'picked_up'])
        ->assertStatus(422);
});

it('overrides the provider over HTTP and refuses an unconfigured one', function () {
    $warehouse = wshpWarehouse();
    $fulfillment = wshpFulfillment('ready_to_ship', $warehouse);
    $shipment = wshpShipment($fulfillment);
    // The override surface crosses warehouses only for a manage-warehouse
    // holder (legacy WarehouseAccess rule), which an order-only label needs.
    wshpUser((int) $warehouse->id, array_merge(WSHP_ALL, ['manage-warehouse']));

    // A fulfillment-scoped shipment already carries label evidence, so an
    // in-place provider swap refuses with the AWB lock (legacy #148 rule).
    $this->postJson("/api/v1/admin/shipments/{$shipment->id}/provider-override", [
        'provider' => 'internal',
        'reason' => 'ops decision',
    ])->assertStatus(409);

    // A row without AWB evidence can be re-assigned through the adapter.
    $plain = app(ShipmentService::class)->create([
        'order_id' => $fulfillment->order_id,
        'courier' => 'internal',
    ]);

    $this->postJson("/api/v1/admin/shipments/{$plain->id}/provider-override", [
        'provider' => 'internal',
        'reason' => 'ops decision',
    ])
        ->assertStatus(200)
        ->assertJsonPath('data.shipment_id', $plain->id)
        ->assertJsonPath('data.provider_code', 'internal');

    // A provider that deployment config does not define never reaches the service.
    $this->postJson("/api/v1/admin/shipments/{$plain->id}/provider-override", [
        'provider' => 'acme',
        'reason' => 'ops decision',
    ])->assertStatus(422);
});
