<?php

// B8h2: guest cart (legacy routes/api.php 207-222, GuestCartController 106, GuestCartService 267,
// GuestCartEligibility 214, GuestCartRejectionReason, GuestCartRejectionException, GuestEligibilityVerdict).

use App\Enums\GuestCartRejectionReason;
use App\Enums\ItemType;
use App\Exceptions\GuestCartRejectionException;
use App\Models\GuestIdentity;
use App\Services\Guest\GuestCartService;
use App\Services\Guest\GuestCredentialService;
use App\Services\Guest\GuestIdentityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Order\Models\Cart;
use Modules\Order\Models\CartItem;
use Modules\Product\Models\Product;

uses(RefreshDatabase::class);

/**
 * Open a guest session and return [raw credential, csrf token].
 *
 * @return array{0:string,1:string}
 */
function gctSession($test): array
{
    $response = $test->postJson('/api/v1/guest/session');

    return [
        (string) $response->getCookie('meem_guest', false)?->getValue(),
        (string) $response->getCookie('meem_guest_csrf', false)?->getValue(),
    ];
}

/**
 * A credential pair minted directly, for cases that must NOT reuse the ambient test cookies (once
 * withCredentials() is on, a second POST /guest/session resumes the existing session instead of creating one).
 *
 * @return array{0:string,1:string}
 */
function gctDirectSession(): array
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

/** A browser request carrying the guest credential (and, for writes, the double-submit token). */
function gctBrowser($test, array $session, bool $withCsrf = true)
{
    $request = $test->withCredentials()
        ->withUnencryptedCookie('meem_guest', $session[0])
        ->withUnencryptedCookie('meem_guest_csrf', $session[1]);

    return $withCsrf ? $request->withHeader('X-CSRF-Token', $session[1]) : $request;
}

function gctProduct(array $overrides = []): Product
{
    static $n = 0;
    $n++;

    return Product::create(array_merge([
        'name' => ['en' => "Guest product {$n}", 'ar' => "منتج {$n}"],
        'slug' => "gct-product-{$n}",
        'description' => ['en' => 'd', 'ar' => 'و'],
        'price' => 100,
        'quantity' => 10,
        'status' => true,
        'product_type' => 'simple',
        'item_type' => ItemType::PHYSICAL,
    ], $overrides));
}

it('serves an empty cart read with no credential and never mints an identity or a cart', function () {
    $this->getJson('/api/v1/guest/cart')
        ->assertOk()
        ->assertJsonPath('message', __('message.MESSAGE.FETCH_DATA_SUCCESSFULLY'))
        ->assertJsonPath('data.cart', null);

    expect(GuestIdentity::query()->count())->toBe(0)
        ->and(Cart::query()->count())->toBe(0);
});

it('requires a verified session for every cart write and mints nothing', function () {
    $this->postJson('/api/v1/guest/cart/items', [])->assertUnauthorized()
        ->assertJsonPath('message', __('guest_checkout.session_required'));
    $this->putJson('/api/v1/guest/cart/items', [])->assertUnauthorized();
    $this->deleteJson('/api/v1/guest/cart/items/1')->assertUnauthorized();
    $this->deleteJson('/api/v1/guest/cart')->assertUnauthorized();

    expect(GuestIdentity::query()->count())->toBe(0)
        ->and(Cart::query()->count())->toBe(0);
});

it('creates the cart on first add with server-side pricing, guest ownership and re-queued cookies', function () {
    $session = gctSession($this);
    $product = gctProduct(['price' => 100]);
    $identity = GuestIdentity::query()->sole();
    $expiresBefore = $identity->expires_at;

    $response = gctBrowser($this, $session)->postJson('/api/v1/guest/cart/items', [
        'item' => ['product_id' => $product->id, 'quantity' => 2, 'shipping_method' => 'scheduled'],
    ]);

    $response->assertCreated()
        ->assertJsonPath('message', __('message.MESSAGE.CREATE_CART_SUCCESSFULLY'))
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.cart.total_items', 1)
        ->assertJsonPath('data.cart.total_quantity', 2);

    // Cart mutation re-queues the browser cookie transport.
    expect($response->getCookie('meem_guest', false))->not->toBeNull();

    $cart = Cart::query()->sole();
    expect($cart->guest_id)->toBe($identity->id)
        ->and($cart->user_id)->toBeNull()
        ->and($cart->status)->toBe('active')
        ->and((float) $cart->total_price)->toBe(200.0)
        ->and($cart->guest_expires_at)->not->toBeNull();

    $item = CartItem::query()->where('cart_id', $cart->id)->sole();
    expect((float) $item->price)->toBe(100.0)
        ->and((float) $item->total_price)->toBe(200.0);

    // Retention moved forward on a genuine mutation.
    expect($identity->fresh()->expires_at->greaterThanOrEqualTo($expiresBefore))->toBeTrue();
});

it('updates, removes a single line and clears the cart', function () {
    $session = gctSession($this);
    $product = gctProduct(['price' => 50]);

    $added = gctBrowser($this, $session)->postJson('/api/v1/guest/cart/items', [
        'item' => ['product_id' => $product->id, 'quantity' => 1, 'shipping_method' => 'scheduled'],
    ])->assertCreated();

    $itemId = $added->json('data.cart.normal_items.0.id');
    expect($itemId)->not->toBeNull();

    // Update is increment/decrement, exactly as the authenticated cart contract (1 + 2 = 3).
    gctBrowser($this, $session)->putJson('/api/v1/guest/cart/items', [
        'item' => [
            'product_id' => $product->id,
            'quantity' => 2,
            'shipping_method' => 'scheduled',
            'operation' => 'increment',
        ],
    ])->assertOk()
        ->assertJsonPath('message', __('message.MESSAGE.UPDATE_CART_SUCCESSFULLY'))
        ->assertJsonPath('data.cart.total_quantity', 3);

    expect((float) Cart::query()->sole()->total_price)->toBe(150.0);

    gctBrowser($this, $session)->deleteJson('/api/v1/guest/cart/items/'.$itemId)
        ->assertOk()
        ->assertJsonPath('message', __('message.MESSAGE.DELETE_CART_ITEM_SUCCESSFULLY'));

    expect((float) Cart::query()->sole()->total_price)->toBe(0.0);

    // An unknown line is a 404, not a silent success.
    gctBrowser($this, $session)->deleteJson('/api/v1/guest/cart/items/'.$itemId)
        ->assertNotFound()
        ->assertJsonPath('message', __('message.ERROR.DELETE_CART_ITEM_FAILED'));

    gctBrowser($this, $session)->deleteJson('/api/v1/guest/cart')
        ->assertOk()
        ->assertJsonPath('message', __('message.MESSAGE.DELETE_CART_SUCCESSFULLY'));

    // Clearing again is idempotent: the cart row still exists, now empty.
    gctBrowser($this, $session)->deleteJson('/api/v1/guest/cart')
        ->assertOk()
        ->assertJsonPath('data.cart.total_quantity', 0);

    // A guest with no cart at all is the 404 case.
    $other = gctDirectSession();
    gctBrowser($this, $other)->deleteJson('/api/v1/guest/cart')
        ->assertNotFound()
        ->assertJsonPath('message', __('message.ERROR.CART_NOT_FOUND'));
});

it('rejects a cookie-authenticated write without the double-submit token', function () {
    $session = gctSession($this);
    $product = gctProduct();

    gctBrowser($this, $session, false)->postJson('/api/v1/guest/cart/items', [
        'item' => ['product_id' => $product->id, 'quantity' => 1, 'shipping_method' => 'scheduled'],
    ])->assertStatus(419)
        ->assertJsonPath('message', __('guest_checkout.csrf_failed'));

    expect(Cart::query()->count())->toBe(0);
});

it('rejects ineligible lines with a machine-readable reason', function (array $overrides, array $item, GuestCartRejectionReason $reason) {
    $session = gctSession($this);
    $product = gctProduct($overrides);

    gctBrowser($this, $session)->postJson('/api/v1/guest/cart/items', [
        'item' => array_merge(['product_id' => $product->id], $item),
    ])->assertStatus(422)
        ->assertJsonPath('data.reason', $reason->value)
        ->assertJsonPath('message', __('guest_checkout.'.$reason->value));

    expect(Cart::query()->count())->toBe(0);
})->with([
    'digital product' => [['item_type' => ItemType::DIGITAL], ['quantity' => 1, 'shipping_method' => 'scheduled'], GuestCartRejectionReason::DIGITAL_NOT_SUPPORTED],
    'fast shipping' => [[], ['quantity' => 1, 'shipping_method' => 'fast'], GuestCartRejectionReason::FAST_SHIPPING_NOT_SUPPORTED],
    'over stock' => [['quantity' => 2], ['quantity' => 5, 'shipping_method' => 'scheduled'], GuestCartRejectionReason::INSUFFICIENT_STOCK],
]);

it('rejects an unknown cart operation at the domain boundary', function () {
    // HTTP validation already refuses unknown operations, so the closed reason is asserted where the
    // rule lives (non-HTTP callers: login merge and the repository's own defensive guard).
    $identity = app(GuestIdentityService::class);
    $session = gctSession($this);
    $product = gctProduct();
    $guest = GuestIdentity::query()->sole();

    expect(fn () => app(GuestCartService::class)->addItem($guest, [
        'product_id' => $product->id,
        'quantity' => 1,
        'shipping_method' => 'scheduled',
        'operation' => 'bogus',
    ]))->toThrow(GuestCartRejectionException::class, __('guest_checkout.invalid_operation'));

    expect($session[0])->toBeString()->not->toBe('')
        ->and($identity)->not->toBeNull();
});

it('rejects an unknown product as unavailable', function () {
    // HTTP validation refuses an unknown product id first (exists:products,id), so the closed reason is
    // asserted where the rule lives: the domain boundary used by login merge.
    $session = gctSession($this);
    $guest = GuestIdentity::query()->sole();

    expect(fn () => app(GuestCartService::class)->addItem($guest, [
        'product_id' => 999999,
        'quantity' => 1,
        'shipping_method' => 'scheduled',
    ]))->toThrow(GuestCartRejectionException::class, __('guest_checkout.product_unavailable'));

    // The HTTP boundary reports it as a field error, never a 201.
    $invalid = gctBrowser($this, $session)->postJson('/api/v1/guest/cart/items', [
        'item' => ['product_id' => 999999, 'quantity' => 1, 'shipping_method' => 'scheduled'],
    ])->assertStatus(422);

    expect(array_key_exists('item.product_id', (array) $invalid->json('errors')))->toBeTrue()
        ->and(Cart::query()->count())->toBe(0);
});

it('never extends retention on reads', function () {
    $session = gctSession($this);
    $identity = GuestIdentity::query()->sole();
    $fixed = now()->addDay()->startOfSecond();
    $identity->forceFill(['expires_at' => $fixed])->save();

    gctBrowser($this, $session)->getJson('/api/v1/guest/cart')
        ->assertOk()
        ->assertJsonPath('data.cart', null);

    expect($identity->fresh()->expires_at->equalTo($fixed))->toBeTrue();
});

it('keeps two guest carts isolated and resolves ownership from the credential only', function () {
    $first = gctSession($this);
    $second = gctSession($this);

    expect(GuestIdentity::query()->count())->toBe(2);

    $a = gctProduct(['price' => 100]);
    $b = gctProduct(['price' => 250]);

    gctBrowser($this, $first)->postJson('/api/v1/guest/cart/items', [
        'item' => ['product_id' => $a->id, 'quantity' => 1, 'shipping_method' => 'scheduled'],
    ])->assertCreated();

    gctBrowser($this, $second)->postJson('/api/v1/guest/cart/items', [
        'item' => ['product_id' => $b->id, 'quantity' => 2, 'shipping_method' => 'scheduled'],
    ])->assertCreated();

    expect(Cart::query()->count())->toBe(2);

    gctBrowser($this, $first)->getJson('/api/v1/guest/cart')
        ->assertOk()
        ->assertJsonPath('data.cart.total_price', 100);

    gctBrowser($this, $second)->getJson('/api/v1/guest/cart')
        ->assertOk()
        ->assertJsonPath('data.cart.total_price', 500);

    // The owning guest is the credential holder, never a client-supplied id.
    $carts = Cart::query()->orderBy('id')->pluck('guest_id')->all();
    expect($carts)->toHaveCount(2)
        ->and(array_unique($carts))->toHaveCount(2);
});
