<?php

// B8h1: the guest identity foundation — legacy app/Services/Guest/GuestIdentityService.php,
// GuestCredentialService, GuestMobileSessionService, the four guest middleware, GuestSurface,
// config/guest_checkout.php and the five guest session routes (routes/api.php 181-205).

use App\Enums\GuestCredentialDomain;
use App\Enums\GuestErrorCode;
use App\Enums\GuestSurface;
use App\Models\GuestIdentity;
use App\Services\Guest\GuestCredentialService;
use App\Services\Guest\GuestIdentityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;

uses(RefreshDatabase::class);

function gidCookie($response, string $name): ?string
{
    $cookie = $response->getCookie($name, false);

    return $cookie?->getValue();
}

it('opens a guest session with an HttpOnly credential cookie and a readable CSRF cookie', function () {
    $response = $this->postJson('/api/v1/guest/session');

    $response->assertOk()
        ->assertJsonPath('status', 200)
        ->assertJsonPath('success', true)
        ->assertJsonPath('message', __('guest_checkout.session_ready'))
        ->assertJsonPath('data.cookies.session_cookie', 'meem_guest')
        ->assertJsonPath('data.cookies.csrf_cookie', 'meem_guest_csrf')
        ->assertJsonPath('data.cookies.csrf_header', 'X-CSRF-Token')
        ->assertJsonPath('data.cookies.http_only', true)
        ->assertJsonPath('data.cookies.ttl_days', 7)
        ->assertJsonPath('data.cookies.path', '/api');

    // The raw credential never appears in JSON; only the cookie carries it.
    $payload = json_encode($response->json());
    $raw = gidCookie($response, 'meem_guest');

    expect($raw)->not->toBeNull()
        ->and(strlen((string) $raw))->toBeGreaterThanOrEqual(GuestCredentialService::MIN_LENGTH)
        ->and($payload)->not->toContain((string) $raw)
        ->and($response->json('data.csrf_token'))->toBeString();

    $identity = GuestIdentity::query()->sole();
    $service = app(GuestIdentityService::class);

    expect($identity->revoked_at)->toBeNull()
        ->and($identity->expires_at->isFuture())->toBeTrue()
        ->and($identity->token_hash)->toBe($service->hashToken((string) $raw))
        ->and($response->json('data.csrf_token'))->toBe($service->csrfToken($identity));

    // Both cookies are issued, the credential one HttpOnly and the CSRF one readable.
    $credentialCookie = $response->getCookie('meem_guest', false);
    $csrfCookie = $response->getCookie('meem_guest_csrf', false);

    expect($credentialCookie?->isHttpOnly())->toBeTrue()
        ->and($csrfCookie?->isHttpOnly())->toBeFalse();
});

it('re-queues the cookies for an existing session without extending retention', function () {
    $first = $this->postJson('/api/v1/guest/session');
    $raw = (string) gidCookie($first, 'meem_guest');
    $csrf = (string) gidCookie($first, 'meem_guest_csrf');
    $expiresAt = $first->json('data.guest.expires_at');

    // JSON requests only carry cookies when credentials are explicitly allowed, and the guest cookies are
    // excluded from transport encryption (legacy EncryptCookies $except).
    $second = $this->withCredentials()
        ->withUnencryptedCookie('meem_guest', $raw)
        ->postJson('/api/v1/guest/session');

    // Retention is NOT extended: the stored identity keeps its original expiry.
    $second->assertOk()->assertJsonPath('data.guest.expires_at', $expiresAt);

    expect(GuestIdentity::query()->count())->toBe(1)
        ->and(gidCookie($second, 'meem_guest'))->toBe($raw)
        ->and(gidCookie($second, 'meem_guest_csrf'))->toBe($csrf);
});

it('revokes the session behind the cookie, idempotently and with no identity at all', function () {
    $opened = $this->postJson('/api/v1/guest/session');
    $raw = (string) gidCookie($opened, 'meem_guest');
    $csrf = (string) gidCookie($opened, 'meem_guest_csrf');

    $this->withCredentials()
        ->withUnencryptedCookie('meem_guest', $raw)
        ->withUnencryptedCookie('meem_guest_csrf', $csrf)
        ->withHeader('X-CSRF-Token', $csrf)
        ->deleteJson('/api/v1/guest/session')
        ->assertOk()
        ->assertJsonPath('message', __('guest_checkout.session_revoked'));

    expect(GuestIdentity::query()->sole()->revoked_at)->not->toBeNull();

    // No ambient credential: revocation is a safe no-op that still clears the cookies.
    $this->deleteJson('/api/v1/guest/session')
        ->assertOk()
        ->assertJsonPath('message', __('guest_checkout.session_revoked'));
});

it('rejects a cookie-authenticated state change without a matching double-submit token', function () {
    $opened = $this->postJson('/api/v1/guest/session');
    $raw = (string) gidCookie($opened, 'meem_guest');
    $csrf = (string) gidCookie($opened, 'meem_guest_csrf');

    $this->withCredentials()
        ->withUnencryptedCookie('meem_guest', $raw)
        ->withUnencryptedCookie('meem_guest_csrf', $csrf)
        ->deleteJson('/api/v1/guest/session')
        ->assertStatus(419)
        ->assertJsonPath('message', __('guest_checkout.csrf_failed'));

    $this->withCredentials()
        ->withUnencryptedCookie('meem_guest', $raw)
        ->withUnencryptedCookie('meem_guest_csrf', $csrf)
        ->withHeader('X-CSRF-Token', 'not-the-token')
        ->deleteJson('/api/v1/guest/session')
        ->assertStatus(419);

    expect(GuestIdentity::query()->sole()->revoked_at)->toBeNull();
});

it('enforces the exact-origin guard and never lets a wildcard authorize guest traffic', function () {
    config(['cors.allowed_origins' => ['https://shop.example.test']]);

    $this->postJson('/api/v1/guest/session', [], ['Origin' => 'https://evil.example.test'])
        ->assertForbidden()
        ->assertJsonPath('message', __('guest_checkout.origin_not_allowed'));

    $this->postJson('/api/v1/guest/session', [], ['Origin' => 'https://shop.example.test'])
        ->assertOk();

    // A wildcard entry never authorizes a cookie-authenticated guest route.
    config(['cors.allowed_origins' => ['*']]);

    $this->postJson('/api/v1/guest/session', [], ['Origin' => 'https://evil.example.test'])
        ->assertForbidden();
});

it('marks every guest response no-store', function () {
    $this->postJson('/api/v1/guest/session')
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private');
});

it('opens, rotates and revokes a mobile Bearer session', function () {
    $opened = $this->postJson('/api/v1/guest/mobile/session');

    $opened->assertCreated()
        ->assertJsonPath('status', 201)
        ->assertJsonPath('message', __('guest_checkout.mobile_session_ready'))
        ->assertJsonPath('data.token_type', 'Bearer')
        ->assertJsonPath('data.cart', null)
        ->assertJsonPath('data.guest.expires_at', fn ($value) => is_string($value) && $value !== '');

    $token = (string) $opened->json('data.token');
    expect($token)->toBeString()
        ->and(gidCookie($opened, 'meem_guest'))->toBeNull();

    $identity = GuestIdentity::query()->sole();
    expect($identity->mobile_token_hash)->toBe(app(GuestIdentityService::class)->hashMobileToken($token));

    // A usable credential presented again is a 409, never a second identity.
    $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/api/v1/guest/mobile/session')
        ->assertStatus(409)
        ->assertJsonPath('code', GuestErrorCode::MOBILE_SESSION_EXISTS->value)
        ->assertJsonPath('message', __('guest_checkout.mobile_session_exists'));

    expect(GuestIdentity::query()->count())->toBe(1);

    $rotated = $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/api/v1/guest/mobile/session/rotate')
        ->assertOk()
        ->assertJsonPath('message', __('guest_checkout.mobile_session_rotated'));

    $newToken = (string) $rotated->json('data.token');
    expect($newToken)->not->toBe($token);

    // The old token dies immediately; the new one works.
    $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/api/v1/guest/mobile/session/rotate')
        ->assertStatus(401)
        ->assertJsonPath('message', __('guest_checkout.session_required'));

    $this->withHeader('Authorization', 'Bearer '.$newToken)
        ->deleteJson('/api/v1/guest/mobile/session')
        ->assertOk()
        ->assertJsonPath('message', __('guest_checkout.mobile_session_revoked'));

    expect(GuestIdentity::query()->sole()->revoked_at)->not->toBeNull()
        ->and(GuestIdentity::query()->sole()->mobile_token_hash)->toBeNull();
});

it('rejects conflicting cookie and Bearer credentials instead of picking one', function () {
    $browser = $this->postJson('/api/v1/guest/session');
    $raw = (string) gidCookie($browser, 'meem_guest');

    $mobile = $this->postJson('/api/v1/guest/mobile/session');
    $token = (string) $mobile->json('data.token');

    $this->withCredentials()
        ->withUnencryptedCookie('meem_guest', $raw)
        ->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/api/v1/guest/session')
        ->assertStatus(401)
        ->assertJsonPath('code', GuestErrorCode::CREDENTIAL_CONFLICT->value)
        ->assertJsonPath('message', __('guest_checkout.credential_conflict'));
});

it('separates credential hashes per domain', function () {
    $credentials = app(GuestCredentialService::class);
    $raw = $credentials->mint();

    expect($credentials->isValidFormat($raw))->toBeTrue()
        ->and($credentials->isValidFormat('1|sanctum-token'))->toBeFalse()
        ->and($credentials->hash($raw, GuestCredentialDomain::Legacy))
        ->not->toBe($credentials->hash($raw, GuestCredentialDomain::Mobile))
        ->and($credentials->hash($raw, GuestCredentialDomain::Mobile))
        ->not->toBe($credentials->hash($raw, GuestCredentialDomain::Csrf));
});

it('registers the nine fail-closed guest limiters and the surface stacks', function () {
    foreach (['guest_session', 'guest_cart_read', 'guest_cart_write', 'guest_checkout', 'guest_payment', 'guest_tracking', 'guest_cancel_otp', 'guest_cancel', 'guest_resend'] as $name) {
        expect(RateLimiter::limiter($name))->not->toBeNull();
        expect(config('guest_checkout.throttle.'.$name.'.max'))->toBeInt();
    }

    expect(GuestSurface::SESSION_OPEN->middleware())->toBe(['guest.throttle:guest_session'])
        ->and(GuestSurface::SESSION_REVOKE->middleware())->toBe(['guest.csrf', 'guest.throttle:guest_session'])
        ->and(GuestSurface::MOBILE_SESSION->middleware())->toBe(['guest.throttle:guest_session'])
        ->and(GuestSurface::CART_WRITE->middleware())
        ->toBe(['guest.session', 'guest.csrf', 'guest.cookie_refresh', 'guest.throttle:guest_cart_write'])
        ->and(GuestSurface::ORDER_TRACK->middleware())->toBe(['guest.throttle:guest_tracking'])
        ->and(GuestSurface::CHECKOUT->middleware())->toBe(['guest.session', 'guest.csrf', 'guest.throttle:guest_checkout']);
});
