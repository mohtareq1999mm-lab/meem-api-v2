<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\RedirectResponse;
use Laravel\Socialite\Contracts\Provider as SocialiteProvider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Modules\Users\Models\SocialLoginCode;
use Modules\Users\Models\User;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'services.google.redirect' => 'https://api.example.test/api/v1/social/google/callback',
        'shop.social_login.frontend_url' => 'https://shop.example.test',
        'shop.social_login.google_frontend_url' => null,
        'shop.social_login.code_ttl_minutes' => 10,
    ]);
});

function fakeSocialiteUser(string $id = 'g-123', string $name = 'Social Customer', ?string $email = 'social.customer@gmail.com'): void
{
    $socialUser = (new SocialiteUser)->map([
        'id' => $id,
        'name' => $name,
        'email' => $email,
    ]);

    $driver = Mockery::mock(SocialiteProvider::class);
    $driver->shouldReceive('stateless')->andReturnSelf();
    $driver->shouldReceive('redirectUrl')->andReturnSelf();
    $driver->shouldReceive('with')->andReturnSelf();
    $driver->shouldReceive('user')->andReturn($socialUser);
    $driver->shouldReceive('redirect')->andReturn(new RedirectResponse('https://accounts.google.com/o/oauth2/auth?client_id=x'));

    Socialite::shouldReceive('driver')->andReturn($driver);
}

// ---- GET /social/{provider} ----

it('returns the provider authorization url', function () {
    fakeSocialiteUser();

    $this->getJson('/api/v1/social/google')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('url', 'https://accounts.google.com/o/oauth2/auth?client_id=x');
});

it('serves the backwards-compatible redirect alias', function () {
    fakeSocialiteUser();

    $this->getJson('/api/v1/social/redirect?provider=google')
        ->assertOk()
        ->assertJsonPath('success', true);
});

it('rejects a provider that is not google or facebook', function () {
    $this->getJson('/api/v1/social/twitter')->assertStatus(500);
});

it('fails safely when the callback url is not configured', function () {
    config(['services.google.redirect' => '']);
    fakeSocialiteUser();

    $this->getJson('/api/v1/social/google')->assertStatus(500);
});

// ---- GET /social/{provider}/callback ----

it('returns a code to a mobile client and links the provider identity', function () {
    fakeSocialiteUser();

    $res = $this->getJson('/api/v1/social/google/callback?state=mobile')
        ->assertOk()
        ->assertJsonPath('success', true);

    $code = $res->json('code');
    expect($code)->toBeString()->toHaveLength(64);

    $user = User::where('email', 'social.customer@gmail.com')->first();
    expect($user)->not->toBeNull()
        ->and($user->type)->toBe('user')
        ->and($user->email_verified_at)->not->toBeNull();

    $this->assertDatabaseHas('social_login_codes', ['user_id' => $user->id, 'code' => $code]);
    $this->assertDatabaseHas('providers', ['user_id' => $user->id, 'provider' => 'google', 'provider_user_id' => 'g-123']);
});

it('redirects a web client to the frontend with the code', function () {
    fakeSocialiteUser();

    $res = $this->get('/api/v1/social/google/callback');

    $res->assertRedirect();
    expect($res->headers->get('Location'))->toStartWith('https://shop.example.test/?code=');
});

it('reuses the existing account for a known provider identity', function () {
    fakeSocialiteUser();
    $this->getJson('/api/v1/social/google/callback?state=mobile')->assertOk();

    fakeSocialiteUser();
    $this->getJson('/api/v1/social/google/callback?state=mobile')->assertOk();

    expect(User::where('email', 'social.customer@gmail.com')->count())->toBe(1);
});

// ---- POST /social/exchange ----

it('exchanges a code for a token and keeps the code reusable', function () {
    $user = User::factory()->create([
        'type' => 'user',
        'is_active' => true,
        'email' => 'exchange.customer@gmail.com',
    ]);
    $code = SocialLoginCode::create([
        'user_id' => $user->id,
        'code' => str_repeat('a', 64),
        'expires_at' => now()->addMinutes(10),
        'used' => false,
    ]);

    $this->postJson('/api/v1/social/exchange', ['code' => $code->code])
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('token_type', 'Bearer')
        ->assertJsonPath('user.email', $user->email);

    // Legacy keeps the code valid until expires_at, so a second exchange also succeeds.
    $this->postJson('/api/v1/social/exchange', ['code' => $code->code])->assertOk();
});

it('rejects an unknown code', function () {
    $this->postJson('/api/v1/social/exchange', ['code' => str_repeat('b', 64)])
        ->assertStatus(400)
        ->assertJsonPath('success', false)
        ->assertJsonPath('message', 'Invalid or expired authorization code.');
});

it('rejects an expired code', function () {
    $user = User::factory()->create(['type' => 'user', 'is_active' => true]);
    SocialLoginCode::create([
        'user_id' => $user->id,
        'code' => str_repeat('c', 64),
        'expires_at' => now()->subMinute(),
        'used' => false,
    ]);

    $this->postJson('/api/v1/social/exchange', ['code' => str_repeat('c', 64)])->assertStatus(400);
});

it('validates the exchange payload', function () {
    $this->postJson('/api/v1/social/exchange', [])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['code']);
});
