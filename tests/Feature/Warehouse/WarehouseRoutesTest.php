<?php

// B9a: warehouse admin routes (legacy Rest/Routes.php 578-596).

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\Users\Models\User;
use Modules\Warehouse\Models\Warehouse;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function whsAdmin(array $permissions = ['manage-warehouse', 'view-warehouse', 'warehouses.index', 'warehouses.show', 'warehouses.create', 'warehouses.update', 'warehouses.set-default', 'warehouses.activate', 'warehouses.deactivate', 'warehouses.delete', 'warehouses.users.view', 'warehouses.users.assign', 'warehouses.users.remove-bulk', 'warehouses.users.remove']): User
{
    $user = User::factory()->create(['type' => 'admin']);
    foreach ($permissions as $p) {
        Permission::findOrCreate($p, 'api');
        $user->givePermissionTo($p);
    }
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function whsMake(array $overrides = []): Warehouse
{
    static $n = 0;
    $n++;

    return Warehouse::create(array_merge(['code' => "WH{$n}", 'name' => "Warehouse {$n}"], $overrides));
}

it('rejects the warehouse routes without a token', function () {
    $this->getJson('/api/v1/admin/warehouses')->assertUnauthorized();
    $this->postJson('/api/v1/admin/warehouses', [])->assertUnauthorized();
});

it('gates routes on their permission', function () {
    $wh = whsMake();
    whsAdmin(['warehouses.index', 'manage-warehouse']);

    $this->getJson('/api/v1/admin/warehouses')->assertOk();
    $this->getJson("/api/v1/admin/warehouses/{$wh->id}")->assertForbidden();
    $this->postJson('/api/v1/admin/warehouses', [])->assertForbidden();
});

it('creates a warehouse with validation and a unique code', function () {
    whsAdmin();

    $this->postJson('/api/v1/admin/warehouses', [])->assertUnprocessable()->assertJsonValidationErrors(['code', 'name']);
    $this->postJson('/api/v1/admin/warehouses', ['code' => 'MAIN', 'name' => 'Main', 'city' => 'Cairo'])
        ->assertCreated()
        ->assertJsonPath('data.code', 'MAIN')
        ->assertJsonPath('data.status', 'active')
        ->assertJsonPath('data.is_default', false);
    $this->postJson('/api/v1/admin/warehouses', ['code' => 'MAIN', 'name' => 'Again'])->assertUnprocessable();
});

it('keeps exactly one default and blocks deleting or deactivating it', function () {
    whsAdmin();
    $a = whsMake(['is_default' => true]);
    $b = whsMake();

    $this->postJson("/api/v1/admin/warehouses/{$b->id}/set-default")->assertOk()->assertJsonPath('data.is_default', true);
    expect($a->fresh()->is_default)->toBeFalse()->and(Warehouse::where('is_default', true)->count())->toBe(1);

    $this->postJson("/api/v1/admin/warehouses/{$b->id}/deactivate")->assertUnprocessable();
    $this->deleteJson("/api/v1/admin/warehouses/{$b->id}")->assertUnprocessable();

    $this->postJson("/api/v1/admin/warehouses/{$a->id}/deactivate")->assertOk()->assertJsonPath('data.status', 'inactive');
    $this->postJson("/api/v1/admin/warehouses/{$a->id}/set-default")->assertUnprocessable();
    $this->postJson("/api/v1/admin/warehouses/{$a->id}/activate")->assertOk()->assertJsonPath('data.status', 'active');
});

it('updates metadata only and soft-deletes a non-default warehouse', function () {
    whsAdmin();
    $wh = whsMake();

    $this->putJson("/api/v1/admin/warehouses/{$wh->id}", ['name' => 'Renamed', 'code' => 'HACK', 'city' => 'Giza'])->assertOk()
        ->assertJsonPath('data.name', 'Renamed')->assertJsonPath('data.city', 'Giza');
    expect($wh->fresh()->code)->not->toBe('HACK');

    $this->deleteJson("/api/v1/admin/warehouses/{$wh->id}")->assertOk();
    expect(Warehouse::count())->toBe(0)->and(Warehouse::withTrashed()->count())->toBe(1);
    $this->getJson("/api/v1/admin/warehouses/{$wh->id}")->assertNotFound();
});

it('scopes the list to the home warehouse without manage-warehouse', function () {
    $home = whsMake();
    whsMake();
    $user = whsAdmin(['warehouses.index']);
    $this->getJson('/api/v1/admin/warehouses')->assertForbidden();

    $user->forceFill(['warehouse_id' => $home->id])->save();
    $response = $this->getJson('/api/v1/admin/warehouses')->assertOk();
    expect($response->json('data.data') ?? $response->json('data'))->toHaveCount(1);
});

it('assigns, lists and removes warehouse users', function () {
    whsAdmin();
    $wh = whsMake();
    $u1 = User::factory()->create();
    $u2 = User::factory()->create();

    $this->postJson("/api/v1/admin/warehouses/{$wh->id}/users", [])->assertUnprocessable();
    $this->postJson("/api/v1/admin/warehouses/{$wh->id}/users", ['user_ids' => [$u1->id, $u2->id]])->assertOk()
        ->assertJsonPath('data.count', 2)->assertJsonPath('data.mode', 'attach');
    $this->getJson("/api/v1/admin/warehouses/{$wh->id}/users")->assertOk()->assertJsonCount(2, 'data');

    $this->deleteJson("/api/v1/admin/warehouses/{$wh->id}/users/{$u1->id}")->assertOk();
    expect($wh->users()->count())->toBe(1);
    $this->deleteJson("/api/v1/admin/warehouses/{$wh->id}/users", ['user_ids' => [$u2->id]])->assertOk();
    expect($wh->users()->count())->toBe(0);
    $this->deleteJson("/api/v1/admin/warehouses/{$wh->id}/users/999999")->assertNotFound();
});
