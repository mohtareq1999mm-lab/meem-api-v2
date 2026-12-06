<?php

// B8i6b3: the canonical payment-completion services — legacy app/Services/Payment/PaymentCompletionService.php
// (all 314 lines) and app/Services/Payment/OrderPaidAmountService.php (all 456 lines), plus the
// payment_reconciliation_results table (legacy database/migrations/2026_07_12_000001, all 32 lines), the
// transactions.idempotency_key column (legacy database/migrations/2026_09_25_000001, all 47 lines) and
// App\Exceptions\PaymentMismatchException (all 30 lines).

use App\DTOs\GatewayResult;
use App\Exceptions\CodAmountEvidenceException;
use App\Exceptions\PaymentMismatchException;
use App\Services\Payment\OrderPaidAmountService;
use App\Services\Payment\PaymentCompletionOutcome;
use App\Services\Payment\PaymentCompletionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Currency\Models\Currency;
use Modules\Order\Models\Order;
use Modules\Order\Models\PaymentReconciliationResult;
use Modules\Order\Models\Refund;
use Modules\Order\Models\Transaction;
use Modules\Order\Services\NullOrderTransitionConsequences;
use Modules\Order\Services\OrderTransitionConsequences;

uses(RefreshDatabase::class);

function pcmCurrency(string $code = 'EGP', ?int $decimalPlaces = 2): Currency
{
    return Currency::query()->firstOrCreate(
        ['code' => $code],
        [
            'name' => ['en' => $code, 'ar' => $code],
            'symbol' => $code,
            'decimal_places' => $decimalPlaces,
            'is_active' => true,
        ],
    );
}

function pcmOrder(array $attributes = []): Order
{
    static $n = 0;
    $n++;

    return Order::create(array_merge([
        'user_id' => null,
        'name' => 'Completion Order '.$n,
        'user_phone' => '+2011700'.$n,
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

function pcmTransaction(Order $order, array $attributes = []): Transaction
{
    return Transaction::create(array_merge([
        'order_id' => $order->id,
        'payment_method' => 'myfatoorah',
        'status' => 'pending',
        'amount' => 100,
        'currency' => 'EGP',
    ], $attributes));
}

function pcmResult(array $overrides = []): GatewayResult
{
    $data = array_merge([
        'success' => true,
        'amount' => 100.0,
        'currency' => 'EGP',
        'gatewayTransactionId' => null,
        'rawResponse' => ['status' => 'PAID'],
        'errorMessage' => null,
    ], $overrides);

    return new GatewayResult(
        success: $data['success'],
        gatewayTransactionId: $data['gatewayTransactionId'],
        amount: $data['amount'],
        currency: $data['currency'],
        rawResponse: $data['rawResponse'],
        errorMessage: $data['errorMessage'],
    );
}

function pcmService(): PaymentCompletionService
{
    return app(PaymentCompletionService::class);
}

function pcmAmounts(): OrderPaidAmountService
{
    return app(OrderPaidAmountService::class);
}

beforeEach(function () {
    // The transition executor's domain consequences belong to their own tickets; this ticket only asserts
    // the completion contract, so the no-op implementation is bound explicitly.
    app()->instance(OrderTransitionConsequences::class, new NullOrderTransitionConsequences);
    pcmCurrency();
});

it('completes a pending order exactly once from a verified provider result', function () {
    $order = pcmOrder();
    $txn = pcmTransaction($order);

    $outcome = pcmService()->completeLocked($txn, $order, pcmResult());

    expect($outcome)->toBe(PaymentCompletionOutcome::Processed);

    $txn->refresh();
    $order->refresh();

    expect($txn->status)->toBe('paid')
        ->and($txn->idempotency_key)->not->toBeNull()
        ->and($txn->paid_at)->not->toBeNull()
        ->and($txn->gateway_response)->toBe(['status' => 'PAID'])
        ->and($order->status)->toBe('completed')
        ->and($order->payment_status)->toBe(Order::PAYMENT_STATUS_SUCCESS)
        ->and($order->paid_at)->not->toBeNull();
});

it('keeps the callback type marker in the merged gateway response', function () {
    $order = pcmOrder();
    $txn = pcmTransaction($order, ['gateway_response' => ['_callback_type' => 'success', 'old' => 1]]);

    pcmService()->completeLocked($txn, $order, pcmResult(['rawResponse' => ['status' => 'PAID']]));

    expect($txn->fresh()->gateway_response)->toBe(['status' => 'PAID', '_callback_type' => 'success']);
});

it('sanitizes and truncates the provider error message stored on the paid row', function () {
    $order = pcmOrder();
    $txn = pcmTransaction($order);
    $message = '<b>'.str_repeat('x', 600).'</b>';

    pcmService()->completeLocked($txn, $order, pcmResult(['errorMessage' => $message]));

    $stored = (string) $txn->fresh()->error_message;

    expect($stored)->not->toContain('<b>')
        ->and(mb_strlen($stored))->toBeLessThanOrEqual(500);
});

it('returns the idempotent replay outcome without touching a token-bearing transaction', function () {
    $order = pcmOrder();
    $txn = pcmTransaction($order, ['idempotency_key' => 'already-processed']);

    $outcome = pcmService()->completeLocked($txn, $order, pcmResult());

    expect($outcome)->toBe(PaymentCompletionOutcome::IdempotentReplay)
        ->and($txn->fresh()->status)->toBe('pending')
        ->and($txn->fresh()->idempotency_key)->toBe('already-processed')
        ->and($order->fresh()->status)->toBe('pending');
});

it('returns unknown order but still stamps the idempotency token', function () {
    $order = pcmOrder();
    $txn = pcmTransaction($order);

    $outcome = pcmService()->completeLocked($txn, null, pcmResult());

    expect($outcome)->toBe(PaymentCompletionOutcome::UnknownOrder)
        ->and($txn->fresh()->idempotency_key)->not->toBeNull()
        ->and($txn->fresh()->status)->toBe('pending');
});

it('returns order-not-pending for a non-pending order without a duplicate payment', function () {
    $order = pcmOrder(['status' => 'processing']);
    $txn = pcmTransaction($order);

    $outcome = pcmService()->completeLocked($txn, $order, pcmResult());

    expect($outcome)->toBe(PaymentCompletionOutcome::OrderNotPending)
        ->and($txn->fresh()->idempotency_key)->not->toBeNull()
        ->and($txn->fresh()->status)->toBe('pending');
});

it('holds a duplicate payment for reconciliation instead of completing twice', function () {
    $order = pcmOrder(['status' => 'completed']);
    pcmTransaction($order, ['status' => 'paid', 'gateway_transaction_id' => 'prov-first', 'amount' => 100]);
    $duplicate = pcmTransaction($order, ['gateway_transaction_id' => 'prov-second']);

    $outcome = pcmService()->completeLocked($duplicate, $order, pcmResult([
        'gatewayTransactionId' => 'prov-second',
    ]));

    expect($outcome)->toBe(PaymentCompletionOutcome::DuplicateHold)
        ->and($duplicate->fresh()->status)->toBe('pending');

    $held = PaymentReconciliationResult::query()->firstOrFail();

    expect($held->transaction_id)->toBe($duplicate->id)
        ->and($held->order_id)->toBe($order->id)
        ->and($held->gateway)->toBe('myfatoorah')
        ->and($held->mismatch_type)->toBe('duplicate_payment')
        ->and($held->expected_value)->toContain('prov-first')
        ->and($held->actual_value)->toContain('prov-second')
        ->and($held->resolved_at)->toBeNull()
        ->and(PaymentReconciliationResult::query()->unresolved()->count())->toBe(1)
        ->and(PaymentReconciliationResult::query()->byType('duplicate_payment')->count())->toBe(1);
});

it('blocks completion when the provider amount differs', function () {
    $order = pcmOrder();
    $txn = pcmTransaction($order);

    try {
        pcmService()->completeLocked($txn, $order, pcmResult(['amount' => 99.5]));
        $this->fail('expected a PaymentMismatchException');
    } catch (PaymentMismatchException $e) {
        expect($e->reason)->toBe(PaymentMismatchException::REASON_AMOUNT)
            ->and($e->context['expected_cents'])->toBe(100000)
            ->and($e->context['received_cents'])->toBe(99500);
    }

    expect($order->fresh()->status)->toBe('pending')
        ->and($txn->fresh()->status)->toBe('pending');
});

it('blocks completion when the provider amount is missing', function () {
    $order = pcmOrder();
    $txn = pcmTransaction($order);

    expect(fn () => pcmService()->completeLocked($txn, $order, pcmResult(['amount' => null])))
        ->toThrow(PaymentMismatchException::class, 'Payment mismatch: amount_missing');
});

it('blocks completion when the provider currency is missing or differs', function () {
    $order = pcmOrder();
    $missing = pcmTransaction($order);

    expect(fn () => pcmService()->completeLocked($missing, $order, pcmResult(['currency' => null])))
        ->toThrow(PaymentMismatchException::class, 'Payment mismatch: currency_missing');

    $differing = pcmTransaction($order);

    expect(fn () => pcmService()->completeLocked($differing, $order, pcmResult(['currency' => 'USD'])))
        ->toThrow(PaymentMismatchException::class, 'Payment mismatch: currency_mismatch');
});

it('blocks completion when the verified provider reference belongs to another transaction', function () {
    $order = pcmOrder();
    $txn = pcmTransaction($order, ['gateway_transaction_id' => 'prov-mine']);

    try {
        pcmService()->completeLocked($txn, $order, pcmResult(['gatewayTransactionId' => 'prov-someone-else']));
        $this->fail('expected a PaymentMismatchException');
    } catch (PaymentMismatchException $e) {
        expect($e->reason)->toBe(PaymentMismatchException::REASON_PROVIDER_REF)
            ->and($e->context['verified_ref'])->toBe('prov-someone-else');
    }

    // A reference the row actually carries is accepted (invoice_id is the provider slot too).
    $invoiceRef = pcmTransaction($order, ['invoice_id' => 'inv-77']);

    expect(pcmService()->completeLocked($invoiceRef, $order, pcmResult(['gatewayTransactionId' => 'inv-77'])))
        ->toBe(PaymentCompletionOutcome::Processed);
});

it('honours the explicit test-gateway bypass for amount and currency divergence', function () {
    $order = pcmOrder();
    $txn = pcmTransaction($order);

    $outcome = pcmService()->completeLocked(
        $txn,
        $order,
        pcmResult(['amount' => 1.0, 'currency' => 'USD']),
        ['test_bypass' => true],
    );

    expect($outcome)->toBe(PaymentCompletionOutcome::Processed)
        ->and($order->fresh()->status)->toBe('completed');
});

it('snapshots zero for methods that are not cash on delivery', function () {
    $order = pcmOrder(['payment_method' => 'online', 'total_price' => 250]);

    $snapshot = pcmAmounts()->forOrder($order);

    expect($snapshot->orderId)->toBe($order->id)
        ->and($snapshot->currencyCode)->toBe('EGP')
        ->and($snapshot->decimalPlaces)->toBe(2)
        ->and($snapshot->orderTotalMinor)->toBe(0)
        ->and($snapshot->capturedMinor)->toBe(0)
        ->and($snapshot->refundedMinor)->toBe(0)
        ->and($snapshot->collectibleMinor)->toBe(0);
});

it('computes the collectible amount from the order total, latest capture and approved refunds', function () {
    $order = pcmOrder(['payment_method' => 'cod', 'total_price' => 250.75]);
    pcmTransaction($order, ['status' => 'paid', 'amount' => 100.5, 'gateway_transaction_id' => 'prov-cod']);

    $beforeRefund = pcmAmounts()->forOrder($order->id);

    expect($beforeRefund->orderTotalMinor)->toBe(25075)
        ->and($beforeRefund->capturedMinor)->toBe(10050)
        ->and($beforeRefund->refundedMinor)->toBe(0)
        ->and($beforeRefund->collectibleMinor)->toBe(15025);

    Refund::create([
        'order_id' => $order->id,
        'amount' => 10.25,
        'currency' => 'EGP',
        'title' => 'Damaged item',
        'status' => Refund::STATUS_APPROVED,
    ]);

    // A pending refund is not money.
    Refund::create([
        'order_id' => $order->id,
        'amount' => 50,
        'currency' => 'EGP',
        'title' => 'Still pending',
        'status' => Refund::STATUS_PENDING,
    ]);

    $afterRefund = pcmAmounts()->forOrder($order);

    expect($afterRefund->refundedMinor)->toBe(1025)
        ->and($afterRefund->collectibleMinor)->toBe(16050);
});

it('fails closed when approved refunds exceed the captured amount', function () {
    $order = pcmOrder(['payment_method' => 'cod']);
    pcmTransaction($order, ['status' => 'paid', 'amount' => 100, 'gateway_transaction_id' => 'prov-x']);
    Refund::create([
        'order_id' => $order->id,
        'amount' => 120,
        'currency' => 'EGP',
        'title' => 'Over refund',
        'status' => Refund::STATUS_APPROVED,
    ]);

    expect(fn () => pcmAmounts()->forOrder($order))
        ->toThrow(CodAmountEvidenceException::class, __('cod_amount.inconsistent_evidence'));
});

it('fails closed on mixed-currency payment evidence', function () {
    $order = pcmOrder(['payment_method' => 'cod']);
    pcmTransaction($order, ['status' => 'paid', 'amount' => 100, 'currency' => 'USD', 'gateway_transaction_id' => 'prov-mc']);

    expect(fn () => pcmAmounts()->forOrder($order))
        ->toThrow(CodAmountEvidenceException::class, __('cod_amount.mixed_currency'));
});

it('fails closed when a paid order claims money without capture evidence', function () {
    $order = pcmOrder(['payment_method' => 'cod', 'payment_status' => Order::PAYMENT_STATUS_SUCCESS]);

    expect(fn () => pcmAmounts()->forOrder($order))
        ->toThrow(CodAmountEvidenceException::class, __('cod_amount.missing_paid_evidence'));
});

it('fails closed on missing or unusable currency precision metadata', function () {
    $order = pcmOrder(['payment_method' => 'cod', 'currency_code' => 'KWD']);

    expect(fn () => pcmAmounts()->forOrder($order))
        ->toThrow(CodAmountEvidenceException::class, __('cod_amount.missing_precision'));

    pcmCurrency('KWD', 9);

    expect(fn () => pcmAmounts()->forOrder($order))
        ->toThrow(CodAmountEvidenceException::class, __('cod_amount.invalid_precision'));
});

it('fails closed when the order currency is missing or the order cannot be resolved', function () {
    $order = pcmOrder(['payment_method' => 'cod', 'currency_code' => null]);

    expect(fn () => pcmAmounts()->forOrder($order))
        ->toThrow(CodAmountEvidenceException::class, __('cod_amount.missing_currency'));

    expect(fn () => pcmAmounts()->forOrder(0))
        ->toThrow(CodAmountEvidenceException::class, __('cod_amount.missing_order'));

    expect(fn () => pcmAmounts()->forOrder(999999))
        ->toThrow(CodAmountEvidenceException::class, __('cod_amount.missing_order'));
});

it('fails closed on an amount that cannot be read without guessing precision', function () {
    $order = pcmOrder(['payment_method' => 'cod']);
    // transactions.amount is DECIMAL(10,2) (MySQL rounds a third decimal), so the unreadable amount is
    // carried by the JSON refund ledger, which stores it untouched.
    pcmTransaction($order, [
        'status' => 'paid',
        'amount' => 100,
        'gateway_transaction_id' => 'prov-prec',
        'gateway_response' => ['_refunds' => [['id' => 1, 'amount' => 15.123, 'currency' => 'EGP']]],
    ]);

    expect(fn () => pcmAmounts()->forOrder($order))
        ->toThrow(CodAmountEvidenceException::class, __('cod_amount.invalid_amount'));
});

it('counts a duplicated capture identity once and fails on conflicting duplicates', function () {
    $order = pcmOrder(['payment_method' => 'cod']);
    pcmTransaction($order, ['status' => 'paid', 'amount' => 40, 'gateway_transaction_id' => 'prov-dup']);
    pcmTransaction($order, ['status' => 'paid', 'amount' => 40, 'gateway_transaction_id' => 'prov-dup']);

    expect(pcmAmounts()->forOrder($order)->capturedMinor)->toBe(4000);

    pcmTransaction($order, ['status' => 'paid', 'amount' => 41, 'gateway_transaction_id' => 'prov-dup']);

    expect(fn () => pcmAmounts()->forOrder($order))
        ->toThrow(CodAmountEvidenceException::class, __('cod_amount.inconsistent_evidence'));
});

it('fails closed when more than one capture row carries no stable identity', function () {
    $order = pcmOrder(['payment_method' => 'cod']);
    pcmTransaction($order, ['status' => 'paid', 'amount' => 40]);
    pcmTransaction($order, ['status' => 'paid', 'amount' => 40]);

    expect(fn () => pcmAmounts()->forOrder($order))
        ->toThrow(CodAmountEvidenceException::class, __('cod_amount.inconsistent_evidence'));
});

it('falls back to the legacy provider refund ledger only when the canonical ledger is empty', function () {
    $order = pcmOrder(['payment_method' => 'cod']);
    pcmTransaction($order, [
        'status' => 'paid',
        'amount' => 100,
        'gateway_transaction_id' => 'prov-ledger',
        'gateway_response' => ['_refunds' => [
            ['id' => 1, 'amount' => 15, 'currency' => 'EGP'],
            ['id' => 1, 'amount' => 15, 'currency' => 'EGP'],
        ]],
    ]);

    $snapshot = pcmAmounts()->forOrder($order);

    expect($snapshot->refundedMinor)->toBe(1500)
        ->and($snapshot->collectibleMinor)->toBe(1500);

    // A canonical approved refund takes over entirely: the legacy ledger is not added on top.
    Refund::create([
        'order_id' => $order->id,
        'amount' => 5,
        'currency' => 'EGP',
        'title' => 'Canonical refund',
        'status' => Refund::STATUS_APPROVED,
    ]);

    expect(pcmAmounts()->forOrder($order)->refundedMinor)->toBe(500);
});

it('fails closed on legacy refund entries without identity or with conflicting duplicates', function () {
    $order = pcmOrder(['payment_method' => 'cod']);
    pcmTransaction($order, [
        'status' => 'paid',
        'amount' => 100,
        'gateway_transaction_id' => 'prov-ledger-2',
        'gateway_response' => ['_refunds' => [['amount' => 15, 'currency' => 'EGP']]],
    ]);

    expect(fn () => pcmAmounts()->forOrder($order))
        ->toThrow(CodAmountEvidenceException::class, __('cod_amount.inconsistent_evidence'));

    $conflicting = pcmOrder(['payment_method' => 'cod']);
    pcmTransaction($conflicting, [
        'status' => 'paid',
        'amount' => 100,
        'gateway_transaction_id' => 'prov-ledger-3',
        'gateway_response' => ['_refunds' => [
            ['provider_ref' => 'r-1', 'amount' => 15, 'currency' => 'EGP'],
            ['provider_ref' => 'r-1', 'amount' => 20, 'currency' => 'EGP'],
        ]],
    ]);

    expect(fn () => pcmAmounts()->forOrder($conflicting))
        ->toThrow(CodAmountEvidenceException::class, __('cod_amount.inconsistent_evidence'));
});

it('ignores captures whose recorded capture state did not succeed', function () {
    $order = pcmOrder(['payment_method' => 'cod']);
    pcmTransaction($order, [
        'status' => 'paid',
        'amount' => 100,
        'gateway_transaction_id' => 'prov-failed-capture',
        'capture_state' => 'failed',
    ]);

    expect(pcmAmounts()->forOrder($order)->capturedMinor)->toBe(0);
});
