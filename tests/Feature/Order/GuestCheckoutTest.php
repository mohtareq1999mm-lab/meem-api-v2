<?php

// B8i5b: guest checkout — legacy app/Services/Guest/GuestCheckoutService.php (all 187 lines),
// app/Services/Guest/GuestIdempotencyService.php (all lines), app/Models/GuestIdempotencyKey.php
// and app/Http/Controllers/Api/General/Guest/GuestCheckoutController.php (all 41 lines),
// route routes/api.php lines 261-263.

use App\Enums\ItemType;
use App\Models\GuestIdempotencyKey;
use App\Models\GuestIdentity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Geo\Models\Country;
use Modules\Geo\Models\Governorate;
use Modules\Order\Models\Order;
use Modules\Order\Models\Transaction;
use Modules\Product\Models\Product;
use Modules\Shipping\Models\ShippingPrice;

uses(RefreshDatabase::class);

/** @return array{0:string,1:string} */
function gchkSession($test): array
{
    $response = $test->postJson('/api/v1/guest/session');

    return [
        (string) $response->getCookie('meem_guest', false)?->getValue(),
        (string) $response->getCookie('meem_guest_csrf', false)?->getValue(),
    ];
}

function gchkBrowser($test, array $session)
{
    return $test->withCredentials()
        ->withUnencryptedCookie('meem_guest', $session[0])
        ->withUnencryptedCookie('meem_guest_csrf', $session[1])
        ->withHeader('X-CSRF-Token', $session[1]);
}

function gchkProduct(array $overrides = []): Product
{
    static $n = 0;
    $n++;

    return Product::create(array_merge([
        'name' => ['en' => "Guest checkout product {$n}", 'ar' => "منتج {$n}"],
        'slug' => "gchk-product-{$n}",
        'description' => ['en' => 'd', 'ar' => 'و'],
        'price' => 100,
        'quantity' => 10,
        'stock_quantity' => 10,
        'reserved_quantity' => 0,
        'sold_quantity' => 0,
        'in_stock' => true,
        'status' => true,
        'product_type' => 'simple',
        'item_type' => ItemType::PHYSICAL,
    ], $overrides));
}

function gchkGovernorate(): Governorate
{
    $countryId = Country::create(['name' => ['en' => 'Egypt', 'ar' => 'مصر'], 'phone_code' => '+20', 'status' => true])->id;

    static $n = 0;
    $n++;

    $governorate = Governorate::create([
        'country_id' => $countryId,
        'name' => ['en' => "Guest area {$n}", 'ar' => "منطقة {$n}"],
        'status' => true,
    ]);

    ShippingPrice::create([
        'governorate_id' => $governorate->id,
        'price' => 20,
        'estimated_days' => 2,
        'status' => true,
    ]);

    return $governorate;
}

function gchkFillCart($test, array $session, Product $product, int $quantity = 1): void
{
    gchkBrowser($test, $session)->postJson('/api/v1/guest/cart/items', [
        'item' => ['product_id' => $product->id, 'quantity' => $quantity, 'shipping_method' => 'scheduled'],
    ])->assertCreated();
}

function gchkPayload(Governorate $governorate, array $overrides = []): array
{
    return array_merge([
        'name' => 'Guest Mohammed',
        'user_phone' => '+201151410813',
        'address' => ['street' => 'Tahrir 1', 'city' => 'Giza'],
        'governorate_id' => $governorate->id,
        'payment_method' => 'cod',
    ], $overrides);
}

it('creates a guest order with tracking and cancellation tokens', function () {
    $session = gchkSession($this);
    $product = gchkProduct();
    gchkFillCart($this, $session, $product, 2);
    $governorate = gchkGovernorate();
    $identity = GuestIdentity::query()->sole();

    $response = gchkBrowser($this, $session)->postJson('/api/v1/guest/checkout', gchkPayload($governorate));

    $response->assertCreated()
        ->assertJsonPath('message', __('message.MESSAGE.CHECKOUT_SUCCESSFUL'))
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.idempotent_replay', false)
        ->assertJsonPath('data.payment.next', 'initiate_payment')
        ->assertJsonPath('data.payment.method', 'cod');

    expect($response->json('data.tracking_token'))->not->toBeNull()
        ->and($response->json('data.cancellation_token'))->not->toBeNull();

    $order = Order::query()->sole();
    expect((int) $order->guest_id)->toBe((int) $identity->id)
        ->and($order->user_id)->toBeNull()
        ->and($order->payment_method)->toBe('cod')
        ->and((float) $order->total_price)->toBe(220.0);
});

it('answers CART_NOT_FOUND when the guest has no cart', function () {
    $session = gchkSession($this);
    $governorate = gchkGovernorate();

    gchkBrowser($this, $session)->postJson('/api/v1/guest/checkout', gchkPayload($governorate))
        ->assertStatus(400)
        ->assertJsonPath('message', __('message.ERROR.CART_NOT_FOUND'));

    expect(Order::query()->count())->toBe(0);
});

it('refuses cashier and unknown payment methods for guests', function () {
    $session = gchkSession($this);
    gchkFillCart($this, $session, gchkProduct());
    $governorate = gchkGovernorate();

    // Cashier is a valid authenticated method but never a guest one: the service refuses it.
    gchkBrowser($this, $session)->postJson('/api/v1/guest/checkout', gchkPayload($governorate, ['payment_method' => 'pay_at_cashier']))
        ->assertStatus(422)
        ->assertJsonPath('message', __('guest_checkout.payment_method_not_supported'));

    // An unknown method never reaches the service: the form request allow-list rejects it.
    gchkBrowser($this, $session)->postJson('/api/v1/guest/checkout', gchkPayload($governorate, ['payment_method' => 'crypto']))
        ->assertStatus(422);

    expect(Order::query()->count())->toBe(0);
});

it('requires a verified guest credential', function () {
    $governorate = gchkGovernorate();

    $this->postJson('/api/v1/guest/checkout', gchkPayload($governorate))->assertUnauthorized();

    expect(Order::query()->count())->toBe(0);
});

it('replays a completed idempotent checkout without a second order', function () {
    $session = gchkSession($this);
    gchkFillCart($this, $session, gchkProduct());
    $governorate = gchkGovernorate();
    $payload = gchkPayload($governorate);

    $first = gchkBrowser($this, $session)
        ->withHeader('Idempotency-Key', 'gchk-key-1')
        ->postJson('/api/v1/guest/checkout', $payload);

    $first->assertCreated()->assertJsonPath('data.idempotent_replay', false);

    $claim = GuestIdempotencyKey::query()->sole();
    expect($claim->status)->toBe(GuestIdempotencyKey::STATUS_COMPLETED)
        ->and((int) $claim->order_id)->toBe((int) Order::query()->sole()->id)
        // Raw credentials are never stored for replay.
        ->and($claim->response)->not->toHaveKey('tracking_token');

    $second = gchkBrowser($this, $session)
        ->withHeader('Idempotency-Key', 'gchk-key-1')
        ->postJson('/api/v1/guest/checkout', $payload);

    $second->assertCreated()
        ->assertJsonPath('data.idempotent_replay', true)
        ->assertJsonPath('data.tracking_token', null)
        ->assertJsonPath('data.cancellation_token', null);

    expect(Order::query()->count())->toBe(1)
        ->and(Transaction::query()->count())->toBe(0);
});

it('rejects a reused idempotency key with a different payload', function () {
    $session = gchkSession($this);
    gchkFillCart($this, $session, gchkProduct());
    $governorate = gchkGovernorate();

    gchkBrowser($this, $session)
        ->withHeader('Idempotency-Key', 'gchk-key-2')
        ->postJson('/api/v1/guest/checkout', gchkPayload($governorate))
        ->assertCreated();

    gchkBrowser($this, $session)
        ->withHeader('Idempotency-Key', 'gchk-key-2')
        ->postJson('/api/v1/guest/checkout', gchkPayload($governorate, ['name' => 'Someone Else']))
        ->assertStatus(422)
        ->assertJsonPath('message', __('guest_checkout.idempotency_mismatch'));
});
