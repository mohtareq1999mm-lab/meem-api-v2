<?php

// B6b: notification preferences and device tokens (legacy routes/api.php 411-415).

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\Notifications\Models\UserDeviceToken;
use Modules\Notifications\Models\UserNotificationPreference;
use Modules\Users\Models\User;

uses(RefreshDatabase::class);

function ntfpUser(): User
{
    $user = User::factory()->create();
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

it('rejects the routes without a token', function () {
    $this->getJson('/api/v1/user/notification-preferences')->assertUnauthorized();
    $this->putJson('/api/v1/user/notification-preferences', [])->assertUnauthorized();
    $this->postJson('/api/v1/user/devices/register', [])->assertUnauthorized();
    $this->deleteJson('/api/v1/user/devices/1')->assertUnauthorized();
});

it('creates default preferences on first read', function () {
    $user = ntfpUser();

    $this->getJson('/api/v1/user/notification-preferences')->assertOk()
        ->assertJsonPath('data.user_id', $user->id)
        ->assertJsonPath('data.email_enabled', true)
        ->assertJsonPath('data.notification_language', 'en')
        ->assertJsonPath('data.email_verified', false);
    expect(UserNotificationPreference::count())->toBe(1);
});

it('updates preferences and validates input', function () {
    ntfpUser();

    $this->putJson('/api/v1/user/notification-preferences', ['notification_language' => 'fr', 'quiet_hours_start' => '25:00'])
        ->assertUnprocessable()->assertJsonValidationErrors(['notification_language', 'quiet_hours_start']);

    $this->putJson('/api/v1/user/notification-preferences', [
        'sms_enabled' => false,
        'quiet_hours_start' => '22:00',
        'quiet_hours_end' => '08:00',
        'respect_quiet_hours' => true,
        'notification_language' => 'ar',
        'event_preferences' => ['order_created' => ['email' => false]],
    ])->assertOk()
        ->assertJsonPath('data.sms_enabled', false)
        ->assertJsonPath('data.notification_language', 'ar')
        ->assertJsonPath('data.event_preferences.order_created.email', false);
});

it('evaluates channel, event and quiet hour rules', function () {
    $pref = new UserNotificationPreference([
        'email_enabled' => true, 'email_verified' => false, 'push_enabled' => true,
        'event_preferences' => ['x' => ['push' => false]],
        'respect_quiet_hours' => true, 'quiet_hours_start' => '22:00:00', 'quiet_hours_end' => '08:00:00',
    ]);

    expect($pref->isChannelEnabled('email'))->toBeFalse()
        ->and($pref->isChannelEnabled('push'))->toBeTrue()
        ->and($pref->isChannelEnabled('nope'))->toBeFalse()
        ->and($pref->isEventEnabled('x', 'push'))->toBeFalse()
        ->and($pref->isEventEnabled('y', 'push'))->toBeTrue()
        ->and($pref->isInQuietHours(now()->setTime(23, 0)))->toBeTrue()
        ->and($pref->isInQuietHours(now()->setTime(12, 0)))->toBeFalse();
});

it('registers a device, upserting on the same token', function () {
    $user = ntfpUser();

    $this->postJson('/api/v1/user/devices/register', [])->assertUnprocessable()
        ->assertJsonValidationErrors(['token', 'platform']);
    $this->postJson('/api/v1/user/devices/register', ['token' => 't1', 'platform' => 'tv'])->assertUnprocessable();

    $this->postJson('/api/v1/user/devices/register', ['token' => 't1', 'platform' => 'ios', 'device_name' => 'A'])->assertOk()
        ->assertJsonPath('data.is_active', true);
    $this->postJson('/api/v1/user/devices/register', ['token' => 't1', 'platform' => 'ios', 'device_name' => 'B'])->assertOk();
    expect(UserDeviceToken::where('user_id', $user->id)->count())->toBe(1)
        ->and(UserDeviceToken::first()->device_name)->toBe('B');
});

it('unregisters only the own device', function () {
    $user = ntfpUser();
    $mine = UserDeviceToken::create(['user_id' => $user->id, 'token' => 'm', 'platform' => 'web']);
    $other = UserDeviceToken::create(['user_id' => User::factory()->create()->id, 'token' => 'o', 'platform' => 'web']);

    $this->deleteJson("/api/v1/user/devices/{$other->id}")->assertNotFound();
    expect($other->fresh()->is_active)->toBeTrue();

    $this->deleteJson("/api/v1/user/devices/{$mine->id}")->assertOk();
    expect($mine->fresh()->is_active)->toBeFalse()
        ->and(UserDeviceToken::getActiveForUser($user->id))->toHaveCount(0);
});
