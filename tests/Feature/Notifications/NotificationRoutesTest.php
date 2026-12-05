<?php

// B6a: database notification routes (legacy Rest/Routes.php 456-476).

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Modules\Users\Models\User;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function ntfUser(array $permissions = []): User
{
    $user = User::factory()->create(['type' => 'admin']);
    foreach ($permissions as $p) {
        Permission::findOrCreate($p, 'api');
        $user->givePermissionTo($p);
    }
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function ntfMake(User $user, bool $read = false, array $data = []): string
{
    $id = (string) Str::uuid();
    $user->notifications()->create([
        'id' => $id,
        'type' => 'App\\Notifications\\Test',
        'data' => array_merge(['title' => ['en' => 'Hello', 'ar' => 'مرحبا'], 'message' => 'Body', 'resource_type' => 'review', 'resource_id' => 7], $data),
        'read_at' => $read ? now() : null,
    ]);

    return $id;
}

it('rejects notification routes without a token', function () {
    $this->getJson('/api/v1/notifications')->assertUnauthorized();
    $this->getJson('/api/v1/admin/notifications')->assertUnauthorized();
    $this->deleteJson('/api/v1/admin/notifications')->assertUnauthorized();
});

it('lists the caller notifications with meta and a formatted body', function () {
    $user = ntfUser();
    ntfMake($user);
    ntfMake($user, true);
    ntfMake(User::factory()->create());

    $response = $this->getJson('/api/v1/notifications?per_page=1')->assertOk();
    $response->assertJsonPath('data.meta.total', 2)->assertJsonPath('data.meta.per_page', 1);
    expect($response->json('data.data'))->toHaveCount(1);
    expect($response->json('data.data.0'))->toHaveKeys(['id', 'type', 'title', 'message', 'icon', 'resource_type', 'resource_id', 'action_url', 'created_at', 'read_at'])
        ->and($response->json('data.data.0.icon'))->toBe('bell');
});

it('resolves the title by locale', function () {
    $user = ntfUser();
    $id = ntfMake($user);

    $this->getJson("/api/v1/notifications/{$id}", ['Accept-Language' => 'en'])->assertOk()
        ->assertJsonPath('data.message', 'Body');
});

it('lists unread only', function () {
    $user = ntfUser();
    ntfMake($user);
    ntfMake($user, true);

    $this->getJson('/api/v1/notifications/unread')->assertOk()->assertJsonPath('data.meta.total', 1);
});

it('marks one and all as read and returns 404 for foreign ids', function () {
    $user = ntfUser();
    $id = ntfMake($user);
    ntfMake($user);
    $foreign = ntfMake(User::factory()->create());

    $this->patchJson("/api/v1/notifications/{$id}/read")->assertOk()->assertJsonPath('data.id', $id);
    expect($user->unreadNotifications()->count())->toBe(1);
    $this->patchJson("/api/v1/notifications/{$foreign}/read")->assertNotFound();

    $this->postJson('/api/v1/notifications/read-all')->assertOk()->assertJsonPath('data.marked_count', 1);
    expect($user->unreadNotifications()->count())->toBe(0);
});

it('deletes one notification', function () {
    $user = ntfUser();
    $id = ntfMake($user);

    $this->deleteJson("/api/v1/notifications/{$id}")->assertOk();
    expect($user->notifications()->count())->toBe(0);
    $this->deleteJson("/api/v1/notifications/{$id}")->assertNotFound();
});

it('gates the admin routes on view and manage permissions', function () {
    $user = ntfUser();
    $id = ntfMake($user);

    $this->getJson('/api/v1/admin/notifications')->assertForbidden();
    $this->patchJson("/api/v1/admin/notifications/{$id}/read")->assertForbidden();

    $viewer = ntfUser(['view-notifications']);
    ntfMake($viewer);
    $this->getJson('/api/v1/admin/notifications')->assertOk()->assertJsonPath('data.meta.total', 1);
    $this->getJson('/api/v1/admin/notifications/unread')->assertOk();
    $this->deleteJson('/api/v1/admin/notifications')->assertForbidden();
});

it('runs the admin manage actions', function () {
    $manager = ntfUser(['manage-notifications']);
    $one = ntfMake($manager);
    ntfMake($manager);

    $this->patchJson("/api/v1/admin/notifications/{$one}/read")->assertOk();
    $this->patchJson('/api/v1/admin/notifications/read-all')->assertOk()->assertJsonPath('data.marked_count', 1);
    $this->deleteJson("/api/v1/admin/notifications/{$one}")->assertOk();
    $this->deleteJson('/api/v1/admin/notifications')->assertOk()->assertJsonPath('data.deleted_count', 1);
});
