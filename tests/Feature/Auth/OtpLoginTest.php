<?php

use App\Notifications\OneTimePasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Modules\Users\Models\User;

uses(RefreshDatabase::class);

beforeEach(function () {
    // Local gateway: the credential-free dev/test path legacy falls back to outside production.
    config([
        'auth.active_otp_gateway' => 'local',
        'auth.local_otp_enabled' => true,
        'auth.local_otp_code' => '123456',
        'auth.master_otp' => null,
    ]);
});

function otpCustomer(array $over = []): User
{
    return User::factory()->create($over + [
        'type' => 'user',
        'is_active' => true,
        'email' => 'otp.customer@gmail.com',
        'phone_number' => '01000000011',
        'password' => bcrypt('secret123'),
    ]);
}

// ---- POST /send-otp-code ----

it('sends an otp to a known phone number and returns the gateway id', function () {
    $user = otpCustomer();

    $this->postJson('/api/v1/send-otp-code', ['phone_number' => $user->phone_number])
        ->assertOk()
        ->assertJsonPath('status', 200)
        ->assertJsonPath('success', true)
        ->assertJsonPath('message', 'OTP sent successfully')
        ->assertJsonPath('data.otp_id', 'local-verification-id');
});

it('answers the same success message for an unknown phone number (anti-enumeration)', function () {
    $this->postJson('/api/v1/send-otp-code', ['phone_number' => '01000009999'])
        ->assertOk()
        ->assertJsonPath('message', 'OTP sent successfully')
        ->assertJsonPath('data', null);
});

it('sends an email otp through the configured notification', function () {
    Notification::fake();
    $user = otpCustomer();

    $this->postJson('/api/v1/send-otp-code', ['email' => $user->email])
        ->assertOk()
        ->assertJsonPath('message', 'OTP sent successfully');

    Notification::assertSentTo($user, OneTimePasswordNotification::class);
});

it('validates the send-otp payload', function () {
    $this->postJson('/api/v1/send-otp-code', [])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['email', 'phone_number']);
});

// ---- POST /otp-login (phone) ----

it('logs a customer in with a phone otp', function () {
    $user = otpCustomer();

    $res = $this->postJson('/api/v1/otp-login', [
        'phone_number' => $user->phone_number,
        'otp_id' => 'local-verification-id',
        'code' => '123456',
    ])->assertOk()
        ->assertJsonPath('message', 'User logged in successfully');

    expect($res->json('data.token'))->toBeString()->not->toBeEmpty();
});

it('rejects a wrong phone otp', function () {
    $user = otpCustomer();

    $this->postJson('/api/v1/otp-login', [
        'phone_number' => $user->phone_number,
        'otp_id' => 'local-verification-id',
        'code' => '000000',
    ])->assertStatus(400)->assertJsonPath('message', 'OTP verification failed');
});

it('answers 404 for a phone that belongs to no active customer', function () {
    $this->postJson('/api/v1/otp-login', [
        'phone_number' => '01000009999',
        'otp_id' => 'local-verification-id',
        'code' => '123456',
        // The phone path answers REQUIRED_INFO_MISSING (not USER_NOT_FOUND, which is the email path).
    ])->assertStatus(404)->assertJsonPath('message', 'Required information is missing');
});

// Legacy quirk: the OTP routes use the FAIL-CLOSED limiter (3/min per IP), so the 4th call in a minute is
// throttled by middleware before the per-identity lockout can ever be reached over HTTP.
it('throttles the otp routes even when global rate limiting is disabled', function () {
    $user = otpCustomer();

    for ($i = 0; $i < 3; $i++) {
        $this->postJson('/api/v1/otp-login', [
            'phone_number' => $user->phone_number,
            'otp_id' => 'local-verification-id',
            'code' => '000000',
        ])->assertStatus(400);
    }

    $this->postJson('/api/v1/otp-login', [
        'phone_number' => $user->phone_number,
        'otp_id' => 'local-verification-id',
        'code' => '123456',
    ])->assertStatus(429);
});

it('answers 429 when the per-identity lockout for the phone is already reached', function () {
    $user = otpCustomer();
    $key = 'auth_verify_fail_otp_phone_'.sha1(strtolower(trim($user->phone_number)));
    Cache::put($key, 5, now()->addMinutes(15));

    $this->postJson('/api/v1/otp-login', [
        'phone_number' => $user->phone_number,
        'otp_id' => 'local-verification-id',
        'code' => '123456',
    ])->assertStatus(429)->assertJsonPath('message', 'Too many requests. Please try again later.');
});

// ---- POST /otp-login (email) ----

it('logs a customer in with an email otp and marks the email verified', function () {
    $user = otpCustomer(['email_verified_at' => null]);
    $otp = $user->createOneTimePassword();

    $this->postJson('/api/v1/otp-login', [
        'email' => $user->email,
        'code' => $otp->password,
    ])->assertOk()->assertJsonPath('message', 'User logged in successfully');

    expect($user->fresh()->email_verified_at)->not->toBeNull();
});

it('answers 404 for an unknown email otp login', function () {
    $this->postJson('/api/v1/otp-login', [
        'email' => 'nobody@gmail.com',
        'code' => '123456',
    ])->assertStatus(404)->assertJsonPath('message', 'User not found');
});

// ---- POST /update-contact ----

it('updates the contact of the authenticated customer', function () {
    $user = otpCustomer();
    $token = $user->createToken('auth_token')->plainTextToken;

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/api/v1/update-contact', [
            'phone_number' => '01000000022',
            'otp_id' => 'local-verification-id',
            'code' => '123456',
        ])->assertOk()->assertJson([
            // Legacy quirk: updateContact returns a plain array, so the notice key is never translated.
            'message' => 'MESSAGE.CONTACT_UPDATE_SUCCESSFUL',
            'success' => true,
        ]);

    expect($user->profile()->first()->contact)->toBe('01000000022');
});

it('rejects a wrong otp on update-contact', function () {
    $user = otpCustomer();
    $token = $user->createToken('auth_token')->plainTextToken;

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/api/v1/update-contact', [
            'phone_number' => '01000000022',
            'otp_id' => 'local-verification-id',
            'code' => '000000',
        ])->assertStatus(400)->assertJsonPath('message', 'Failed to update contact information');
});

it('requires authentication for update-contact', function () {
    $this->postJson('/api/v1/update-contact', [
        'phone_number' => '01000000022',
        'otp_id' => 'local-verification-id',
        'code' => '123456',
    ])->assertStatus(401);
});

it('validates the update-contact payload', function () {
    $user = otpCustomer();
    $token = $user->createToken('auth_token')->plainTextToken;

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/api/v1/update-contact', ['phone_number' => '01000000022'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['otp_id', 'code']);
});
