<?php

// B8i2a: the checkout validation contract — legacy packages/marvel/src/Http/Requests/OrderCreateRequest.php
// (147), app/Enums/FulfillmentType, app/Exceptions/CartEmptyException.

use App\Enums\FulfillmentType;
use App\Enums\ItemType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Modules\Geo\Models\Country;
use Modules\Geo\Models\Governorate;
use Modules\Order\Http\Requests\OrderCreateRequest;
use Modules\Order\Models\Cart;
use Modules\Order\Models\CartItem;
use Modules\Product\Models\Product;
use Modules\Shipping\Models\PickupLocation;
use Modules\Users\Models\User;

uses(RefreshDatabase::class);

function ocrRoute(): void
{
    Route::middleware('api')->post('/test-order-create', function (OrderCreateRequest $request) {
        return response()->json([
            'validated' => $request->validated(),
            'shipping_type' => $request->input('shipping_type'),
        ]);
    });
}

function ocrUser(): User
{
    $user = User::factory()->create(['type' => 'customer']);
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function ocrProduct(ItemType|string $itemType = ItemType::PHYSICAL): Product
{
    static $n = 0;
    $n++;

    return Product::create([
        'name' => ['en' => "Checkout product {$n}", 'ar' => "منتج {$n}"],
        'slug' => "ocr-product-{$n}",
        'description' => ['en' => 'd', 'ar' => 'و'],
        'price' => 100,
        'quantity' => 10,
        'status' => true,
        'product_type' => 'simple',
        'item_type' => $itemType,
    ]);
}

function ocrCartWith(User $user, Product $product): Cart
{
    $cart = Cart::create(['user_id' => $user->id, 'status' => 'active', 'total_price' => 100]);

    CartItem::create([
        'cart_id' => $cart->id,
        'product_id' => $product->id,
        'quantity' => 1,
        'price' => 100,
        'total_price' => 100,
        'shipping_method' => 'SCHEDULED',
    ]);

    return $cart;
}

function ocrGovernorateId(): int
{
    $country = Country::create(['name' => ['en' => 'Egypt', 'ar' => 'مصر'], 'phone_code' => '+20', 'status' => true]);

    return Governorate::create([
        'country_id' => $country->id,
        'name' => ['en' => 'Giza', 'ar' => 'الجيزة'],
        'status' => true,
    ])->id;
}

function ocrPickupLocation(): PickupLocation
{
    return PickupLocation::create([
        'store_name' => 'Dokki Hub',
        'address' => 'Dokki, Giza',
        'phone' => '+201000000000',
        'status' => true,
    ]);
}

it('accepts a delivery checkout with its delivery data', function () {
    ocrRoute();
    ocrUser();
    ocrCartWith(User::query()->first(), ocrProduct());

    $this->postJson('/test-order-create', [
        'name' => 'Mohammed',
        'user_phone' => '+201151410813',
        'user_email' => 'm@example.test',
        'address' => ['city' => 'Giza', 'street' => 'Nile St'],
        'governorate_id' => ocrGovernorateId(),
        'payment_method' => 'cod',
        'fulfillment_type' => FulfillmentType::DELIVERY,
    ])->assertOk()
        ->assertJsonPath('validated.name', 'Mohammed')
        ->assertJsonPath('validated.fulfillment_type', FulfillmentType::DELIVERY);
});

it('requires the customer identity and the delivery area', function (array $payload, string $field) {
    ocrRoute();
    ocrUser();
    ocrCartWith(User::query()->first(), ocrProduct());

    $this->postJson('/test-order-create', array_merge([
        'name' => 'Mohammed',
        'user_phone' => '+201151410813',
        'address' => ['city' => 'Giza'],
        'governorate_id' => ocrGovernorateId(),
        'fulfillment_type' => FulfillmentType::DELIVERY,
    ], $payload))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'no name' => [['name' => null], 'name'],
    'no phone' => [['user_phone' => null], 'user_phone'],
    'no address' => [['address' => null], 'address'],
    'no governorate' => [['governorate_id' => null], 'governorate_id'],
    'bad email' => [['user_email' => 'not-an-email'], 'user_email'],
]);

it('does not require delivery data for a digital-only cart', function () {
    ocrRoute();
    ocrUser();
    ocrCartWith(User::query()->first(), ocrProduct(ItemType::DIGITAL));

    $this->postJson('/test-order-create', [
        'name' => 'Mohammed',
        'user_phone' => '+201151410813',
        'fulfillment_type' => FulfillmentType::DELIVERY,
    ])->assertOk();
});

it('requires a pickup location for pickup and forbids delivery with pay at cashier', function () {
    ocrRoute();
    ocrUser();
    ocrCartWith(User::query()->first(), ocrProduct());
    $location = ocrPickupLocation();

    $this->postJson('/test-order-create', [
        'name' => 'Mohammed',
        'user_phone' => '+201151410813',
        'fulfillment_type' => FulfillmentType::PICKUP,
    ])->assertUnprocessable()->assertJsonValidationErrors('pickup_location_id');

    $this->postJson('/test-order-create', [
        'name' => 'Mohammed',
        'user_phone' => '+201151410813',
        'fulfillment_type' => FulfillmentType::PICKUP,
        'pickup_location_id' => $location->id,
    ])->assertOk();

    // pay_at_cashier only ever combines with pickup, and says so in the customer's language.
    $this->postJson('/test-order-create', [
        'name' => 'Mohammed',
        'user_phone' => '+201151410813',
        'payment_method' => 'pay_at_cashier',
        'fulfillment_type' => FulfillmentType::DELIVERY,
        'address' => ['city' => 'Giza'],
        'governorate_id' => ocrGovernorateId(),
    ])->assertUnprocessable()
        ->assertJsonPath('errors.fulfillment_type.0', __('checkout.pay_at_cashier_requires_pickup'));
});

it('normalizes the shipping type and refuses unknown values', function () {
    ocrRoute();
    ocrUser();
    ocrCartWith(User::query()->first(), ocrProduct());

    $this->postJson('/test-order-create', [
        'name' => 'Mohammed',
        'user_phone' => '+201151410813',
        'address' => ['city' => 'Giza'],
        'governorate_id' => ocrGovernorateId(),
        'fulfillment_type' => FulfillmentType::DELIVERY,
        'shipping_type' => '  LOCAL ',
    ])->assertOk()
        ->assertJsonPath('shipping_type', 'local');

    $this->postJson('/test-order-create', [
        'name' => 'Mohammed',
        'user_phone' => '+201151410813',
        'address' => ['city' => 'Giza'],
        'governorate_id' => ocrGovernorateId(),
        'fulfillment_type' => FulfillmentType::DELIVERY,
        'shipping_type' => 'teleport',
    ])->assertUnprocessable()->assertJsonValidationErrors('shipping_type');

    $this->postJson('/test-order-create', [
        'name' => 'Mohammed',
        'user_phone' => '+201151410813',
        'address' => ['city' => 'Giza'],
        'governorate_id' => ocrGovernorateId(),
        'fulfillment_type' => FulfillmentType::DELIVERY,
        'flow_code' => 'no-such-flow',
    ])->assertUnprocessable()->assertJsonValidationErrors('flow_code');
});

it('validates the analytics consent vocabulary', function () {
    ocrRoute();
    ocrUser();
    ocrCartWith(User::query()->first(), ocrProduct());

    $base = [
        'name' => 'Mohammed',
        'user_phone' => '+201151410813',
        'address' => ['city' => 'Giza'],
        'governorate_id' => ocrGovernorateId(),
        'fulfillment_type' => FulfillmentType::DELIVERY,
    ];

    $this->postJson('/test-order-create', array_merge($base, [
        'analytics' => [
            'client_id' => 'client-1',
            'session_id' => 'session-1',
            'consent' => ['ad_user_data' => 'GRANTED', 'ad_personalization' => 'denied'],
        ],
    ]))->assertOk();

    $this->postJson('/test-order-create', array_merge($base, [
        'analytics' => ['consent' => ['ad_user_data' => 'maybe']],
    ]))->assertUnprocessable()->assertJsonValidationErrors('analytics.consent.ad_user_data');
});
