<?php

use App\Enums\UserType;
use App\Events\UserRolesUpdated;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Modules\Users\Models\Address;
use Modules\Users\Models\User;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

it('keeps the legacy fillable, hidden, appends and api guard', function () {
    $user = new User;

    expect($user->getFillable())->toBe([
        'name', 'email', 'password', 'is_active', 'type', 'email_verified_at',
        'phone_number', 'remember_token', 'warehouse_id',
    ])
        ->and($user->getHidden())->toBe(['password', 'remember_token'])
        ->and($user->getAppends())->toBe(['email_verified'])
        ->and((new ReflectionProperty(User::class, 'guard_name'))->getValue($user))->toBe('api');
});

it('reports email_verified from the verification timestamp', function () {
    $verified = User::factory()->create();
    $unverified = User::factory()->withoutEmail()->create();

    expect($verified->email_verified)->toBeTrue()
        ->and($unverified->email_verified)->toBeFalse()
        ->and($verified->toArray())->not->toHaveKey('password');
});

it('orders by updated_at descending through the global scope', function () {
    $old = User::factory()->create(['updated_at' => now()->subDay()]);
    $new = User::factory()->create(['updated_at' => now()]);

    expect(User::pluck('id')->all())->toBe([$new->id, $old->id]);
});

it('soft deletes users', function () {
    $user = User::factory()->create();
    $user->delete();

    expect(User::count())->toBe(0)
        ->and(User::onlyTrashed()->count())->toBe(1);
});

it('has many addresses on customer_id', function () {
    $user = User::factory()->create();
    Address::create(['title' => 'Home', 'address' => ['street' => 'x'], 'customer_id' => $user->id]);

    expect($user->address)->toHaveCount(1)
        ->and($user->address->first()->address)->toBe(['street' => 'x'])
        ->and($user->address->first()->customer->is($user))->toBeTrue();
});

it('fires UserRolesUpdated only when the role set changes', function () {
    Event::fake([UserRolesUpdated::class]);
    Role::create(['name' => 'admin', 'display_name' => 'Admin', 'guard_name' => 'api']);
    Role::create(['name' => 'staff', 'display_name' => 'Staff', 'guard_name' => 'api']);
    $user = User::factory()->create();

    $user->assignRole('admin');
    Event::assertDispatchedTimes(UserRolesUpdated::class, 1);
    Event::assertDispatched(UserRolesUpdated::class, fn ($e) => $e->oldRoles === [] && $e->newRoles === ['admin']);

    $user->assignRole('admin');
    Event::assertDispatchedTimes(UserRolesUpdated::class, 1);

    // Legacy quirk kept for parity: the trait's syncRoles() calls the overridden assignRole(),
    // so one sync fires two events (the inner assign, then the sync itself).
    $user->syncRoles('staff');
    Event::assertDispatchedTimes(UserRolesUpdated::class, 3);
    Event::assertDispatched(UserRolesUpdated::class, fn ($e) => $e->oldRoles === [] && $e->newRoles === ['staff']);
    Event::assertDispatched(UserRolesUpdated::class, fn ($e) => $e->oldRoles === ['admin'] && $e->newRoles === ['staff']);

    $user->removeRole('staff');
    Event::assertDispatchedTimes(UserRolesUpdated::class, 4);
});

it('picks the broadcast channel by user type', function () {
    $admin = User::factory()->admin()->create();
    $customer = User::factory()->customer()->create();

    expect($admin->receivesBroadcastNotificationsOn())->toBe('admin.notifications')
        ->and($admin->type)->toBe(UserType::ADMIN->value)
        ->and($customer->receivesBroadcastNotificationsOn())->toBe('users.'.$customer->id);
});

it('registers the user-image media collection on the users disk', function () {
    $user = User::factory()->create();
    $user->registerMediaCollections();

    expect($user->getMediaCollection('user-image')->diskName)->toBe('users');
});

it('verifies a one-time password once through the legacy wrapper', function () {
    $user = User::factory()->create();
    $code = $user->createOneTimePassword()->password;

    expect($user->verifyOneTimePassword('000000x'))->toBeFalse()
        ->and($user->verifyOneTimePassword($code))->toBeTrue()
        ->and($user->verifyOneTimePassword($code))->toBeFalse();
});

it('issues sanctum tokens', function () {
    $user = User::factory()->create();

    expect($user->createToken('t')->plainTextToken)->toBeString();
});
