<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\Sanctum;
use Modules\Access\Models\Role;
use Modules\Users\Models\User;

uses(RefreshDatabase::class);

it('makes the api guard the default and declares no session guard', function () {
    expect(config('auth.defaults.guard'))->toBe('api')
        ->and(config('auth.guards.web'))->toBeNull()
        ->and(config('auth.guards.api.driver'))->toBe('sanctum')
        ->and(config('auth.guards.api.provider'))->toBe('users');
});

it('keeps the sanctum guard name available, registered by the package', function () {
    expect(config('auth.guards.sanctum.driver'))->toBe('sanctum')
        ->and(Auth::guard('sanctum'))->not->toBeNull()
        ->and(Auth::guard('api'))->not->toBeNull();
});

it('authenticates by token only, with no stateful guard for sanctum to check', function () {
    // Sanctum checks config('sanctum.guard') for a session user before the bearer token
    // (Laravel\Sanctum\Guard::__invoke). Its package default is ['web'], which no longer exists.
    expect(config('sanctum.guard'))->toBe([]);
});

it('authenticates a protected route through the sanctum middleware', function () {
    $this->getJson('/api/v1/me')->assertUnauthorized();

    $user = User::factory()->create(['type' => 'user']);
    Sanctum::actingAs($user, ['*'], 'sanctum');

    $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.id', $user->id);
});

it('resolves role users through the api guard provider', function () {
    $role = new Role;
    $role->name = 'staff';
    $role->setTranslations('display_name', ['en' => 'Staff']);
    $role->guard_name = 'api';
    $role->save();

    $user = User::factory()->create(['type' => 'admin']);
    $user->assignRole('staff');

    expect(Role::findByName('staff', 'api')->users()->count())->toBe(1)
        ->and(Role::findByName('staff', 'api')->users()->first()->id)->toBe($user->id);
});
