<?php

// B8i6a: the payment-path primitives — legacy app/Services/Payment/CurrencyPrecision.php (60 lines),
// PaymentCurrencyResolver.php (50), PaymentCompletionOutcome.php (41) and CustomerContactResolver.php (30),
// plus the full config/payment.php gateway block (legacy lines 1-161).

use App\Services\Payment\CurrencyPrecision;
use App\Services\Payment\CustomerContactResolver;
use App\Services\Payment\PaymentCompletionOutcome;
use App\Services\Payment\PaymentCurrencyResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Currency\Services\CurrencyService;
use Modules\Order\Models\Order;
use Modules\Users\Models\User;

uses(RefreshDatabase::class);

function payOrder(array $attributes = []): Order
{
    static $n = 0;
    $n++;

    return Order::create(array_merge([
        'user_id' => null,
        'name' => 'Payment Primitive '.$n,
        'user_phone' => '+2011600'.$n,
        'status' => 'pending',
        'payment_status' => 'pending',
        'fulfillment_status' => 'unfulfilled',
        'price' => 90,
        'total_price' => 100,
        'shipping_price' => 10,
        'payment_method' => 'online',
        'payment_gateway' => 'myfatoorah',
        'fulfillment_type' => 'delivery',
        'shipping_method' => 'SCHEDULED',
    ], $attributes));
}

it('models the 3-vs-2 decimal split for gateway amounts', function () {
    expect(CurrencyPrecision::decimalsFor('KWD'))->toBe(3)
        ->and(CurrencyPrecision::decimalsFor('kwd'))->toBe(3)
        ->and(CurrencyPrecision::decimalsFor(' KWD '))->toBe(3)
        ->and(CurrencyPrecision::decimalsFor('BHD'))->toBe(3)
        ->and(CurrencyPrecision::decimalsFor('USD'))->toBe(2)
        ->and(CurrencyPrecision::decimalsFor('EGP'))->toBe(2)
        // A 3dp total must survive the round instead of being truncated to 2dp.
        ->and(CurrencyPrecision::roundForCurrency(13.2555, 'KWD'))->toBe(13.256)
        ->and(CurrencyPrecision::roundForCurrency(13.2555, 'USD'))->toBe(13.26)
        ->and(CurrencyPrecision::toMinorUnits(13.255, 'KWD'))->toBe(13255)
        ->and(CurrencyPrecision::toMinorUnits(10.5, 'USD'))->toBe(1050)
        ->and(CurrencyPrecision::fromMinorUnits(13255, 'KWD'))->toBe(13.255)
        ->and(CurrencyPrecision::fromMinorUnits(1050, 'USD'))->toBe(10.5)
        ->and(CurrencyPrecision::formatForGateway(13.255, 'KWD'))->toBe('13.255')
        ->and(CurrencyPrecision::formatForGateway(10.5, 'USD'))->toBe('10.50');
});

it('resolves the order currency from the catalog snapshot first, then the order currency', function () {
    $resolver = app(PaymentCurrencyResolver::class);

    // The column is CHAR(3) on MySQL, so the snapshot is exercised through casing (MySQL strict mode
    // rejects the padded ' kwd ' value sqlite would accept); trim() itself is legacy-verbatim code.
    $snapshot = payOrder(['catalog_currency_code' => 'kwd', 'currency_code' => 'USD']);
    expect($resolver->forOrder($snapshot))->toBe('KWD');

    $orderCurrency = payOrder(['catalog_currency_code' => null, 'currency_code' => 'egp']);
    expect($resolver->forOrder($orderCurrency))->toBe('EGP');
});

it('falls back to the catalog currency and then to the configured default', function () {
    $order = payOrder(['catalog_currency_code' => null, 'currency_code' => null]);

    $catalog = Mockery::mock(CurrencyService::class);
    $catalog->shouldReceive('getCatalogCode')->andReturn('sar');
    app()->instance(CurrencyService::class, $catalog);

    expect(app(PaymentCurrencyResolver::class)->forOrder($order))->toBe('SAR');

    $broken = Mockery::mock(CurrencyService::class);
    $broken->shouldReceive('getCatalogCode')->andThrow(new RuntimeException('no catalog'));
    app()->instance(CurrencyService::class, $broken);

    config(['payment.default_currency' => 'KWD']);

    expect(app(PaymentCurrencyResolver::class)->forOrder($order))->toBe('KWD');
});

it('builds a deterministic gateway-only email when the order has none', function () {
    $resolver = app(CustomerContactResolver::class);

    $withEmail = payOrder(['user_email' => 'buyer@example.test']);
    expect($resolver->emailForGateway($withEmail))->toBe('buyer@example.test');

    $user = User::factory()->create(['email' => 'account@example.test']);
    $withUser = payOrder(['user_id' => $user->id, 'user_email' => null]);
    expect($resolver->emailForGateway($withUser))->toBe('account@example.test');

    $bare = payOrder();
    $synthetic = $resolver->emailForGateway($bare);

    expect($synthetic)->toBe('order-'.$bare->id.'@no-email.meem.local')
        // Deterministic: a retry submits the same value.
        ->and($resolver->emailForGateway($bare))->toBe($synthetic)
        // Never persisted onto the order or the user.
        ->and($bare->fresh()->user_email)->toBeNull();
});

it('carries every completion outcome the callers match on', function () {
    expect(PaymentCompletionOutcome::Processed->value)->toBe('processed')
        ->and(PaymentCompletionOutcome::IdempotentReplay->value)->toBe('idempotent_replay')
        ->and(PaymentCompletionOutcome::OrderNotPending->value)->toBe('order_not_pending')
        ->and(PaymentCompletionOutcome::Mismatch->value)->toBe('mismatch')
        ->and(PaymentCompletionOutcome::CouponBlocked->value)->toBe('coupon_blocked')
        ->and(PaymentCompletionOutcome::DuplicateHold->value)->toBe('duplicate_hold')
        ->and(PaymentCompletionOutcome::UnknownOrder->value)->toBe('unknown_order');
});

it('ships the gateway configuration block with no real credentials', function () {
    $gateways = config('payment.gateways');

    expect(array_keys($gateways))->toBe(['myfatoorah', 'stripe', 'paypal', 'tap', 'tabby', 'tamara'])
        ->and($gateways['myfatoorah']['supported_currencies'])->toContain('KWD')
        ->and($gateways['tabby']['supported_currencies'])->toBe(['AED', 'SAR'])
        ->and($gateways['tamara']['supported_currencies'])->toBe(['SAR', 'AED', 'BHD', 'KWD', 'OMR'])
        // Enabled flags default exactly as legacy: only MyFatoorah is on out of the box.
        ->and((bool) $gateways['myfatoorah']['enabled'])->toBeTrue()
        ->and((bool) $gateways['stripe']['enabled'])->toBeFalse()
        ->and((bool) $gateways['paypal']['enabled'])->toBeFalse()
        ->and((bool) $gateways['tap']['enabled'])->toBeFalse()
        ->and((bool) $gateways['tabby']['enabled'])->toBeFalse()
        ->and((bool) $gateways['tamara']['enabled'])->toBeFalse()
        // No credential is committed: every secret key comes from the environment.
        ->and($gateways['myfatoorah']['api_key'])->toBeNull()
        ->and($gateways['stripe']['secret_key'])->toBeNull()
        ->and($gateways['paypal']['client_secret'])->toBeNull()
        ->and($gateways['tap']['secret_key'])->toBeNull()
        ->and($gateways['tabby']['secret_key'])->toBeNull()
        ->and($gateways['tamara']['api_token'])->toBeNull();
});
