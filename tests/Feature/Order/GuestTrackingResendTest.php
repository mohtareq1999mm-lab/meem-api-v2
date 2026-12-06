<?php

// B8h3b: session-bound tracking-link re-delivery — legacy routes/api.php 256-259, GuestOrderController::
// resendTrackingLink, GuestTrackingLinkResendService (76), GuestTrackingLinkNotifier (153) and SMSService (112).

use App\Models\GuestIdentity;
use App\Services\Guest\GuestCredentialService;
use App\Services\Guest\GuestIdentityService;
use App\Services\Guest\GuestOrderTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Order\Models\Order;
use Modules\Users\Models\User;

uses(RefreshDatabase::class);

function gtrSession($test): array
{
    $response = $test->postJson('/api/v1/guest/session');

    return [
        (string) $response->getCookie('meem_guest', false)?->getValue(),
        (string) $response->getCookie('meem_guest_csrf', false)?->getValue(),
    ];
}

function gtrBrowser($test, array $session)
{
    return $test->withCredentials()
        ->withUnencryptedCookie('meem_guest', $session[0])
        ->withUnencryptedCookie('meem_guest_csrf', $session[1])
        ->withHeader('X-CSRF-Token', $session[1]);
}

function gtrIdentity(array $session): GuestIdentity
{
    return GuestIdentity::query()
        ->where('token_hash', app(GuestIdentityService::class)->hashToken($session[0]))
        ->sole();
}

function gtrDirectSession(): array
{
    $credentials = app(GuestCredentialService::class);
    $identities = app(GuestIdentityService::class);
    $raw = $credentials->mint();

    $identity = GuestIdentity::create([
        'token_hash' => $identities->hashToken($raw),
        'expires_at' => now()->addDays(7),
    ]);

    return [$raw, $identities->csrfToken($identity)];
}

function gtrOrder(GuestIdentity $identity, array $attributes = []): Order
{
    static $seq = 0;
    $seq++;

    return Order::create(array_merge([
        'guest_id' => $identity->id,
        'user_id' => null,
        'name' => 'Resend Guest '.$seq,
        'user_phone' => '+2011955500'.$seq,
        'user_email' => 'gtr'.$seq.'@example.test',
        'price' => 100,
        'total_price' => 100,
        'shipping_price' => 0,
        'status' => 'pending',
    ], $attributes));
}

it('re-issues a fresh tracking token to the owning session and never returns it', function () {
    $session = gtrSession($this);
    $identity = gtrIdentity($session);
    $order = gtrOrder($identity);

    $before = app(GuestOrderTokenService::class)->issueTrackingToken($order);
    expect($before)->not->toBeNull();

    $response = gtrBrowser($this, $session)
        ->postJson('/api/v1/guest/orders/'.$order->id.'/resend-tracking-link')
        ->assertOk()
        ->assertJsonPath('message', __('guest_checkout.tracking_link_resent'))
        ->assertJsonPath('data.order_id', $order->id);

    // Rotation: the stored hash is a NEW token, and the raw value never appears in the response.
    $fresh = $order->fresh()->guest_tracking_token_hash;
    expect($fresh)->not->toBe(app(GuestOrderTokenService::class)->hash($before))
        ->and(json_encode($response->json()))->not->toContain((string) $fresh);

    // The old link dies with the rotation.
    $this->postJson('/api/v1/guest/orders/track', ['token' => $before])->assertNotFound();
});

it('refuses another guest and a claimed order', function () {
    $session = gtrSession($this);
    $identity = gtrIdentity($session);
    $order = gtrOrder($identity);

    gtrBrowser($this, gtrDirectSession())
        ->postJson('/api/v1/guest/orders/'.$order->id.'/resend-tracking-link')
        ->assertNotFound()
        ->assertJsonPath('message', __('guest_checkout.order_not_found'));

    // Claimed by a registered account: the former guest cookie loses access.
    $order->forceFill(['user_id' => User::factory()->create()->id])->save();

    gtrBrowser($this, $session)
        ->postJson('/api/v1/guest/orders/'.$order->id.'/resend-tracking-link')
        ->assertNotFound();
});

it('never resurrects an admin-revoked tracking link', function () {
    $session = gtrSession($this);
    $identity = gtrIdentity($session);
    $order = gtrOrder($identity);

    app(GuestOrderTokenService::class)->revokeTracking($order);
    $revokedHash = $order->fresh()->guest_tracking_token_hash;

    gtrBrowser($this, $session)
        ->postJson('/api/v1/guest/orders/'.$order->id.'/resend-tracking-link')
        ->assertStatus(409)
        ->assertJsonPath('message', __('guest_checkout.tracking_revoked'));

    expect($order->fresh()->guest_tracking_token_hash)->toBe($revokedHash);
});

it('requires a verified session to re-deliver a link', function () {
    $session = gtrSession($this);
    $identity = gtrIdentity($session);
    $order = gtrOrder($identity);

    $this->postJson('/api/v1/guest/orders/'.$order->id.'/resend-tracking-link')
        ->assertUnauthorized()
        ->assertJsonPath('message', __('guest_checkout.session_required'));
});
