<?php

// B8i6b1: the gateway resolution layer — legacy app/DTOs/GatewayResult.php, the four capability
// contracts, app/Services/Payment/PaymentGatewayFactory.php (31 lines), PaymentGatewayRegistry.php (120),
// PaymentCapabilityRegistry.php (140) and GatewaySettingsService.php (382), all read in full at port time.

use App\DTOs\GatewayResult;
use App\Exceptions\UnsupportedGatewayException;
use App\Models\Settings;
use App\Services\Payment\Contracts\PaymentGatewayContract;
use App\Services\Payment\GatewaySettingsService;
use App\Services\Payment\PaymentCapabilityRegistry;
use App\Services\Payment\PaymentGatewayFactory;
use App\Services\Payment\PaymentGatewayRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Order\Models\Order;

uses(RefreshDatabase::class);

class PayFakeGateway implements PaymentGatewayContract
{
    public static bool $configured = true;

    public function __construct(private array $config = []) {}

    public function createInvoice(Order $order, float $amount, string $callbackUrl, string $errorUrl, array $metadata = []): GatewayResult
    {
        return new GatewayResult(true, 'https://pay.example.test/'.$order->id, 'txn-'.$order->id, $amount, 'KWD', 'pending');
    }

    public function verifyPayment(string $gatewayTransactionId): GatewayResult
    {
        return new GatewayResult(true, null, $gatewayTransactionId, null, null, 'paid');
    }

    public function refund(Order $order, float $amount, ?string $reason = null): GatewayResult
    {
        return new GatewayResult(true, null, 'refund-'.$order->id, $amount, 'KWD', 'refunded');
    }

    public function name(): string
    {
        return 'Fake Gateway';
    }

    public function code(): string
    {
        return 'payfake';
    }

    public function isConfigured(): bool
    {
        return self::$configured;
    }

    public function supportsCurrency(string $currencyCode): bool
    {
        return in_array(strtoupper($currencyCode), ['KWD', 'USD'], true);
    }
}

function payFakeConfig(array $overrides = []): void
{
    PayFakeGateway::$configured = true;

    config(['payment.gateways.payfake' => array_merge([
        'class' => PayFakeGateway::class,
        'enabled' => true,
        'methods' => ['online'],
        'supported_currencies' => ['KWD', 'USD'],
    ], $overrides)]);
}

function paySettings(array $options = []): Settings
{
    return Settings::create(['options' => $options]);
}

it('resolves a configured adapter and refuses an unknown code', function () {
    payFakeConfig();

    expect(app(PaymentGatewayRegistry::class)->resolve('payfake'))->toBeInstanceOf(PayFakeGateway::class)
        ->and(app(PaymentGatewayFactory::class)->make('payfake'))->toBeInstanceOf(PayFakeGateway::class);

    expect(fn () => app(PaymentGatewayRegistry::class)->resolve('nope'))
        ->toThrow(UnsupportedGatewayException::class);
});

it('gates new money movement on enabled, configured, method and currency', function () {
    $registry = app(PaymentGatewayRegistry::class);

    payFakeConfig();
    expect($registry->canInitiate('payfake', 'online', 'KWD'))->toBe(['ok' => true, 'reason' => 'ok']);

    payFakeConfig(['enabled' => false]);
    expect($registry->canInitiate('payfake', 'online', 'KWD'))->toBe(['ok' => false, 'reason' => 'disabled']);

    payFakeConfig();
    expect($registry->canInitiate('payfake', 'cash', 'KWD'))->toBe(['ok' => false, 'reason' => 'method_unsupported'])
        ->and($registry->canInitiate('payfake', 'online', 'SAR'))->toBe(['ok' => false, 'reason' => 'currency_unsupported'])
        ->and($registry->canInitiate('missing', 'online', 'KWD'))->toBe(['ok' => false, 'reason' => 'unknown']);

    payFakeConfig();
    PayFakeGateway::$configured = false;
    expect($registry->canInitiate('payfake', 'online', 'KWD'))->toBe(['ok' => false, 'reason' => 'misconfigured']);

    config(['payment.gateways.ghost' => ['class' => 'App\\Services\\Gateway\\GhostGateway', 'enabled' => true, 'methods' => ['online']]]);
    expect($registry->canInitiate('ghost', 'online', 'KWD'))->toBe(['ok' => false, 'reason' => 'unknown']);
});

it('keeps verification working for a gateway disabled mid-payment', function () {
    payFakeConfig(['enabled' => false]);

    $registry = app(PaymentGatewayRegistry::class);

    expect($registry->canVerify('payfake'))->toBeTrue()
        ->and($registry->canInitiate('payfake', 'online', 'KWD')['ok'])->toBeFalse()
        ->and($registry->canVerify('ghost'))->toBeFalse();
});

it('merges settings overrides over config and never exposes secrets', function () {
    payFakeConfig(['api_key' => 'env-key']);
    paySettings(['payment_gateways' => ['payfake' => ['enabled' => false, 'display_name' => 'Fake Pay', 'sort_order' => 3]]]);

    $settings = app(GatewaySettingsService::class);

    expect($settings->knownCodes())->toContain('payfake')
        ->and($settings->isEnabled('payfake'))->toBeFalse()
        ->and($settings->isEnabled('stripe'))->toBeFalse()
        ->and($settings->isEnabled('myfatoorah'))->toBeTrue();

    $row = $settings->adminRow('payfake');
    expect($row['display_name'])->toBe('Fake Pay')
        ->and($row['enabled'])->toBeFalse()
        ->and($row['sort_order'])->toBe(3)
        ->and($row['configured'])->toBeTrue()
        ->and($row)->not->toHaveKey('api_key');

    $public = collect($settings->getPublicView('KWD'))->firstWhere('code', 'payfake');
    expect($public['available'])->toBeFalse()
        ->and($public['supports_catalog_currency'])->toBeTrue()
        ->and($public)->not->toHaveKey('configured');
});

it('persists only the enabled/display_name/sort_order allowlist', function () {
    payFakeConfig(['api_key' => 'env-key']);
    paySettings();

    $settings = app(GatewaySettingsService::class);
    $row = $settings->updateOverride('payfake', [
        'enabled' => false,
        'display_name' => 'Fake Pay',
        'sort_order' => 9,
        'api_key' => 'injected',
        'class' => 'App\\Evil',
        'supported_currencies' => ['XXX'],
    ]);

    expect($row['enabled'])->toBeFalse()
        ->and($row['display_name'])->toBe('Fake Pay')
        ->and($row['sort_order'])->toBe(9);

    $stored = Settings::query()->firstOrFail()->options['payment_gateways']['payfake'];

    // Key order inside the JSON column is storage-dependent, so the allowlist is asserted key by key.
    expect($stored)->toHaveCount(3)
        ->and($stored['enabled'])->toBeFalse()
        ->and($stored['display_name'])->toBe('Fake Pay')
        ->and($stored['sort_order'])->toBe(9)
        ->and($stored)->not->toHaveKey('api_key')
        ->and($settings->definition('payfake')['api_key'])->toBe('env-key')
        ->and($settings->definition('payfake')['supported_currencies'])->toBe(['KWD', 'USD']);

    expect(fn () => $settings->updateOverride('unknown-gateway', ['enabled' => true]))
        ->toThrow(InvalidArgumentException::class);
});

it('resolves the capability registry', function () {
    payFakeConfig();

    expect(app(PaymentCapabilityRegistry::class))->toBeInstanceOf(PaymentCapabilityRegistry::class);
});
