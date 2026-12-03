<?php

use App\Enums\Permission as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Users\Models\User;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function adminWithActivityLog(): User
{
    $admin = User::factory()->create([
        'type' => 'admin',
        'is_active' => true,
        'email' => 'audit.admin@gmail.com',
    ]);

    Permission::findOrCreate(P::VIEW_ACTIVITY_LOG, 'api');
    $admin->givePermissionTo(P::VIEW_ACTIVITY_LOG);

    return $admin;
}

function bearerFor(User $user): string
{
    return 'Bearer '.$user->createToken('auth_token')->plainTextToken;
}

function makeActivity(array $over = []): Activity
{
    return Activity::create($over + [
        'log_name' => 'default',
        'description' => 'Something happened',
        'event' => 'created',
    ]);
}

it('lists activity logs with the legacy pagination meta', function () {
    $admin = adminWithActivityLog();
    makeActivity(['description' => 'First entry']);
    makeActivity(['description' => 'Second entry', 'event' => 'updated']);

    $this->withHeader('Authorization', bearerFor($admin))
        ->getJson('/api/v1/logs/activity')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('message', 'Activity logs fetched successfully.')
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('meta.per_page', 15)
        ->assertJsonCount(2, 'data')
        ->assertJsonStructure([
            'data' => [['id', 'log_name', 'description', 'event', 'subject_type', 'subject_id', 'causer_type', 'causer_id', 'properties', 'created_at', 'updated_at']],
        ]);
});

it('filters by log_name, event, causer_id and search', function () {
    $admin = adminWithActivityLog();
    makeActivity(['log_name' => 'orders', 'description' => 'Order created', 'event' => 'created', 'causer_id' => 7]);
    makeActivity(['log_name' => 'users', 'description' => 'User updated', 'event' => 'updated', 'causer_id' => 9]);

    $auth = fn () => $this->withHeader('Authorization', bearerFor($admin));

    $auth()->getJson('/api/v1/logs/activity?log_name=orders')->assertOk()->assertJsonCount(1, 'data');
    $auth()->getJson('/api/v1/logs/activity?event=updated')->assertOk()->assertJsonCount(1, 'data');
    $auth()->getJson('/api/v1/logs/activity?causer_id=7')->assertOk()->assertJsonCount(1, 'data');
    $auth()->getJson('/api/v1/logs/activity?search=User')->assertOk()->assertJsonCount(1, 'data');
});

it('paginates with the requested per_page', function () {
    $admin = adminWithActivityLog();
    foreach (range(1, 3) as $i) {
        makeActivity(['description' => 'Entry '.$i]);
    }

    $this->withHeader('Authorization', bearerFor($admin))
        ->getJson('/api/v1/logs/activity?per_page=2')
        ->assertOk()
        ->assertJsonPath('meta.per_page', 2)
        ->assertJsonPath('meta.total', 3)
        ->assertJsonPath('meta.last_page', 2)
        ->assertJsonCount(2, 'data');
});

it('forbids an admin without the permission', function () {
    $admin = User::factory()->create([
        'type' => 'admin',
        'is_active' => true,
        'email' => 'audit.no.permission@gmail.com',
    ]);

    $this->withHeader('Authorization', bearerFor($admin))
        ->getJson('/api/v1/logs/activity')
        ->assertStatus(403);
});

it('requires authentication', function () {
    $this->getJson('/api/v1/logs/activity')->assertStatus(401);
});
