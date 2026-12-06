<?php

// B8h3a: guest order reads and public tracking — legacy routes/api.php 228-252 (guest/track, guest/orders/
// {orderId}, guest/orders/{orderId}/access-tokens) and 386-390 (admin guest-tracking revoke), with
// GuestOrderController, GuestPublicOrderController::track, Admin\GuestTrackingController, GuestTrackingService,
// GuestTrackingLinkNotifier's payload contract, OrderResource and CustomerShipmentDetailResource.

use App\Enums\Permission;
use App\Models\GuestIdentity;
use App\Services\Guest\GuestCredentialService;
use App\Services\Guest\GuestIdentityService;
use App\Services\Guest\GuestOrderTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\Order\Models\Order;
use Modules\Order\Models\OrderTrackingEvent;
use Modules\Users\Models\User;
use Spatie\Permission\Models\Permission as SpatiePermission;

uses(RefreshDatabase::class);

function gotSession($test): array
{
    $response = $test->postJson('/api/v1/guest/session');

    return [
        (string) $response->getCookie('meem_guest', false)?->getValue(),
        (string) $response->getCookie('meem_guest_csrf', false)?->getValue(),
    ];
}

function gotBrowser($test, array $session, bool $withCsrf = true)
{
    $request = $test->withCredentials()
        ->withUnencryptedCookie('meem_guest', $session[0])
        ->withUnencryptedCookie('meem_guest_csrf', $session[1]);

    return $withCsrf ? $request->withHeader('X-CSRF-Token', $session[1]) : $request;
}

/**
 * A credential pair minted directly: once withCredentials() is on, a second POST /guest/session resumes the
 * ambient session instead of creating a new one.
 */
function gotDirectSession(): array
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

function gotGuestIdentity(array $session): GuestIdentity
{
    $service = app(GuestIdentityService::class);

    return GuestIdentity::query()
        ->where('token_hash', $service->hashToken($session[0]))
        ->sole();
}

function gotOrder(array $attributes = []): Order
{
    static $seq = 0;
    $seq++;

    return Order::create(array_merge([
        'name' => 'Guest Order '.$seq,
        'user_phone' => '+2011900000'.$seq,
        'user_email' => 'got'.$seq.'@example.test',
        'price' => 100,
        'total_price' => 100,
        'shipping_price' => 0,
        'status' => 'pending',
    ], $attributes));
}

function gotStaff(array $permissions = []): User
{
    static $seq = 0;
    $seq++;

    $user = User::factory()->create(['type' => 'admin', 'email' => $seq.'-got-staff@example.test']);

    foreach ($permissions as $permission) {
        SpatiePermission::findOrCreate($permission, 'api');
        $user->givePermissionTo($permission);
    }

    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

it('serves the owning guest its own order and hides every other order', function () {
    $session = gotSession($this);
    $identity = gotGuestIdentity($session);
    $order = gotOrder(['guest_id' => $identity->id, 'user_id' => null]);

    gotBrowser($this, $session)->getJson('/api/v1/guest/orders/'.$order->id)
        ->assertOk()
        ->assertJsonPath('data.order.id', $order->id)
        ->assertJsonPath('data.order.order_number', $order->order_number)
        ->assertJsonPath('data.can_cancel', true);

    // Another guest never reaches it.
    $other = gotDirectSession();
    gotBrowser($this, $other)->getJson('/api/v1/guest/orders/'.$order->id)
        ->assertNotFound()
        ->assertJsonPath('message', __('guest_checkout.order_not_found'));

    // A claimed order belongs to the account now; the old guest cookie must not reach it.
    $order->forceFill(['user_id' => User::factory()->create()->id])->save();

    gotBrowser($this, $session)->getJson('/api/v1/guest/orders/'.$order->id)
        ->assertNotFound();
});

it('re-issues public credentials to the owning browser only', function () {
    $session = gotSession($this);
    $identity = gotGuestIdentity($session);
    $order = gotOrder(['guest_id' => $identity->id, 'user_id' => null]);

    $response = gotBrowser($this, $session)->postJson('/api/v1/guest/orders/'.$order->id.'/access-tokens')
        ->assertOk()
        ->assertJsonPath('data.order_id', $order->id)
        ->assertJsonPath('data.tracking_revoked', false)
        ->assertJsonPath('data.tracking_expires_at', null);

    $trackingToken = (string) $response->json('data.tracking_token');
    expect($trackingToken)->not->toBe('')
        ->and($response->json('data.cancellation_token'))->toBeString();

    // The stored value is only a hash.
    expect($order->fresh()->guest_tracking_token_hash)->toBe(app(GuestOrderTokenService::class)->hash($trackingToken))
        ->and($order->fresh()->guest_tracking_token_hash)->not->toBe($trackingToken);

    // Another guest cannot mint credentials for it.
    $other = gotDirectSession();
    gotBrowser($this, $other)->postJson('/api/v1/guest/orders/'.$order->id.'/access-tokens')
        ->assertNotFound();
});

it('tracks by token and refuses invalid, foreign and revoked tokens', function () {
    $session = gotSession($this);
    $identity = gotGuestIdentity($session);
    $order = gotOrder(['guest_id' => $identity->id, 'user_id' => null]);

    $token = app(GuestOrderTokenService::class)->issueTrackingToken($order);
    expect($token)->not->toBeNull();

    OrderTrackingEvent::create([
        'order_id' => $order->id,
        'event_type' => 'order.status_changed',
        'new_status' => 'pending',
        'event_timestamp' => now(),
        'customer_visible' => true,
        'customer_label_key' => 'tracking.events.status_changed',
    ]);

    $payload = $this->postJson('/api/v1/guest/orders/track', ['token' => $token])
        ->assertOk()
        ->assertJsonPath('message', __('guest_checkout.tracking_retrieved'))
        ->assertJsonPath('data.order.order_number', $order->order_number)
        ->assertJsonPath('data.order.status', 'pending')
        ->assertJsonPath('data.aggregate.has_shipments', false);

    // Public tracking is status only: no customer PII, no items, no money internals.
    $json = json_encode($payload->json());
    expect($json)->not->toContain((string) $order->user_phone)
        ->and($json)->not->toContain((string) $order->user_email)
        ->and($json)->not->toContain('user_phone');

    expect($payload->json('data.timeline'))->toBeArray()
        ->and($payload->json('data.tracking_expires_at'))->toBeNull();

    $this->postJson('/api/v1/guest/orders/track', ['token' => 'not-a-real-token'])
        ->assertNotFound()
        ->assertJsonPath('message', __('guest_checkout.tracking_link_invalid'));

    // Admin revocation kills an already-shared link.
    gotStaff([Permission::UPDATE_ORDER_STATUS]);
    $this->deleteJson('/api/v1/admin/orders/'.$order->id.'/guest-tracking')
        ->assertOk()
        ->assertJsonPath('message', __('guest_checkout.tracking_revoked'))
        ->assertJsonPath('data.tracking_revoked', true);

    $this->postJson('/api/v1/guest/orders/track', ['token' => $token])
        ->assertNotFound()
        ->assertJsonPath('message', __('guest_checkout.tracking_link_invalid'));

    // The owning session can never resurrect a revoked link.
    gotBrowser($this, $session)->postJson('/api/v1/guest/orders/'.$order->id.'/access-tokens')
        ->assertOk()
        ->assertJsonPath('data.tracking_token', null)
        ->assertJsonPath('data.tracking_revoked', true);
});

it('gates the admin revocation on authentication and the order-status permission', function () {
    $order = gotOrder(['status' => 'processing']);

    $this->deleteJson('/api/v1/admin/orders/'.$order->id.'/guest-tracking')->assertUnauthorized();

    gotStaff();
    $this->deleteJson('/api/v1/admin/orders/'.$order->id.'/guest-tracking')->assertForbidden();

    gotStaff([Permission::UPDATE_ORDER_STATUS]);
    $this->deleteJson('/api/v1/admin/orders/999999/guest-tracking')
        ->assertNotFound();
});
