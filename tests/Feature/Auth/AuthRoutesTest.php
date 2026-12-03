<?php

use App\Enums\Permission as P;
use App\Notifications\OneTimePasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Modules\Access\Models\Role;
use Modules\Users\Models\User;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

class FailingOneTimePasswordNotification extends OneTimePasswordNotification
{
    public function via(object $notifiable): array
    {
        throw new RuntimeException('mail transport down');
    }
}

function activeCustomer(array $over = []): User
{
    return User::factory()->create($over + [
        'type' => 'user',
        'is_active' => true,
    ]);
}

function registerPayload(array $over = []): array
{
    return $over + [
        'first_name' => 'New',
        'last_name' => 'Customer',
        'email' => 'new.customer@gmail.com',
        'phone_number' => '01000000009',
        'password' => 'secret123',
        'password_confirmation' => 'secret123',
        'policy' => 1,
    ];
}

// ---- POST /token ----

it('logs a customer in by email and returns a sanctum token with the legacy payload', function () {
    $role = new Role;
    $role->name = 'customer';
    $role->setTranslations('display_name', ['en' => 'Customer']);
    $role->guard_name = 'api';
    $role->save();

    $user = activeCustomer();
    $user->assignRole('customer');
    Permission::findOrCreate(P::VIEW_PROFILE, 'api');
    $user->givePermissionTo(P::VIEW_PROFILE);

    $res = $this->postJson('/api/v1/token', [
        'email' => $user->email,
        'password' => 'password',
    ])->assertOk();

    $res->assertJsonPath('success', true)
        ->assertJsonPath('message', 'User logged in successfully')
        ->assertJsonPath('data.email_verified', true)
        ->assertJsonPath('data.role.0', 'customer');

    expect($res->json('data.token'))->toBeString()->not->toBeEmpty()
        ->and($res->json('data.permissions'))->toContain(P::VIEW_PROFILE)
        ->and($res->json('data.expires_at'))->not->toBeNull()
        // ADR 0029: the no-op post-authentication adds no merge payload.
        ->and($res->json('data.guest_cart_merge'))->toBeNull();

    expect($user->tokens()->count())->toBe(1);
});

it('logs a customer in by phone number', function () {
    $user = activeCustomer(['phone_number' => '01000000002']);

    $this->postJson('/api/v1/token', [
        'phone_number' => '01000000002',
        'password' => 'password',
    ])->assertOk()->assertJsonPath('success', true);
});

it('expires the customer token after 14 weekdays', function () {
    $user = activeCustomer();

    $res = $this->postJson('/api/v1/token', [
        'email' => $user->email,
        'password' => 'password',
    ])->assertOk();

    $expiresAt = Carbon::parse($res->json('data.expires_at'));
    expect($expiresAt->toDateString())->toBe(now()->addWeekdays(14)->toDateString());
});

it('rejects a wrong password, an inactive customer and an admin account with 404', function () {
    $user = activeCustomer();
    $inactive = activeCustomer(['is_active' => false]);
    $admin = User::factory()->create(['type' => 'admin', 'is_active' => true]);

    $this->postJson('/api/v1/token', ['email' => $user->email, 'password' => 'wrongpass'])
        ->assertNotFound()
        ->assertJsonPath('success', false)
        ->assertJsonPath('message', 'Invalid credentials');

    $this->postJson('/api/v1/token', ['email' => $inactive->email, 'password' => 'password'])
        ->assertNotFound()
        ->assertJsonPath('message', 'Invalid credentials');

    // Legacy filters on type = user, so an admin email never authenticates here.
    $this->postJson('/api/v1/token', ['email' => $admin->email, 'password' => 'password'])
        ->assertNotFound()
        ->assertJsonPath('message', 'Invalid credentials');

    expect($user->tokens()->count())->toBe(0);
});

it('validates the login payload', function () {
    $this->postJson('/api/v1/token', ['password' => 'password'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email', 'phone_number']);

    $this->postJson('/api/v1/token', ['email' => 'not-an-email', 'password' => 'password'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email']);

    $this->postJson('/api/v1/token', ['email' => 'a@b.co', 'password' => 'short'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['password']);
});

// ---- POST /logout ----

it('requires a token to log out', function () {
    $this->postJson('/api/v1/logout')->assertUnauthorized();
});

it('deletes only the token used for the request', function () {
    $user = activeCustomer();
    $used = $user->createToken('auth_token')->plainTextToken;
    $other = $user->createToken('auth_token')->plainTextToken;

    $this->withHeader('Authorization', 'Bearer '.$used)
        ->postJson('/api/v1/logout')
        ->assertOk()
        ->assertJsonPath('message', 'Logged out successfully');

    expect($user->tokens()->count())->toBe(1);

    // A deleted token stops authenticating. Guard instances are cached inside one test process, so the
    // resolved guards are dropped first to mimic a fresh request.
    $this->app['auth']->forgetGuards();

    $this->withHeader('Authorization', 'Bearer '.$used)
        ->postJson('/api/v1/logout')
        ->assertUnauthorized();

    $this->app['auth']->forgetGuards();

    $this->withHeader('Authorization', 'Bearer '.$other)
        ->postJson('/api/v1/logout')
        ->assertOk();
});

// ---- POST /register ----

it('registers a customer, sends the email otp and issues no token', function () {
    Notification::fake();

    $res = $this->postJson('/api/v1/register', registerPayload())->assertOk();

    $res->assertJsonPath('success', true)
        ->assertJsonPath('message', 'User registered successfully')
        ->assertJsonPath('data.otp_status', true);

    $user = User::where('email', 'new.customer@gmail.com')->firstOrFail();
    expect($user->name)->toBe('New Customer')
        ->and($user->type)->toBe('user')
        ->and($user->is_active)->toBe(1)
        ->and($user->email_verified_at)->toBeNull()
        ->and($user->tokens()->count())->toBe(0);

    Notification::assertSentTo($user, OneTimePasswordNotification::class);
});

it('registers without an email and sends no otp', function () {
    Notification::fake();

    $payload = registerPayload(['phone_number' => '01000000010']);
    unset($payload['email']);

    $this->postJson('/api/v1/register', $payload)
        ->assertOk()
        ->assertJsonPath('data.otp_status', true);

    $user = User::where('phone_number', '01000000010')->firstOrFail();
    expect($user->email)->toBeNull();
    Notification::assertNothingSent();
});

it('returns 201 with requires_resend when the otp cannot be sent', function () {
    config(['one-time-passwords.notification' => FailingOneTimePasswordNotification::class]);

    $this->postJson('/api/v1/register', registerPayload(['phone_number' => '01000000011']))
        ->assertStatus(201)
        ->assertJsonPath('success', true)
        ->assertJsonPath('message', 'Account created successfully but failed to send verification code')
        ->assertJsonPath('data.requires_resend', true)
        ->assertJsonPath('data.otp_status', false)
        ->assertJsonPath('data.email', 'new.customer@gmail.com');

    expect(User::where('phone_number', '01000000011')->exists())->toBeTrue();
});

it('validates the registration payload', function () {
    activeCustomer(['email' => 'taken@example.com', 'phone_number' => '01000000012']);

    $this->postJson('/api/v1/register', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['first_name', 'last_name', 'phone_number', 'password', 'policy']);

    $this->postJson('/api/v1/register', registerPayload(['phone_number' => '01000000012']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['phone_number']);

    $this->postJson('/api/v1/register', registerPayload(['phone_number' => '01000000013', 'password' => 'secret123', 'password_confirmation' => 'different']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['password']);

    $this->postJson('/api/v1/register', registerPayload(['phone_number' => '01000000014', 'policy' => 0]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['policy']);

    expect(User::where('phone_number', '01000000012')->count())->toBe(1);
});
