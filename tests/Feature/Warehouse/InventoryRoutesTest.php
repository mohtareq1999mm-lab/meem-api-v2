<?php

// B9b: inventory intake/transfer/placements/overview/operations routes (legacy Rest/Routes.php 726-742).

use App\Enums\ItemType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\Product\Models\Product;
use Modules\Product\Models\ProductVariant;
use Modules\Users\Models\User;
use Modules\Warehouse\Models\InventoryOperation;
use Modules\Warehouse\Models\Location;
use Modules\Warehouse\Models\ProductLocation;
use Modules\Warehouse\Models\Warehouse;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

const INV_ALL = ['manage-warehouse', 'inventory-adjust', 'view-location', 'inventory.receive', 'inventory.transfer', 'inventory.product-placements', 'inventory.overview', 'inventory.operations.index', 'inventory.operations.show'];

function invAdmin(array $permissions = INV_ALL): User
{
    $user = User::factory()->create(['type' => 'admin']);
    foreach ($permissions as $p) {
        Permission::findOrCreate($p, 'api');
        $user->givePermissionTo($p);
    }
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function invWarehouse(): Warehouse
{
    static $n = 0;
    $n++;

    return Warehouse::create(['code' => "IW{$n}", 'name' => "Inv warehouse {$n}"]);
}

function invLocation(Warehouse $wh, array $overrides = []): Location
{
    static $n = 0;
    $n++;

    return Location::create(array_merge(['warehouse_id' => $wh->id, 'code' => "IB-{$n}", 'name' => "Bin {$n}"], $overrides));
}

function invProduct(array $overrides = []): Product
{
    static $n = 0;
    $n++;

    return Product::create(array_merge([
        'name' => ['en' => "Inv product {$n}", 'ar' => "منتج {$n}"],
        'slug' => "inv-product-{$n}",
        'description' => ['en' => 'd', 'ar' => 'و'],
        'price' => 100,
        'quantity' => 5,
        'status' => true,
        'product_type' => 'simple',
        'item_type' => ItemType::PHYSICAL,
    ], $overrides));
}

function invVariant(Product $product, array $overrides = []): ProductVariant
{
    return ProductVariant::create(array_merge([
        'product_id' => $product->id,
        'price' => 100,
        'stock_quantity' => 3,
    ], $overrides));
}

function invPlace(Product $product, Location $loc, float $qty, ?int $variantId = null): ProductLocation
{
    return ProductLocation::create([
        'product_id' => $product->id,
        'product_variant_id' => $variantId,
        'location_id' => $loc->id,
        'warehouse_id' => $loc->warehouse_id,
        'quantity' => $qty,
        'allocated_hint' => 0,
    ]);
}

function invRows($response): array
{
    return $response->json('data.data') ?? $response->json('data');
}

it('rejects the inventory routes without a token', function () {
    $this->postJson('/api/v1/admin/locations/1/stock-receipts', [])->assertUnauthorized();
    $this->postJson('/api/v1/admin/stock-transfers', [])->assertUnauthorized();
    $this->getJson('/api/v1/admin/products/1/placements')->assertUnauthorized();
    $this->getJson('/api/v1/admin/inventory/overview')->assertUnauthorized();
    $this->getJson('/api/v1/admin/inventory/operations')->assertUnauthorized();
    $this->getJson('/api/v1/admin/inventory/operations/some-key')->assertUnauthorized();
});

it('gates every route on its permission', function () {
    $wh = invWarehouse();
    $loc = invLocation($wh);
    $product = invProduct();
    invAdmin(['manage-warehouse', 'inventory-adjust', 'view-location']);

    $this->postJson("/api/v1/admin/locations/{$loc->id}/stock-receipts", [])->assertForbidden();
    $this->postJson('/api/v1/admin/stock-transfers', [])->assertForbidden();
    $this->getJson("/api/v1/admin/products/{$product->id}/placements")->assertForbidden();
    $this->getJson('/api/v1/admin/inventory/overview')->assertForbidden();
    $this->getJson('/api/v1/admin/inventory/operations')->assertForbidden();
    $this->getJson('/api/v1/admin/inventory/operations/some-key')->assertForbidden();
});

it('receives stock, bumps the authority and placement, and replays a completed key', function () {
    invAdmin();
    $wh = invWarehouse();
    $loc = invLocation($wh);
    $product = invProduct(['quantity' => 5]);

    $payload = ['product_id' => $product->id, 'quantity' => 10, 'reference' => 'PO-1', 'idempotency_key' => 'inv-rcv-1'];

    $this->postJson("/api/v1/admin/locations/{$loc->id}/stock-receipts", $payload)
        ->assertCreated()
        ->assertJsonPath('message', __('wms.stock.receipt_ok'))
        ->assertJsonPath('data.replayed', false)
        ->assertJsonPath('data.operation.received_quantity', 10)
        ->assertJsonPath('data.operation.warehouse_id', $wh->id);

    expect((int) $product->fresh()->stock_quantity)->toBe(15)
        ->and((float) ProductLocation::where('location_id', $loc->id)->where('product_id', $product->id)->value('quantity'))->toBe(10.0)
        ->and(InventoryOperation::where('idempotency_key', 'inv-rcv-1')->value('status'))->toBe('completed');

    $this->postJson("/api/v1/admin/locations/{$loc->id}/stock-receipts", $payload)
        ->assertOk()
        ->assertJsonPath('message', __('wms.stock.receipt_replay'))
        ->assertJsonPath('data.replayed', true);

    expect((int) $product->fresh()->stock_quantity)->toBe(15);
});

it('runs a keyless receipt once without a ledger row', function () {
    invAdmin();
    $loc = invLocation(invWarehouse());
    $product = invProduct();

    $this->postJson("/api/v1/admin/locations/{$loc->id}/stock-receipts", [
        'product_id' => $product->id, 'quantity' => 2,
    ])->assertCreated();

    expect(InventoryOperation::count())->toBe(0);
});

it('rejects reusing a key with a different payload as a 409 conflict', function () {
    invAdmin();
    $loc = invLocation(invWarehouse());
    $product = invProduct();

    $this->postJson("/api/v1/admin/locations/{$loc->id}/stock-receipts", [
        'product_id' => $product->id, 'quantity' => 3, 'idempotency_key' => 'inv-dup-1',
    ])->assertCreated();

    $this->postJson("/api/v1/admin/locations/{$loc->id}/stock-receipts", [
        'product_id' => $product->id, 'quantity' => 4, 'idempotency_key' => 'inv-dup-1',
    ])->assertConflict();

    expect((int) $product->fresh()->stock_quantity)->toBe(8);
});

it('refuses unknown, inactive, occupied and foreign-warehouse receipt targets', function () {
    invAdmin();
    $wh = invWarehouse();
    $other = invWarehouse();
    $product = invProduct();
    $occupant = invProduct();

    $this->postJson('/api/v1/admin/locations/999999/stock-receipts', [
        'product_id' => $product->id, 'quantity' => 1,
    ])->assertNotFound()->assertJsonPath('message', __('wms.stock.location_not_found'));

    $inactive = invLocation($wh, ['status' => 'inactive']);
    $this->postJson("/api/v1/admin/locations/{$inactive->id}/stock-receipts", [
        'product_id' => $product->id, 'quantity' => 1,
    ])->assertUnprocessable();

    $occupied = invLocation($wh);
    invPlace($occupant, $occupied, 4);
    $this->postJson("/api/v1/admin/locations/{$occupied->id}/stock-receipts", [
        'product_id' => $product->id, 'quantity' => 1,
    ])->assertUnprocessable();

    $loc = invLocation($wh);
    $this->postJson("/api/v1/admin/locations/{$loc->id}/stock-receipts", [
        'product_id' => $product->id, 'quantity' => 1, 'warehouse_id' => $other->id,
    ])->assertUnprocessable();
});

it('refuses digital products and variant parents without a variant on receive', function () {
    invAdmin();
    $wh = invWarehouse();
    $digital = invProduct(['item_type' => ItemType::DIGITAL]);
    $variable = invProduct(['product_type' => 'variable']);
    invVariant($variable);

    $locDigital = invLocation($wh);
    $this->postJson("/api/v1/admin/locations/{$locDigital->id}/stock-receipts", [
        'product_id' => $digital->id, 'quantity' => 1,
    ])->assertUnprocessable();

    $locVariable = invLocation($wh);
    $this->postJson("/api/v1/admin/locations/{$locVariable->id}/stock-receipts", [
        'product_id' => $variable->id, 'quantity' => 1,
    ])->assertUnprocessable();
});

it('transfers stock between locations without touching the authority, and replays', function () {
    invAdmin();
    $wh = invWarehouse();
    $source = invLocation($wh);
    $destination = invLocation($wh);
    $product = invProduct(['quantity' => 10]);
    invPlace($product, $source, 10);

    $payload = [
        'product_id' => $product->id,
        'source_location_id' => $source->id,
        'destination_location_id' => $destination->id,
        'quantity' => 4,
        'idempotency_key' => 'inv-tr-1',
    ];

    $this->postJson('/api/v1/admin/stock-transfers', $payload)
        ->assertCreated()
        ->assertJsonPath('message', __('wms.stock.transfer_ok'))
        ->assertJsonPath('data.operation.transferred_quantity', 4);

    expect((float) ProductLocation::where('location_id', $source->id)->value('quantity'))->toBe(6.0)
        ->and((float) ProductLocation::where('location_id', $destination->id)->value('quantity'))->toBe(4.0)
        ->and((int) $product->fresh()->stock_quantity)->toBe(10);

    $this->postJson('/api/v1/admin/stock-transfers', $payload)
        ->assertOk()
        ->assertJsonPath('message', __('wms.stock.transfer_replay'));
});

it('refuses same-location, cross-warehouse, stockless and insufficient transfers', function () {
    invAdmin();
    $wh = invWarehouse();
    $other = invWarehouse();
    $source = invLocation($wh);
    $destination = invLocation($wh);
    $foreign = invLocation($other);
    $product = invProduct(['quantity' => 10]);
    invPlace($product, $source, 2);

    $base = ['product_id' => $product->id, 'quantity' => 1];

    $this->postJson('/api/v1/admin/stock-transfers', $base + [
        'source_location_id' => $source->id, 'destination_location_id' => $source->id,
    ])->assertUnprocessable()->assertJsonPath('message', __('wms.stock.transfer_same'));

    $this->postJson('/api/v1/admin/stock-transfers', $base + [
        'source_location_id' => $source->id, 'destination_location_id' => $foreign->id,
    ])->assertUnprocessable()->assertJsonPath('message', __('wms.stock.transfer_cross'));

    $empty = invLocation($wh);
    $this->postJson('/api/v1/admin/stock-transfers', $base + [
        'source_location_id' => $empty->id, 'destination_location_id' => $destination->id,
    ])->assertUnprocessable();

    $this->postJson('/api/v1/admin/stock-transfers', [
        'product_id' => $product->id, 'quantity' => 5,
        'source_location_id' => $source->id, 'destination_location_id' => $destination->id,
    ])->assertUnprocessable();
});

it('lists placements for the global and scoped actors and applies the variant filter', function () {
    $wh = invWarehouse();
    $other = invWarehouse();
    $product = invProduct(['quantity' => 7]);
    invPlace($product, invLocation($wh), 3);
    invPlace($product, invLocation($wh), 2);
    invPlace($product, invLocation($other), 9);

    invAdmin();
    expect(invRows($this->getJson("/api/v1/admin/products/{$product->id}/placements")->assertOk())['placements'])->toHaveCount(3)
        ->and(invRows($this->getJson("/api/v1/admin/products/{$product->id}/placements?warehouse_id={$other->id}")->assertOk())['placements'])->toHaveCount(1);

    $scoped = invAdmin(['inventory.product-placements', 'view-location']);
    $scoped->forceFill(['warehouse_id' => $wh->id])->save();
    expect(invRows($this->getJson("/api/v1/admin/products/{$product->id}/placements")->assertOk())['placements'])->toHaveCount(2);
    // Legacy quirk pinned: on placements a scoped actor's ?warehouse_id is ignored (their home
    // warehouse always wins); only the operations list 404s a foreign requested scope.
    expect(invRows($this->getJson("/api/v1/admin/products/{$product->id}/placements?warehouse_id={$other->id}")->assertOk())['placements'])->toHaveCount(2);

    invAdmin(['inventory.product-placements', 'view-location']);
    $this->getJson("/api/v1/admin/products/{$product->id}/placements")->assertForbidden();

    invAdmin();
    $this->getJson('/api/v1/admin/products/999999/placements')->assertNotFound()
        ->assertJsonPath('message', __('wms.stock.product_not_found'));
});

it('returns 404 for a missing variant filter and 422 for a foreign variant', function () {
    invAdmin();
    $wh = invWarehouse();
    $product = invProduct(['product_type' => 'variable', 'quantity' => 0]);
    $variant = invVariant($product);
    $otherProduct = invProduct();

    $this->getJson("/api/v1/admin/products/{$product->id}/placements?product_variant_id=999999")
        ->assertNotFound()->assertJsonPath('message', __('wms.stock.variant_not_found'));

    $this->getJson("/api/v1/admin/products/{$otherProduct->id}/placements?product_variant_id={$variant->id}")
        ->assertUnprocessable();
});

it('returns the inventory overview with global totals and scoped bins', function () {
    invAdmin();
    $wh = invWarehouse();
    $other = invWarehouse();
    invProduct(['quantity' => 5]);
    invProduct(['quantity' => 7]);
    $variable = invProduct(['product_type' => 'variable', 'quantity' => 100]);
    invVariant($variable, ['stock_quantity' => 3]);
    invLocation($wh);
    invLocation($wh);
    invLocation($other);
    InventoryOperation::create([
        'idempotency_key' => 'inv-ov-1', 'operation' => 'receipt', 'product_id' => 1,
        'warehouse_id' => $wh->id, 'quantity' => 1, 'status' => 'completed',
    ]);

    $this->getJson('/api/v1/admin/inventory/overview')->assertOk()
        ->assertJsonPath('data.total_sku_units', 15)
        ->assertJsonPath('data.simple_units', 12)
        ->assertJsonPath('data.variant_units', 3)
        ->assertJsonPath('data.totals_scope', 'global')
        ->assertJsonPath('data.active_bins', 3)
        ->assertJsonPath('data.today_transactions', 1);

    $this->getJson("/api/v1/admin/inventory/overview?warehouse_id={$wh->id}")->assertOk()
        ->assertJsonPath('data.total_sku_units', 15)
        ->assertJsonPath('data.active_bins', 2)
        ->assertJsonPath('data.warehouse_id', $wh->id);
});

it('lists and filters ledger operations inside the actor scope', function () {
    $wh = invWarehouse();
    $other = invWarehouse();
    $loc = invLocation($wh);
    $product = invProduct();

    invAdmin();
    $this->postJson("/api/v1/admin/locations/{$loc->id}/stock-receipts", [
        'product_id' => $product->id, 'quantity' => 2, 'reference' => 'PO-9', 'idempotency_key' => 'inv-ops-1',
    ])->assertCreated();

    $rows = invRows($this->getJson('/api/v1/admin/inventory/operations')->assertOk());
    expect($rows)->toHaveCount(1)
        ->and($rows[0]['operation'])->toBe('receipt')
        ->and($rows[0]['key'])->toBe('inv-ops-1');

    expect(invRows($this->getJson('/api/v1/admin/inventory/operations?operation=transfer')->assertOk()))->toHaveCount(0);
    expect(invRows($this->getJson('/api/v1/admin/inventory/operations?reference=PO-9')->assertOk()))->toHaveCount(1);

    $scoped = invAdmin(['inventory.operations.index', 'view-location']);
    $scoped->forceFill(['warehouse_id' => $wh->id])->save();
    expect(invRows($this->getJson('/api/v1/admin/inventory/operations')->assertOk()))->toHaveCount(1);
    $this->getJson("/api/v1/admin/inventory/operations?warehouse_id={$other->id}")->assertNotFound();

    invAdmin(['inventory.operations.index', 'view-location']);
    $this->getJson('/api/v1/admin/inventory/operations')->assertForbidden();
});

it('fetches an operation by key and hides foreign operations from scoped actors', function () {
    $wh = invWarehouse();
    $other = invWarehouse();
    $loc = invLocation($wh);
    $product = invProduct();

    invAdmin();
    $this->postJson("/api/v1/admin/locations/{$loc->id}/stock-receipts", [
        'product_id' => $product->id, 'quantity' => 2, 'idempotency_key' => 'inv-show-1',
    ])->assertCreated();

    $this->getJson('/api/v1/admin/inventory/operations/inv-show-1')->assertOk()
        ->assertJsonPath('message', __('wms.stock.operation_fetched'))
        ->assertJsonPath('data.key', 'inv-show-1')
        ->assertJsonPath('data.status', 'completed');

    $this->getJson('/api/v1/admin/inventory/operations/no-such-key')->assertNotFound()
        ->assertJsonPath('message', __('wms.stock.operation_not_found'));

    $scoped = invAdmin(['inventory.operations.show', 'view-location']);
    $scoped->forceFill(['warehouse_id' => $other->id])->save();
    $this->getJson('/api/v1/admin/inventory/operations/inv-show-1')->assertNotFound();

    $scoped->forceFill(['warehouse_id' => $wh->id])->save();
    $this->getJson('/api/v1/admin/inventory/operations/inv-show-1')->assertOk();
});

it('denies warehouse-scoped actors writes in a foreign warehouse', function () {
    $home = invWarehouse();
    $foreign = invWarehouse();
    $loc = invLocation($foreign);
    $product = invProduct();

    $scoped = invAdmin(['inventory.receive', 'inventory.transfer', 'inventory-adjust', 'view-location']);
    $scoped->forceFill(['warehouse_id' => $home->id])->save();

    $this->postJson("/api/v1/admin/locations/{$loc->id}/stock-receipts", [
        'product_id' => $product->id, 'quantity' => 1,
    ])->assertForbidden();

    $source = invLocation($home);
    invPlace($product, $source, 5);
    $this->postJson('/api/v1/admin/stock-transfers', [
        'product_id' => $product->id, 'quantity' => 1,
        'source_location_id' => $source->id, 'destination_location_id' => $loc->id,
    ])->assertForbidden();
});
