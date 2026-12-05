<?php

// B9b: location admin routes (legacy Rest/Routes.php 597-607).

use App\Enums\ItemType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\Product\Models\Product;
use Modules\Users\Models\User;
use Modules\Warehouse\Models\Location;
use Modules\Warehouse\Models\ProductLocation;
use Modules\Warehouse\Models\Warehouse;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

const LOC_ALL = ['manage-warehouse', 'view-location', 'manage-location', 'locations.index', 'locations.show', 'locations.check-occupancy', 'locations.create', 'locations.update', 'locations.activate', 'locations.deactivate', 'locations.delete', 'locations.empty-products'];

function locAdmin(array $permissions = LOC_ALL): User
{
    $user = User::factory()->create(['type' => 'admin']);
    foreach ($permissions as $p) {
        Permission::findOrCreate($p, 'api');
        $user->givePermissionTo($p);
    }
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function locWarehouse(): Warehouse
{
    static $n = 0;
    $n++;

    return Warehouse::create(['code' => "LW{$n}", 'name' => "Loc warehouse {$n}"]);
}

function locMake(Warehouse $wh, array $overrides = []): Location
{
    static $n = 0;
    $n++;

    return Location::create(array_merge(['warehouse_id' => $wh->id, 'code' => "A-{$n}", 'name' => "Bin {$n}"], $overrides));
}

function locProduct(): Product
{
    static $n = 0;
    $n++;

    return Product::create([
        'name' => ['en' => "Loc product {$n}", 'ar' => "منتج {$n}"],
        'slug' => "loc-product-{$n}",
        'description' => ['en' => 'd', 'ar' => 'و'],
        'price' => 100,
        'quantity' => 5,
        'status' => true,
        'product_type' => 'simple',
        'item_type' => ItemType::PHYSICAL,
    ]);
}

function locPlace(Location $loc, float $qty = 0, float $hint = 0): ProductLocation
{
    return ProductLocation::create([
        'product_id' => locProduct()->id,
        'location_id' => $loc->id,
        'warehouse_id' => $loc->warehouse_id,
        'quantity' => $qty,
        'allocated_hint' => $hint,
    ]);
}

function locRows($response): array
{
    return $response->json('data.data') ?? $response->json('data');
}

it('rejects the location routes without a token', function () {
    $this->getJson('/api/v1/admin/locations')->assertUnauthorized();
    $this->postJson('/api/v1/admin/locations/check-occupancy', [])->assertUnauthorized();
});

it('gates every route on its permission', function () {
    $loc = locMake(locWarehouse());
    locAdmin(['manage-warehouse']);

    $this->getJson('/api/v1/admin/locations')->assertForbidden();
    $this->postJson('/api/v1/admin/locations', [])->assertForbidden();
    $this->postJson('/api/v1/admin/locations/check-occupancy', [])->assertForbidden();
    $this->getJson("/api/v1/admin/locations/{$loc->id}")->assertForbidden();
    $this->putJson("/api/v1/admin/locations/{$loc->id}", [])->assertForbidden();
    $this->postJson("/api/v1/admin/locations/{$loc->id}/activate")->assertForbidden();
    $this->postJson("/api/v1/admin/locations/{$loc->id}/deactivate")->assertForbidden();
    $this->deleteJson("/api/v1/admin/locations/{$loc->id}")->assertForbidden();
    $this->deleteJson("/api/v1/admin/locations/{$loc->id}/products")->assertForbidden();
});

it('creates, lists, filters and shows locations', function () {
    locAdmin();
    $wh = locWarehouse();

    $this->postJson('/api/v1/admin/locations', [
        'warehouse_id' => $wh->id, 'code' => 'Z-01', 'name' => 'Zone one', 'barcode' => 'BC-1', 'type' => 'storage', 'priority' => 3,
    ])->assertCreated()->assertJsonPath('data.code', 'Z-01')->assertJsonPath('data.priority', 3);

    locMake($wh, ['code' => 'Q-02', 'name' => 'Quarantine', 'type' => 'quarantine']);

    expect(locRows(\$this->getJson('/api/v1/admin/locations')->assertOk()))->toHaveCount(2);
    expect(locRows(\$this->getJson('/api/v1/admin/locations?type=quarantine')->assertOk()))->toHaveCount(1);
    expect(locRows(\$this->getJson('/api/v1/admin/locations?search=Zone')->assertOk()))->toHaveCount(1);
    expect(locRows(\$this->getJson('/api/v1/admin/locations?barcode=BC-1')->assertOk()))->toHaveCount(1);

    $id = Location::where('code', 'Z-01')->value('id');
    $this->getJson("/api/v1/admin/locations/{$id}")->assertOk()->assertJsonPath('data.barcode', 'BC-1');
});

it('validates duplicates and the parent warehouse', function () {
    locAdmin();
    $wh = locWarehouse();
    $other = locWarehouse();
    locMake($wh, ['code' => 'DUP', 'barcode' => 'BC-D']);
    $foreignParent = locMake($other);

    $this->postJson('/api/v1/admin/locations', ['warehouse_id' => $wh->id, 'code' => 'DUP', 'name' => 'x'])->assertStatus(422);
    $this->postJson('/api/v1/admin/locations', ['warehouse_id' => $wh->id, 'code' => 'N1', 'name' => 'x', 'barcode' => 'BC-D'])->assertStatus(422);
    $this->postJson('/api/v1/admin/locations', ['warehouse_id' => $wh->id, 'code' => 'N2', 'name' => 'x', 'type' => 'bogus'])->assertStatus(422);
    $this->postJson('/api/v1/admin/locations', ['warehouse_id' => $wh->id, 'code' => 'N3', 'name' => 'x', 'parent_id' => $foreignParent->id])
        ->assertStatus(422)
        ->assertJsonPath('message', __('wms.location.parent_warehouse'));
});

it('updates non-warehouse fields and ignores warehouse_id', function () {
    locAdmin();
    $wh = locWarehouse();
    $other = locWarehouse();
    $loc = locMake($wh, ['barcode' => 'BC-U']);

    $this->putJson("/api/v1/admin/locations/{$loc->id}", ['name' => 'Renamed', 'barcode' => 'BC-U', 'warehouse_id' => $other->id])
        ->assertOk()->assertJsonPath('data.name', 'Renamed');

    expect($loc->fresh()->warehouse_id)->toBe($wh->id);
    expect(fn () => $loc->update(['warehouse_id' => $other->id]))->toThrow(RuntimeException::class);
});

it('activates and deactivates', function () {
    locAdmin();
    $loc = locMake(locWarehouse());

    $this->postJson("/api/v1/admin/locations/{$loc->id}/deactivate")->assertOk()->assertJsonPath('data.status', 'inactive');
    $this->postJson("/api/v1/admin/locations/{$loc->id}/activate")->assertOk()->assertJsonPath('data.status', 'active');
});

it('scopes a home-warehouse actor and refuses one without a home warehouse', function () {
    $home = locWarehouse();
    $other = locWarehouse();
    locMake($home);
    $foreign = locMake($other);

    $user = locAdmin(['locations.index', 'locations.show', 'view-location']);
    $this->getJson('/api/v1/admin/locations')->assertForbidden();

    $user->forceFill(['warehouse_id' => $home->id])->save();
    expect(locRows(\$this->getJson('/api/v1/admin/locations')->assertOk()))->toHaveCount(1);
    $this->getJson("/api/v1/admin/locations/{$foreign->id}")->assertNotFound();
});

it('refuses to delete a location with children or stock and deletes an empty one', function () {
    locAdmin();
    $wh = locWarehouse();
    $parent = locMake($wh);
    locMake($wh, ['parent_id' => $parent->id]);

    $this->deleteJson("/api/v1/admin/locations/{$parent->id}")
        ->assertStatus(422)->assertJsonPath('message', __('wms.location.delete_children'));

    $stocked = locMake($wh);
    locPlace($stocked, 5);
    $this->deleteJson("/api/v1/admin/locations/{$stocked->id}")
        ->assertStatus(422)->assertJsonPath('message', __('wms.location.delete_stock'));

    $hinted = locMake($wh);
    locPlace($hinted, 5, 2);
    $this->deleteJson("/api/v1/admin/locations/{$hinted->id}")->assertStatus(422);

    $free = locMake($wh);
    locPlace($free, 0);
    $this->deleteJson("/api/v1/admin/locations/{$free->id}")->assertOk();
    expect(Location::find($free->id))->toBeNull();
    expect(ProductLocation::where('location_id', $free->id)->count())->toBe(0);
});

it('empties a location of zero-stock hints and replays idempotently', function () {
    locAdmin();
    $loc = locMake(locWarehouse());
    $p = locPlace($loc, 0);

    $this->deleteJson("/api/v1/admin/locations/{$loc->id}/products")
        ->assertOk()
        ->assertJsonPath('data.removed', 1)
        ->assertJsonPath('data.removed_ids', [$p->id])
        ->assertJsonPath('data.remaining', 0);

    $this->deleteJson("/api/v1/admin/locations/{$loc->id}/products")
        ->assertOk()->assertJsonPath('data.removed', 0)->assertJsonPath('message', __('wms.location.already_empty'));
});

it('refuses to empty a location holding stock', function () {
    locAdmin();
    $loc = locMake(locWarehouse());
    locPlace($loc, 3);

    $this->deleteJson("/api/v1/admin/locations/{$loc->id}/products")->assertStatus(422);
    expect(ProductLocation::where('location_id', $loc->id)->count())->toBe(1);
});

it('reports occupancy as empty, occupied and not found', function () {
    locAdmin();
    $wh = locWarehouse();
    $empty = locMake($wh);
    $busy = locMake($wh);
    locPlace($busy, 4, 1);

    $this->postJson('/api/v1/admin/locations/check-occupancy', ['location_ids' => [$empty->id, $busy->id, 999999]])
        ->assertOk()
        ->assertJsonCount(1, 'data.empty')
        ->assertJsonCount(1, 'data.occupied')
        ->assertJsonPath('data.not_found', [999999])
        ->assertJsonPath('data.occupied.0.total_quantity', 4)
        ->assertJsonPath('data.occupied.0.products.0.available_quantity', 3);

    $this->postJson('/api/v1/admin/locations/check-occupancy', ['locations' => [$empty->id]])->assertOk();
    $this->postJson('/api/v1/admin/locations/check-occupancy', [])->assertStatus(422);
});
