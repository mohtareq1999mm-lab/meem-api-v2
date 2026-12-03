<?php

use App\Jobs\SendPasswordResetEmailJob;
use App\Mail\ForgetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Modules\Users\Models\User;

uses(RefreshDatabase::class);

function resetCustomer(array $over = []): User
{
    return User::factory()->create($over + [
        'type' => 'user',
        'is_active' => true,
        'email' => 'reset.customer@gmail.com',
        'password' => Hash::make('secret123'),
    ]);
}

function seedResetToken(string $email, string $otp, ?DateTimeInterface $createdAt = null): void
{
    DB::table('password_resets')->updateOrInsert(
        ['email' => $email],
        ['token' => Hash::make($otp), 'created_at' => $createdAt ?? now()]
    );
}

// ---- POST /forget-password ----

it('answers the same generic message for an unknown email and sends nothing', function () {
    Queue::fake();

    $this->postJson('/api/v1/forget-password', ['email' => 'nobody@gmail.com'])
        ->assertOk()
        ->assertJson([
            'status' => 200,
            'success' => true,
            'message' => 'Check your inbox for password reset email',
        ]);

    expect(DB::table('password_resets')->count())->toBe(0);
    Queue::assertNothingPushed();
});

it('stores a hashed 6-digit token and queues the reset email for a known email', function () {
    Queue::fake();
    $user = resetCustomer();

    $this->postJson('/api/v1/forget-password', ['email' => $user->email])
        ->assertOk()
        ->assertJson(['message' => 'Check your inbox for password reset email']);

    $row = DB::table('password_resets')->where('email', $user->email)->first();
    expect($row)->not->toBeNull();

    $job = null;
    Queue::assertPushed(SendPasswordResetEmailJob::class, function ($queued) use (&$job) {
        $job = $queued;

        return $queued->queue === 'medium';
    });

    expect($job->email)->toBe($user->email)
        ->and($job->token)->toMatch('/^\d{6}$/')
        ->and(Hash::check($job->token, $row->token))->toBeTrue();
});

it('replaces the previous token when the customer asks twice', function () {
    Queue::fake();
    $user = resetCustomer();

    $this->postJson('/api/v1/forget-password', ['email' => $user->email])->assertOk();
    $first = DB::table('password_resets')->where('email', $user->email)->value('token');

    $this->postJson('/api/v1/forget-password', ['email' => $user->email])->assertOk();
    $second = DB::table('password_resets')->where('email', $user->email)->value('token');

    expect(DB::table('password_resets')->where('email', $user->email)->count())->toBe(1)
        ->and($second)->not->toBe($first);
});

it('sends the reset mailable through the queued job', function () {
    Mail::fake();
    $user = resetCustomer();

    (new SendPasswordResetEmailJob($user->email, '123456'))->handle();

    Mail::assertSent(ForgetPassword::class, function (ForgetPassword $mail) use ($user) {
        return $mail->hasTo($user->email) && (string) $mail->token === '123456';
    });
});

it('renders the reset email with the token', function () {
    expect((new ForgetPassword('123456'))->render())->toContain('123456');
});

// Legacy quirk: forgetPassword has no validation at all, so a malformed email still gets the generic answer.
it('answers the generic message for a malformed email instead of validating it', function () {
    Queue::fake();

    $this->postJson('/api/v1/forget-password', ['email' => 'not-an-email'])
        ->assertOk()
        ->assertJson(['message' => 'Check your inbox for password reset email']);

    expect(DB::table('password_resets')->count())->toBe(0);
    Queue::assertNothingPushed();
});

// ---- POST /verify-forget-password-token ----

it('confirms a valid reset token', function () {
    $user = resetCustomer();
    seedResetToken($user->email, '123456');

    $this->postJson('/api/v1/verify-forget-password-token', [
        'email' => $user->email,
        'otp' => '123456',
    ])->assertOk()->assertJson(['status' => 200, 'success' => true, 'message' => 'Token is valid']);
});

it('rejects a wrong otp', function () {
    $user = resetCustomer();
    seedResetToken($user->email, '123456');

    $this->postJson('/api/v1/verify-forget-password-token', [
        'email' => $user->email,
        'otp' => '654321',
    ])->assertStatus(400)->assertJson(['status' => 400, 'success' => false, 'message' => 'Invalid token']);
});

it('rejects an otp when no reset was requested', function () {
    $user = resetCustomer();

    $this->postJson('/api/v1/verify-forget-password-token', [
        'email' => $user->email,
        'otp' => '123456',
    ])->assertStatus(400)->assertJson(['message' => 'Invalid token']);
});

it('rejects a token older than the configured 60 minutes', function () {
    $user = resetCustomer();
    seedResetToken($user->email, '123456', now()->subMinutes(61));

    $this->postJson('/api/v1/verify-forget-password-token', [
        'email' => $user->email,
        'otp' => '123456',
    ])->assertStatus(400)->assertJson(['message' => 'Invalid token']);
});

it('locks the email out after 5 failed verifications', function () {
    $user = resetCustomer();
    seedResetToken($user->email, '123456');

    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/api/v1/verify-forget-password-token', [
            'email' => $user->email,
            'otp' => '000000',
        ])->assertStatus(400);
    }

    $this->postJson('/api/v1/verify-forget-password-token', [
        'email' => $user->email,
        'otp' => '000000',
    ])->assertStatus(429)->assertJson([
        'status' => 429,
        'success' => false,
        'message' => 'Too many requests. Please try again later.',
        'data' => null,
    ]);

    // The lockout is per email and outranks a correct token.
    $this->postJson('/api/v1/verify-forget-password-token', [
        'email' => $user->email,
        'otp' => '123456',
    ])->assertStatus(429);
});

it('validates the verify payload', function () {
    $this->postJson('/api/v1/verify-forget-password-token', ['email' => 'nope'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['email', 'otp']);
});

// ---- POST /reset-password ----

it('resets the password, revokes tokens and clears the token row', function () {
    $user = resetCustomer();
    $user->createToken('auth_token');
    seedResetToken($user->email, '123456');

    $this->postJson('/api/v1/reset-password', [
        'email' => $user->email,
        'otp' => '123456',
        'password' => 'brandnew123',
        'password_confirmation' => 'brandnew123',
    ])->assertOk()->assertJson(['status' => 200, 'success' => true, 'message' => 'Password reset successfully']);

    expect(Hash::check('brandnew123', $user->fresh()->password))->toBeTrue()
        ->and($user->tokens()->count())->toBe(0)
        ->and(DB::table('password_resets')->where('email', $user->email)->count())->toBe(0);
});

it('refuses to reset with a wrong otp and leaves the password alone', function () {
    $user = resetCustomer();
    seedResetToken($user->email, '123456');

    $this->postJson('/api/v1/reset-password', [
        'email' => $user->email,
        'otp' => '654321',
        'password' => 'brandnew123',
        'password_confirmation' => 'brandnew123',
    ])->assertStatus(400)->assertJson(['status' => 400, 'success' => false, 'message' => 'Invalid token']);

    expect(Hash::check('secret123', $user->fresh()->password))->toBeTrue();
});

it('locks the email out of reset-password after 5 failed attempts', function () {
    $user = resetCustomer();
    seedResetToken($user->email, '123456');

    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/api/v1/reset-password', [
            'email' => $user->email,
            'otp' => '000000',
            'password' => 'brandnew123',
            'password_confirmation' => 'brandnew123',
        ])->assertStatus(400);
    }

    $this->postJson('/api/v1/reset-password', [
        'email' => $user->email,
        'otp' => '123456',
        'password' => 'brandnew123',
        'password_confirmation' => 'brandnew123',
    ])->assertStatus(429);
});

it('validates the reset payload', function () {
    $this->postJson('/api/v1/reset-password', [
        'email' => 'reset.customer@gmail.com',
        'otp' => '123456',
        'password' => 'short',
    ])->assertStatus(422)->assertJsonValidationErrors(['password']);
});

// ---- POST /change-password ----

it('changes the password of the authenticated customer and revokes tokens', function () {
    $user = resetCustomer();
    $token = $user->createToken('auth_token')->plainTextToken;
    $user->createToken('auth_token');

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/api/v1/change-password', [
            'oldPassword' => 'secret123',
            'newPassword' => 'brandnew123',
            'newPassword_confirmation' => 'brandnew123',
        ])->assertOk()->assertJson([
            'status' => 200,
            'success' => true,
            'message' => 'Password reset successfully',
        ]);

    expect(Hash::check('brandnew123', $user->fresh()->password))->toBeTrue()
        ->and($user->tokens()->count())->toBe(0);
});

it('rejects a wrong old password', function () {
    $user = resetCustomer();
    $token = $user->createToken('auth_token')->plainTextToken;

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/api/v1/change-password', [
            'oldPassword' => 'wrongpass',
            'newPassword' => 'brandnew123',
            'newPassword_confirmation' => 'brandnew123',
        ])->assertStatus(400)->assertJson([
            'status' => 400,
            'success' => false,
            'message' => 'Old password is incorrect',
        ]);

    expect(Hash::check('secret123', $user->fresh()->password))->toBeTrue();
});

it('requires authentication for change-password', function () {
    $this->postJson('/api/v1/change-password', [
        'oldPassword' => 'secret123',
        'newPassword' => 'brandnew123',
        'newPassword_confirmation' => 'brandnew123',
    ])->assertStatus(401);
});

it('rejects a new password equal to the old one', function () {
    $user = resetCustomer();
    $token = $user->createToken('auth_token')->plainTextToken;

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/api/v1/change-password', [
            'oldPassword' => 'secret123',
            'newPassword' => 'secret123',
            'newPassword_confirmation' => 'secret123',
        ])->assertStatus(422)->assertJsonValidationErrors(['newPassword']);
});

it('rejects a new password without confirmation', function () {
    $user = resetCustomer();
    $token = $user->createToken('auth_token')->plainTextToken;

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/api/v1/change-password', [
            'oldPassword' => 'secret123',
            'newPassword' => 'brandnew123',
        ])->assertStatus(422)->assertJsonValidationErrors(['newPassword']);
});
