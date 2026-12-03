<?php

use App\Events\AdminLoggedIn;
use App\Notifications\AdminLoggedInNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Modules\Users\Models\User;

uses(RefreshDatabase::class);

function activeAdmin(array $over = []): User
{
    return User::factory()->create($over + [
        'type' => 'admin',
        'is_active' => true,
        'email_verified_at' => now(),
    ]);
}

function adminLoginPayload(string $email, string $password = 'password'): array
{
    return ['email' => $email, 'password' => $password];
}

it('logs an active verified admin in and dispatches AdminLoggedIn', function () {
    Event::fake([AdminLoggedIn::class]);
    $admin = activeAdmin();

    $res = $this->withHeader('User-Agent', 'phpunit-agent')
        ->postJson('/api/v1/admin-login', adminLoginPayload($admin->email))
        ->assertOk();

    $res->assertJsonPath('success', true)
        ->assertJsonPath('message', 'User logged in successfully')
        ->assertJsonPath('data.email_verified', true);

    expect($res->json('data.token'))->toBeString()->not->toBeEmpty()
        ->and($res->json('data.expires_at'))->not->toBeNull();
    expect($admin->tokens()->count())->toBe(1);

    Event::assertDispatched(AdminLoggedIn::class, function (AdminLoggedIn $event) use ($admin) {
        return $event->admin->id === $admin->id
            && $event->userAgent === 'phpunit-agent'
            && $event->ip !== null;
    });
});

it('expires the admin token after one week', function () {
    $admin = activeAdmin();

    $res = $this->postJson('/api/v1/admin-login', adminLoginPayload($admin->email))->assertOk();

    $expiresAt = Carbon::parse($res->json('data.expires_at'));
    expect($expiresAt->toDateString())->toBe(now()->addWeek()->toDateString());
});

it('rejects a customer, an inactive admin, a wrong password and an unverified admin with 404', function () {
    $customer = User::factory()->create(['type' => 'user', 'is_active' => true]);
    $inactive = activeAdmin(['is_active' => false]);
    $unverified = activeAdmin(['email_verified_at' => null]);
    $admin = activeAdmin();

    // A customer reaches the type check and gets USER_NOT_FOUND, as legacy does.
    $this->postJson('/api/v1/admin-login', adminLoginPayload($customer->email))
        ->assertNotFound()
        ->assertJsonPath('message', 'User not found');

    $this->postJson('/api/v1/admin-login', adminLoginPayload($inactive->email))
        ->assertNotFound()
        ->assertJsonPath('message', 'Invalid credentials');

    $this->postJson('/api/v1/admin-login', adminLoginPayload($admin->email, 'wrongpass'))
        ->assertNotFound()
        ->assertJsonPath('message', 'Invalid credentials');

    $this->postJson('/api/v1/admin-login', adminLoginPayload($unverified->email))
        ->assertNotFound()
        ->assertJsonPath('message', 'User not verified');

    expect($admin->tokens()->count())->toBe(0);
});

it('validates the admin login payload', function () {
    $this->postJson('/api/v1/admin-login', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email', 'password']);
});

it('notifies every active admin through the database channel on login', function () {
    $actor = activeAdmin();
    $other = activeAdmin();
    $inactive = activeAdmin(['is_active' => false]);
    $customer = User::factory()->create(['type' => 'user', 'is_active' => true]);

    // No fakes: this proves the real listener runs, the `database` channel writes, and the no-op `fcm`
    // channel plus the log `broadcast` channel do not break the login.
    $this->postJson('/api/v1/admin-login', adminLoginPayload($actor->email))->assertOk();

    $notified = DB::table('notifications')->get();
    expect($notified)->toHaveCount(2)
        ->and($notified->pluck('notifiable_id')->sort()->values()->all())
        ->toBe(collect([$actor->id, $other->id])->sort()->values()->all())
        ->and($notified->pluck('notifiable_type')->unique()->all())
        ->toBe([User::class]);

    $data = json_decode($notified->first()->data, true);
    expect($data['resource_type'])->toBe('admin')
        ->and($data['admin_id'])->toBe($actor->id)
        ->and($data['title']['en'])->toBe('Admin login')
        ->and($data['message']['en'])->toBe($actor->name.' just logged in.')
        ->and($data['title']['ar'])->toBe('تسجيل دخول المشرف');
});

it('sends nothing when no other admin is active', function () {
    Notification::fake();
    $actor = activeAdmin();
    $inactive = activeAdmin(['is_active' => false]);

    $this->postJson('/api/v1/admin-login', adminLoginPayload($actor->email))->assertOk();

    Notification::assertSentTo($actor, AdminLoggedInNotification::class);
    Notification::assertNotSentTo($inactive, AdminLoggedInNotification::class);
});

it('broadcasts on the private admin channel with the legacy alias', function () {
    $admin = activeAdmin();
    $event = new AdminLoggedIn($admin, '127.0.0.1', 'phpunit-agent');

    expect($event->broadcastAs())->toBe('admin.logged.in')
        ->and($event->broadcastConnections())->toBe(['pusher'])
        ->and($event->broadcastOn()[0]->name)->toBe('private-admin.notifications')
        ->and($event->broadcastWith())->toMatchArray([
            'id' => $admin->id,
            'name' => $admin->name,
            'email' => $admin->email,
            'type' => 'admin',
        ]);
});
