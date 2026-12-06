<?php

// B8i6c1: legacy app/Services/Gateway/MyFatoorahGateway.php (all 353 lines) and
// app/Services/General/MyfatoraService.php (all 80 lines). No real keys, no real calls: Http is faked.

use App\Services\Gateway\MyFatoorahGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Modules\Order\Models\Order;
use Modules\Order\Models\Transaction;

uses(RefreshDatabase::class);

function payMfOrder(array $attributes = []): Order
{
    static $n = 0;
    $n++;

    return Order::create(array_merge([
        'name' => 'MF Order '.$n,
        'user_phone' => '+2010123456'.$n,
        'status' => 'pending',
        'payment_status' => 'payment-pending',
        'fulfillment_status' => 'unfulfilled',
        'price' => 100,
        'total_price' => 100,
        'shipping_price' => 0,
        'currency_code' => 'EGP',
        'payment_method' => 'online',
        'payment_gateway' => 'myfatoorah',
        'fulfillment_type' => 'delivery',
        'shipping_method' => 'SCHEDULED',
    ], $attributes));
}

/** Http::fake stubs are first-match-wins within a test, so each new answer starts from a fresh factory. */
function payMfFake(array|string $body, int $status = 200): void
{
    Http::swap(new Factory);
    Http::fake(['mf.test/*' => Http::response($body, $status)]);
}

function payMfGateway(): MyFatoorahGateway
{
    config(['services.myfatoorah.api_key' => 'test-key', 'services.myfatoorah.base_url' => 'https://mf.test/v2/']);

    return app(MyFatoorahGateway::class);
}

it('creates an invoice, sends a normalized mobile and strips PII from the stored response', function () {
    Http::fake(['mf.test/*' => Http::response(['IsSuccess' => true, 'Data' => [
        'InvoiceId' => 555, 'InvoiceURL' => 'https://pay.test/i/555', 'CustomerEmail' => 'pii@x.test', 'CustomerName' => 'Secret',
    ]])]);

    $result = payMfGateway()->createInvoice(payMfOrder(['user_phone' => '+20 101-234-5678']), 100.0, 'https://cb', 'https://err');

    expect($result->success)->toBeTrue()
        ->and($result->redirectUrl)->toBe('https://pay.test/i/555')
        ->and($result->gatewayTransactionId)->toBe('555')
        ->and($result->currency)->toBe('EGP')
        ->and($result->status)->toBe('pending')
        ->and($result->rawResponse)->toBe(['Data' => ['InvoiceId' => 555, 'InvoiceURL' => 'https://pay.test/i/555']]);

    Http::assertSent(fn ($request) => $request->url() === 'https://mf.test/v2/SendPayment'
        && $request->hasHeader('authorization', 'Bearer test-key')
        && $request['CustomerMobile'] === '1012345678'
        && $request['MobileCountryCode'] === '+20'
        && $request['CallBackUrl'] === 'https://cb'
        && $request['ErrorUrl'] === 'https://err'
        && $request['DisplayCurrencyIso'] === 'EGP');
});

it('refuses an unsupported currency before any provider call', function () {
    Http::fake();

    $result = payMfGateway()->createInvoice(payMfOrder(['currency_code' => 'USD']), 100.0, 'https://cb', 'https://err');

    expect($result->success)->toBeFalse()
        ->and($result->errorMessage)->toBe(__('message.ERROR.PAYMENT_CURRENCY_UNSUPPORTED', ['currency' => 'USD']));

    Http::assertNothingSent();
});

it('fails closed when the provider answers with an error, a failure flag or no invoice link', function () {
    payMfFake('boom', 500);
    $failed = payMfGateway()->createInvoice(payMfOrder(), 100.0, 'c', 'e');
    expect($failed->success)->toBeFalse()->and($failed->errorMessage)->toBe('No response from payment gateway');

    payMfFake(['IsSuccess' => false, 'Message' => 'x']);
    $flag = payMfGateway()->createInvoice(payMfOrder(), 100.0, 'c', 'e');
    expect($flag->errorMessage)->toBe('No response from payment gateway');

    payMfFake(['IsSuccess' => true, 'Data' => ['InvoiceError' => 'bad mobile']]);
    $noLink = payMfGateway()->createInvoice(payMfOrder(), 100.0, 'c', 'e');
    expect($noLink->success)->toBeFalse()
        ->and($noLink->errorMessage)->toBe('bad mobile')
        ->and($noLink->rawResponse)->toBe(['Data' => []]);
});

it('verifies a paid invoice and reports amount and currency', function () {
    Http::fake(['mf.test/*' => Http::response(['IsSuccess' => true, 'Data' => [
        'InvoiceStatus' => 'Paid', 'InvoiceId' => 555, 'InvoiceValue' => 100, 'DisplayCurrencyIso' => 'EGP',
    ]])]);

    $result = payMfGateway()->verifyPayment('pay-1');

    expect($result->success)->toBeTrue()
        ->and($result->status)->toBe('paid')
        ->and($result->gatewayTransactionId)->toBe('555')
        ->and($result->amount)->toBe(100.0)
        ->and($result->currency)->toBe('EGP');

    Http::assertSent(fn ($r) => $r->url() === 'https://mf.test/v2/GetPaymentStatus' && $r['Key'] === 'pay-1' && $r['KeyType'] === 'PaymentId');
});

it('treats an unpaid or unreadable verification as failed', function () {
    payMfFake(['IsSuccess' => true, 'Data' => ['InvoiceStatus' => 'Pending', 'InvoiceId' => 1]]);
    $unpaid = payMfGateway()->verifyPayment('p');
    expect($unpaid->success)->toBeFalse()->and($unpaid->status)->toBe('failed')->and($unpaid->errorMessage)->toBe('Payment not completed');

    payMfFake(['IsSuccess' => true, 'Data' => []]);
    expect(payMfGateway()->verifyPayment('p')->errorMessage)->toBe('Invalid gateway response');
});

it('probes read-only: paid is paid, every other answer is open, transport failure is inconclusive', function () {
    payMfFake(['IsSuccess' => true, 'Data' => ['InvoiceStatus' => 'Paid', 'InvoiceId' => 9, 'InvoiceValue' => 5]]);
    $paid = payMfGateway()->probePaymentStatus('p');
    expect($paid->success)->toBeTrue()->and($paid->status)->toBe('paid')->and($paid->rawResponse['_probe_provider_status'])->toBe('Paid');

    payMfFake(['IsSuccess' => true, 'Data' => ['InvoiceStatus' => 'Failed', 'InvoiceId' => 9]]);
    $open = payMfGateway()->probePaymentStatus('p');
    expect($open->success)->toBeTrue()->and($open->status)->toBe('pending');

    payMfFake('x', 502);
    $down = payMfGateway()->probePaymentStatus('p');
    expect($down->success)->toBeFalse()->and($down->status)->toBe('pending')->and($down->gatewayTransactionId)->toBe('p');
});

it('refunds only on a positive provider confirmation', function () {
    $order = payMfOrder();
    Transaction::create(['order_id' => $order->id, 'payment_method' => 'myfatoorah', 'status' => 'paid', 'amount' => 100, 'currency' => 'EGP', 'gateway_transaction_id' => 'pay-77']);

    payMfFake(['IsSuccess' => true, 'Data' => ['RefundId' => 31, 'RefundStatus' => 'Refunded']]);
    $ok = payMfGateway()->refund($order, 40.0, 'damaged');
    expect($ok->success)->toBeTrue()->and($ok->gatewayTransactionId)->toBe('31')->and($ok->amount)->toBe(40.0)->and($ok->status)->toBe('Refunded');

    Http::assertSent(fn ($r) => $r->url() === 'https://mf.test/v2/MakeRefund' && $r['Key'] === 'pay-77' && $r['Amount'] === 40.0 && $r['Comment'] === 'damaged');

    foreach (['RefundPending', 'RefundFailed', 'Done', ''] as $status) {
        payMfFake(['IsSuccess' => true, 'Message' => 'nope', 'Data' => ['RefundStatus' => $status]]);
        $bad = payMfGateway()->refund($order, 10.0);
        expect($bad->success)->toBeFalse()->and($bad->errorMessage)->toBe('nope');
    }
});

it('refuses to refund an order that has no provider transaction', function () {
    Http::fake();

    $result = payMfGateway()->refund(payMfOrder(), 10.0);

    expect($result->success)->toBeFalse()->and($result->errorMessage)->toBe('No paid transaction found for this order');
    Http::assertNothingSent();
});

it('reports identity, configuration and currency support from config', function () {
    $gateway = payMfGateway();

    expect($gateway->name())->toBe('myfatoorah')->and($gateway->code())->toBe('myfatoorah')
        ->and($gateway->supportsCurrency('egp'))->toBeTrue()->and($gateway->supportsCurrency('USD'))->toBeFalse();

    config(['payment.gateways.myfatoorah.api_key' => null]);
    expect($gateway->isConfigured())->toBeFalse();

    config(['payment.gateways.myfatoorah.api_key' => 'k']);
    expect($gateway->isConfigured())->toBeTrue();
});
