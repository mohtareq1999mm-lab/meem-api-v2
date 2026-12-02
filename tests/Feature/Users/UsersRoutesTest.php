<?php

use App\Enums\Permission as P;
use App\Enums\Role as R;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\Users\Models\Address;
use Modules\Users\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function actor(array $permissions = [], ?string $role = null, array $attrs = []): User
{
    $user = User::factory()->create($attrs + ['type' => 'admin']);
    foreach ($permissions as $p) {
        Permission::findOrCreate($p, 'api');
        $user->givePermissionTo($p);
    }
    if ($role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'api'], ['display_name' => $role]);
        $user->assignRole($role);
    }
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

beforeEach(function () {
    config(['one-time-passwords.default_expires_in_minutes' => 2]);
});

// ---- GET /api/v1/me ----

it('returns 401 on me without a token', function () {
    $this->getJson('/api/v1/me')->assertUnauthorized();
});

it('returns the current user with the first role flattened', function () {
    $me = actor([], 'staff');

    $res = $this->getJson('/api/v1/me')->assertOk();

    $res->assertJsonPath('success', true)
        ->assertJsonPath('status', 200)
        ->assertJsonPath('data.id', $me->id)
        ->assertJsonPath('data.email', $me->email)
        ->assertJsonMissingPath('data.password')
        ->assertJsonMissingPath('data.roles');
    expect(array_keys($res->json('data')))->toBe([
        'id', 'name', 'email', 'email_verified_at', 'is_active', 'image', 'type',
        'phone_number', 'created_at', 'updated_at', 'permissions',
    ]);
});

// ---- GET /api/v1/users ----

it('lists users: 401 without token, 403 without view-users', function () {
    $this->getJson('/api/v1/users')->assertUnauthorized();
    actor();
    $this->getJson('/api/v1/users')->assertForbidden();
});

it('lists users with the legacy pagination keys', function () {
    actor([P::VIEW_USERS]);
    User::factory()->count(3)->create();

    $res = $this->getJson('/api/v1/users')->assertOk();

    $res->assertJsonPath('success', true)->assertJsonCount(4, 'data.data');
    expect(array_keys($res->json('data')))->toBe([
        'data', 'page', 'current_page', 'from', 'to', 'last_page', 'path', 'per_page',
        'total', 'next_page_url', 'prev_page_url', 'last_page_url', 'first_page_url',
    ])->and($res->json('data.per_page'))->toBe(15)
        ->and($res->json('data.total'))->toBe(4)
        ->and($res->json('data.next_page_url'))->toBe('');
});

it('filters by users/admins/trash/active/in_active/type flags', function () {
    actor([P::VIEW_USERS]);
    User::factory()->create(['type' => 'user', 'is_active' => true, 'name' => 'Cust A']);
    User::factory()->create(['type' => 'user', 'is_active' => false, 'name' => 'Cust B']);
    $gone = User::factory()->create(['type' => 'user', 'name' => 'Cust Gone']);
    $gone->delete();

    expect($this->getJson('/api/v1/users?users=1')->json('data.total'))->toBe(2)
        ->and($this->getJson('/api/v1/users?admins=1')->json('data.total'))->toBe(1)
        ->and($this->getJson('/api/v1/users?users=1&active=1')->json('data.total'))->toBe(1)
        ->and($this->getJson('/api/v1/users?users=1&in_active=1')->json('data.total'))->toBe(1)
        ->and($this->getJson('/api/v1/users?trash=1')->json('data.total'))->toBe(1)
        ->and($this->getJson('/api/v1/users?type=admin')->json('data.total'))->toBe(1);
});

it('searches name and email with LIKE', function () {
    actor([P::VIEW_USERS]);
    User::factory()->create(['name' => 'Zed Unique', 'email' => 'zz1@example.com']);
    User::factory()->create(['name' => 'Other', 'email' => 'needle@example.com']);

    expect($this->getJson('/api/v1/users?search=Unique')->json('data.total'))->toBe(1)
        ->and($this->getJson('/api/v1/users?search=needle')->json('data.total'))->toBe(1);
});

it('clamps limit to 1-100 and allowlists order_by and sort', function () {
    actor([P::VIEW_USERS]);
    User::factory()->create(['name' => 'Aaa', 'email' => 'a@example.com']);
    User::factory()->create(['name' => 'Zzz', 'email' => 'z@example.com']);

    expect($this->getJson('/api/v1/users?limit=500')->json('data.per_page'))->toBe(100)
        ->and($this->getJson('/api/v1/users?limit=-4')->json('data.per_page'))->toBe(1)
        ->and($this->getJson('/api/v1/users?order_by=name&sort=asc')->json('data.data.0.name'))->toBe('Aaa')
        ->and($this->getJson('/api/v1/users?order_by=name&sort=desc')->json('data.data.0.name'))->toBe('Zzz')
        ->and($this->getJson('/api/v1/users?order_by=password&sort=bogus')->status())->toBe(200);
});

// ---- GET /api/v1/users/{user} ----

it('shows a user: 401, 403, 404', function () {
    $this->getJson('/api/v1/users/1')->assertUnauthorized();
    actor();
    $this->getJson('/api/v1/users/1')->assertForbidden();
});

it('shows a user with roles and loads address only for type user', function () {
    actor([P::VIEW_USERS]);
    $customer = User::factory()->create(['type' => 'user']);
    Address::create(['title' => 'Home', 'address' => ['street' => 'x'], 'customer_id' => $customer->id]);
    $other = User::factory()->create(['type' => 'admin']);

    $this->getJson("/api/v1/users/{$customer->id}")->assertOk()
        ->assertJsonPath('data.id', $customer->id)
        ->assertJsonCount(1, 'data.address')
        ->assertJsonPath('data.roles', []);
    $this->getJson("/api/v1/users/{$other->id}")->assertOk()
        ->assertJsonMissingPath('data.address');
});

it('returns 404 for a missing user', function () {
    actor([P::VIEW_USERS]);

    $this->getJson('/api/v1/users/999999')->assertNotFound();
});

// ---- PUT/PATCH /api/v1/users/{user} ----

it('updates: 401, 403 without edit-user', function () {
    $this->putJson('/api/v1/users/1', ['name' => 'x'])->assertUnauthorized();
    actor();
    $this->putJson('/api/v1/users/1', ['name' => 'x'])->assertForbidden();
});

it('lets a super admin update anyone', function () {
    actor([P::EDIT_USER], R::SUPER_ADMIN);
    $target = User::factory()->create();

    $this->putJson("/api/v1/users/{$target->id}", ['name' => 'New Name', 'email' => 'new@example.com'])
        ->assertOk()
        ->assertJsonPath('data.name', 'New Name');
    expect($target->fresh()->only(['name', 'email']))->toBe(['name' => 'New Name', 'email' => 'new@example.com']);
});

it('lets a non super admin update only themselves, otherwise 403', function () {
    $me = actor([P::EDIT_USER]);
    $other = User::factory()->create();

    $this->patchJson("/api/v1/users/{$me->id}", ['name' => 'Mine'])->assertOk();
    expect($me->fresh()->name)->toBe('Mine');
    $this->patchJson("/api/v1/users/{$other->id}", ['name' => 'Nope'])->assertForbidden();
    expect($other->fresh()->name)->not->toBe('Nope');
});

it('upserts addresses on update (create without id, update with id)', function () {
    $me = actor([P::EDIT_USER]);
    $this->putJson("/api/v1/users/{$me->id}", [
        'address' => [['title' => 'Home', 'address' => ['street' => 'a']]],
    ])->assertOk()->assertJsonCount(1, 'data.address');
    $id = Address::first()->id;

    $this->putJson("/api/v1/users/{$me->id}", [
        'address' => [['id' => $id, 'title' => 'Work']],
    ])->assertOk();
    expect(Address::count())->toBe(1)->and(Address::first()->title)->toBe('Work');
});

it('validates the update payload', function () {
    $me = actor([P::EDIT_USER]);

    $this->putJson("/api/v1/users/{$me->id}", ['name' => str_repeat('a', 256)])->assertUnprocessable();
    $this->putJson("/api/v1/users/{$me->id}", ['email' => 'not-an-email'])->assertUnprocessable();
    $this->putJson("/api/v1/users/{$me->id}", ['profile' => 'x'])->assertUnprocessable();
    $this->putJson("/api/v1/users/{$me->id}", ['address' => 'x'])->assertUnprocessable();
});

it('keeps the legacy unique-email quirk: route param is "user", so no ignore applies', function () {
    $me = actor([P::EDIT_USER]);

    // Legacy rule reads $this->route('id'), which is null on {user}: a user's own email fails unique.
    $this->putJson("/api/v1/users/{$me->id}", ['email' => $me->email])->assertUnprocessable();
});
