<?php

// B8i5: the checkout HTTP doors — legacy app/Http/Controllers/Api/General/OrderController.php
// (eligiblePromotions 192-201, checkout 203-272, markCodAsPaid 306-317, markCashierPaid 319-330,
// manualPaidReason 341-350), the offline half of App\Services\Payment\PaymentCheckoutHandler
// (277-341) and the legacy routes routes/api.php lines 273-283.

use App\Enums\ItemType;
use App\Enums\Permission as PermissionName;
use App\Enums\ShippingMethod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Laravel\Sanctum\Sanctum;
use Modules\Geo\Models\Country;
use Modules\Geo\Models\Governorate;
use Modules\Order\Models\Cart;
use Modules\Order\Models\CartItem;
use Modules\Order\Models\Order;
use Modules\Order\Models\Transaction;
use Modules\Order\Services\CheckoutPaymentHandler;
use Modules\Order\Services\OrderService;
use Modules\Product\Models\Product;
use Modules\Shipping\Models\PickupLocation;
use Modules\Shipping\Models\ShippingPrice;
use Modules\Users\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

function chkUser(string $email = 'chk-customer@example.test'): User
{
    static $n = 0;
    $n++;

    return User::create([
        'name' => 'Checkout Customer '.$n,
        'email' => $n > 1 ? $n.'-'.$email : $email,
        'password' => bcrypt('password'),
    ]);
}

function chkProduct(int $stock = 10, float $price = 100): Product
{
    static $n = 0;
    $n++;

    return Product::create([
        'name' => ['en' => "Checkout product {$n}", 'ar' => "منتج {$n}"],
        'slug' => "chk-product-{$n}",
        'description' => ['en' => 'd', 'ar' => 'و'],
        'price' => $price,
        'quantity' => $stock,
        'stock_quantity' => $stock,
        'reserved_quantity' => 0,
        'sold_quantity' => 0,
        'in_stock' => true,
        'status' => true,
        'product_type' => 'simple',
        'item_type' => ItemType::PHYSICAL,
    ]);
}

function chkCart(User $user, Product $product, int $quantity = 1): Cart
{
    $cart = Cart::create([
        'user_id' => $user->id,
        'status' => 'active',
        'total_price' => 0,
    ]);

    CartItem::create([
        'cart_id' => $cart->id,
        'product_id' => $product->id,
        'quantity' => $quantity,
        'price' => 100,
        'total_price' => 100 * $quantity,
        'shipping_method' => ShippingMethod::SCHEDULED,
    ]);

    return $cart->fresh();
}

function chkGovernorate(): Governorate
{
    $countryId = Country::create(['name' => ['en' => 'Egypt', 'ar' => 'مصر'], 'phone_code' => '+20', 'status' => true])->id;

    static $n = 0;
    $n++;

    $governorate = Governorate::create([
        'country_id' => $countryId,
        'name' => ['en' => "Checkout area {$n}", 'ar' => "منطقة {$n}"],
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

function chkPickup(): PickupLocation
{
    return PickupLocation::create([
        'store_name' => 'Checkout hub',
        'address' => 'Dokki, Giza',
        'phone' => '+201000000000',
        'status' => true,
    ]);
}

function chkStaff(): User
{
    Permission::findOrCreate(PermissionName::PAYMENTS_MARK_PAID, 'api');

    $user = chkUser('chk-staff@example.test');
    $user->update(['type' => 'admin']);
    $user->givePermissionTo(PermissionName::PAYMENTS_MARK_PAID);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    Sanctum::actingAs($user->fresh(), ['*'], 'sanctum');

    return $user;
}

function chkPayload(Governorate $governorate, array $overrides = []): array
{
    return array_merge([
        'name' => 'Mohammed',
        'user_phone' => '+201151410813',
        'address' => ['street' => 'Tahrir 1', 'city' => 'Giza'],
        'governorate_id' => $governorate->id,
    ], $overrides);
}

it('requires a token on every checkout door', function () {
    $this->getJson('/api/v1/checkout/promotions')->assertUnauthorized();
    $this->postJson('/api/v1/checkout', [])->assertUnauthorized();
    $this->postJson('/api/v1/checkout/cod/1/mark-paid', [])->assertUnauthorized();
    $this->postJson('/api/v1/checkout/cashier/1/mark-paid', [])->assertUnauthorized();
});

it('places a COD order and opens a pending cod transaction', function () {
    $user = chkUser();
    Sanctum::actingAs($user, ['*'], 'sanctum');
    $product = chkProduct();
    chkCart($user, $product, 2);
    $governorate = chkGovernorate();

    $response = $this->postJson('/api/v1/checkout', chkPayload($governorate, ['payment_method' => 'cod']));

    $response->assertOk()
        ->assertJsonPath('message', __('checkout.cod_success'))
        ->assertJsonPath('data.order_id', fn ($id) => is_numeric($id));

    $order = Order::query()->where('user_id', $user->id)->firstOrFail();
    $transaction = Transaction::query()->where('order_id', $order->id)->firstOrFail();

    expect($order->payment_method)->toBe('cod')
        ->and($transaction->payment_method)->toBe('cod')
        ->and($transaction->status)->toBe('pending')
        ->and((float) $transaction->amount)->toBe((float) $order->total_price)
        ->and($transaction->currency)->toBe((string) ($order->currency_code ?: config('payment.default_currency')));
});

it('refuses cash on delivery for pickup fulfillment', function () {
    $user = chkUser();
    Sanctum::actingAs($user, ['*'], 'sanctum');
    chkCart($user, chkProduct());
    $pickup = chkPickup();

    $this->postJson('/api/v1/checkout', [
        'name' => 'Mohammed',
        'user_phone' => '+201151410813',
        'payment_method' => 'cod',
        'fulfillment_type' => 'pickup',
        'pickup_location_id' => $pickup->id,
    ])->assertStatus(422)->assertJsonPath('message', __('message.'.COD_NOT_AVAILABLE_FOR_PICKUP));

    expect(Order::query()->count())->toBe(0);
});

it('opens a pending cashier transaction for a pay-at-cashier order', function () {
    $user = chkUser();
    $this->actingAs($user);
    $product = chkProduct();
    chkCart($user, $product);

    $order = app(OrderService::class)->addItemsInOrder(
        (function () use ($user) {
            $request = Request::create('/test', 'POST', [
                'name' => 'Mohammed',
                'user_phone' => '+201151410813',
                'payment_method' => 'pay_at_cashier',
            ]);
            $request->setUserResolver(fn () => $user);

            return $request;
        })()
    );

    $request = Request::create('/test', 'POST', []);
    $request->setUserResolver(fn () => $user);

    $response = app(CheckoutPaymentHandler::class)->handleCashierQrPayment($request, $order);

    expect($response->getStatusCode())->toBe(200)
        ->and($response->getData(true)['message'])->toBe(__('message.'.CHECKOUT_SUCCESSFUL));

    $transaction = Transaction::query()->where('order_id', $order->id)->firstOrFail();

    expect($transaction->payment_method)->toBe('pay_at_cashier')
        ->and($transaction->status)->toBe('pending');
});

it('fails an online checkout closed when the gateway has no keys', function () {
    $user = chkUser();
    Sanctum::actingAs($user, ['*'], 'sanctum');
    chkCart($user, chkProduct());
    $governorate = chkGovernorate();

    // B8i6f: the online branch now dispatches through handleOnlinePayment. With no gateway
    // secrets the registry gate refuses before any provider call and answers 422.
    $this->postJson('/api/v1/checkout', chkPayload($governorate, ['payment_method' => 'online']))
        ->assertStatus(422)
        ->assertJsonPath('message', __('message.ERROR.PAYMENT_GATEWAY_UNAVAILABLE'));

    // The order itself is created exactly as legacy does before it dispatches the gateway.
    expect(Order::query()->where('user_id', $user->id)->count())->toBe(1)
        ->and(Transaction::query()->count())->toBe(0);
});

it('rejects an unknown payment method after creating nothing payable', function () {
    $user = chkUser();
    Sanctum::actingAs($user, ['*'], 'sanctum');
    chkCart($user, chkProduct());
    $governorate = chkGovernorate();

    $this->postJson('/api/v1/checkout', chkPayload($governorate, ['payment_method' => 'crypto']))
        ->assertStatus(422);

    expect(Transaction::query()->count())->toBe(0);
});

it('answers CART_NOT_FOUND without an active cart on both doors', function () {
    $user = chkUser();
    Sanctum::actingAs($user, ['*'], 'sanctum');
    $governorate = chkGovernorate();

    $this->getJson('/api/v1/checkout/promotions')
        ->assertStatus(400)
        ->assertJsonPath('message', __('message.'.CART_NOT_FOUND));

    $this->postJson('/api/v1/checkout', chkPayload($governorate, ['payment_method' => 'cod']))
        ->assertStatus(400)
        ->assertJsonPath('message', __('message.'.CART_NOT_FOUND));

    expect(Order::query()->count())->toBe(0);
});

it('marks a pending cod transaction paid and completes the order', function () {
    $customer = chkUser();
    Sanctum::actingAs($customer, ['*'], 'sanctum');
    $product = chkProduct();
    chkCart($customer, $product);
    $governorate = chkGovernorate();

    $orderId = $this->postJson('/api/v1/checkout', chkPayload($governorate, ['payment_method' => 'cod']))
        ->assertOk()
        ->json('data.order_id');

    chkStaff();

    $this->postJson("/api/v1/checkout/cod/{$orderId}/mark-paid", ['reason' => '<b>Cash</b> handed over'])
        ->assertOk()
        ->assertJsonPath('message', __('message.'.PAYMENT_SUCCESSFUL));

    $transaction = Transaction::query()->where('order_id', $orderId)->firstOrFail();

    expect($transaction->status)->toBe('paid')
        ->and($transaction->paid_at)->not->toBeNull()
        ->and(Order::query()->find($orderId)->status)->toBe('completed');
});

it('refuses a manual mark-paid without a pending transaction', function () {
    $customer = chkUser();
    Sanctum::actingAs($customer, ['*'], 'sanctum');
    $product = chkProduct();
    chkCart($customer, $product);
    $governorate = chkGovernorate();

    $orderId = $this->postJson('/api/v1/checkout', chkPayload($governorate, ['payment_method' => 'cod']))
        ->assertOk()
        ->json('data.order_id');

    Transaction::query()->where('order_id', $orderId)->update(['status' => 'paid']);

    chkStaff();

    $this->postJson("/api/v1/checkout/cod/{$orderId}/mark-paid")
        ->assertStatus(422)
        ->assertJsonPath('message', __('checkout.no_pending_cod_transaction'));
});

it('requires the payments.mark_paid permission to confirm a manual payment', function () {
    $customer = chkUser();
    Sanctum::actingAs($customer, ['*'], 'sanctum');
    $product = chkProduct();
    chkCart($customer, $product);
    $governorate = chkGovernorate();

    $orderId = $this->postJson('/api/v1/checkout', chkPayload($governorate, ['payment_method' => 'cod']))
        ->assertOk()
        ->json('data.order_id');

    $this->postJson("/api/v1/checkout/cod/{$orderId}/mark-paid")->assertForbidden();

    expect(Transaction::query()->where('order_id', $orderId)->firstOrFail()->status)->toBe('pending');
});
