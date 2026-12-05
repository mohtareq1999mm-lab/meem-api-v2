<?php

// B9b: barcode scan (legacy Rest/Routes.php 609-613).

use App\Enums\ItemType;
use App\Models\ProductBarcode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\Product\Models\Product;
use Modules\Users\Models\User;
use Modules\Warehouse\Models\Location;
use Modules\Warehouse\Models\ProductLocation;
use Modules\Warehouse\Models\Warehouse;
use Modules\Warehouse\Services\BarcodeScanService;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function bcsAdmin(array $permissions = ['barcode.scan', 'manage-warehouse']): User
{
    $user = User::factory()->create(['type' => 'admin']);
    foreach ($permissions as $p) {
        Permission::findOrCreate($p, 'api');
        $user->givePermissionTo($p);
    }
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function bcsWarehouse(): Warehouse
{
    static $n = 0;
    $n++;

    return Warehouse::create(['code' => "BW{$n}", 'name' => "Scan warehouse {$n}"]);
}

function bcsProduct(string $sku): Product
{
    static $n = 0;
    $n++;

    return Product::create([
        'name' => ['en' => "Scan product {$n}", 'ar' => "منتج {$n}"],
        'slug' => "scan-product-{$n}",
        'description' => ['en' => 'd', 'ar' => 'و'],
        'sku' => $sku,
        'price' => 25,
        'quantity' => 9,
        'stock_quantity' => 9,
        'status' => true,
        'product_type' => 'simple',
        'item_type' => ItemType::PHYSICAL,
    ]);
}

it('requires a token and the barcode.scan permission', function () {
    $this->postJson('/api/v1/admin/barcode/scan', ['code' => 'x'])->assertUnauthorized();
    bcsAdmin(['manage-warehouse']);
    $this->postJson('/api/v1/admin/barcode/scan', ['code' => 'x'])->assertForbidden();
    $this->getJson('/api/v1/admin/barcode/scan?code=x')->assertForbidden();
});

it('detects the probable type from the raw code', function () {
    $s = new BarcodeScanService;

    expect($s->detectProbableType('LOC-01'))->toBe('location');
    expect($s->detectProbableType('A-01-02'))->toBe('location');
    // Legacy quirk pinned: the rack regex runs before the package prefixes, so PKG-123 reads as a location.
    expect($s->detectProbableType('pkg-123'))->toBe('location');
    expect($s->detectProbableType('PKG-ABC'))->toBe('package');
    expect($s->detectProbableType('6221234567890'))->toBe('product');
    expect($s->detectProbableType('12345'))->toBeNull();
    expect($s->detectProbableType('   '))->toBeNull();
});

it('validates the request', function () {
    bcsAdmin();
    $this->postJson('/api/v1/admin/barcode/scan', [])->assertStatus(422);
    $this->postJson('/api/v1/admin/barcode/scan', ['code' => 'x', 'type' => 'bogus'])->assertStatus(422);
});

it('resolves a location by barcode with its stored items, via POST and GET', function () {
    bcsAdmin();
    $wh = bcsWarehouse();
    $loc = Location::create(['warehouse_id' => $wh->id, 'code' => 'LOC-9', 'name' => 'Nine', 'barcode' => 'LB-9']);
    $product = bcsProduct('SKU-L');
    ProductLocation::create(['product_id' => $product->id, 'location_id' => $loc->id, 'warehouse_id' => $wh->id, 'quantity' => 6, 'allocated_hint' => 2]);

    $this->postJson('/api/v1/admin/barcode/scan', ['code' => 'LB-9'])
        ->assertOk()
        ->assertJsonPath('data.kind', 'location')
        ->assertJsonPath('data.detected_by', 'pattern')
        ->assertJsonPath('data.data.stored_items_count', 1)
        ->assertJsonPath('data.data.stored_items.0.sku', 'SKU-L')
        ->assertJsonPath('data.data.stored_items.0.available_quantity', 4);

    $this->getJson('/api/v1/admin/barcode/scan?code=LOC-9')
        ->assertOk()->assertJsonPath('data.detected_by', 'pattern')->assertJsonPath('data.data.warehouse.code', $wh->code);
});

it('resolves a product by sku, id and piece or carton barcode', function () {
    bcsAdmin();
    $wh = bcsWarehouse();
    $product = bcsProduct('SKU-P1');
    $loc = Location::create(['warehouse_id' => $wh->id, 'code' => 'ZZ', 'name' => 'z']);
    ProductLocation::create(['product_id' => $product->id, 'location_id' => $loc->id, 'warehouse_id' => $wh->id, 'quantity' => 3]);
    ProductBarcode::create(['product_id' => $product->id, 'piece_barcode' => 'PIECE-1', 'carton_barcode' => 'CARTON-1', 'pieces_per_carton' => 12]);

    $this->postJson('/api/v1/admin/barcode/scan', ['code' => 'SKU-P1', 'type' => 'product'])
        ->assertOk()
        ->assertJsonPath('data.kind', 'product')
        ->assertJsonPath('data.detected_by', 'explicit')
        ->assertJsonPath('data.data.placements_count', 1)
        ->assertJsonPath('data.data.available_quantity', 9);

    $this->postJson('/api/v1/admin/barcode/scan', ['code' => (string) $product->id, 'type' => 'product'])->assertOk()->assertJsonPath('data.data.sku', 'SKU-P1');
    $this->postJson('/api/v1/admin/barcode/scan', ['code' => 'CARTON-1', 'type' => 'variant'])
        ->assertOk()->assertJsonPath('data.data.barcode_type', 'carton')->assertJsonPath('data.data.pieces_per_carton', 12);
    $this->postJson('/api/v1/admin/barcode/scan', ['code' => 'PIECE-1'])->assertOk()->assertJsonPath('data.data.barcode_type', 'piece');
});

it('returns 404 for unknown codes and unknown packages', function () {
    bcsAdmin();

    $this->postJson('/api/v1/admin/barcode/scan', ['code' => 'NOPE-1'])->assertNotFound();
    $this->postJson('/api/v1/admin/barcode/scan', ['code' => 'PKG-1', 'type' => 'package'])->assertNotFound();
});

it('scopes a non-manager to their home warehouse', function () {
    $home = bcsWarehouse();
    $other = bcsWarehouse();
    Location::create(['warehouse_id' => $other->id, 'code' => 'FAR-1', 'name' => 'far', 'barcode' => 'FAR-BC']);
    $user = bcsAdmin(['barcode.scan']);
    $user->forceFill(['warehouse_id' => $home->id])->save();

    $this->postJson('/api/v1/admin/barcode/scan', ['code' => 'FAR-BC', 'type' => 'location'])->assertNotFound();
    $this->postJson('/api/v1/admin/barcode/scan', ['code' => 'FAR-BC', 'warehouse_id' => $other->id])->assertNotFound();
});
