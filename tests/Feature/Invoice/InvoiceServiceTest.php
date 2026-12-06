<?php

// B8f2: InvoiceService (generate / verify / correct / cancel) and the snapshot validator set.
// Legacy app/Services/Invoice/InvoiceService.php, the six validators and their exceptions.

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Invoice\Exceptions\FinancialInvariantException;
use Modules\Invoice\Models\Invoice;
use Modules\Invoice\Models\InvoiceTimeline;
use Modules\Invoice\Services\InvoiceService;
use Modules\Order\Models\Order;
use Modules\Order\Models\Transaction;

uses(RefreshDatabase::class);

function invsOrder(array $attributes = []): Order
{
    static $seq = 0;
    $seq++;

    return Order::create(array_merge([
        'name' => 'Invoice Service Owner '.$seq,
        'user_phone' => '+2011700000'.$seq,
        'user_email' => 'invs'.$seq.'@example.test',
        'price' => 250,
        'total_price' => 275,
        'shipping_price' => 25,
        'payment_method' => 'cod',
        'status' => 'pending',
    ], $attributes));
}

function invsService(): InvoiceService
{
    return app(InvoiceService::class);
}

it('generates one invoice per order with a hashed snapshot', function () {
    $order = invsOrder();
    Transaction::create([
        'order_id' => $order->id,
        'payment_method' => 'cod',
        'status' => 'paid',
        'amount' => 275,
        'currency' => 'EGP',
        'paid_at' => now(),
    ]);

    $invoice = invsService()->generateFromOrder($order->fresh('orderItems', 'transactions'));

    expect($invoice)->not->toBeNull()
        ->and($invoice->status)->toBe('generated')
        ->and($invoice->invoice_number)->toStartWith('INV-'.now()->year.'-')
        ->and((float) $invoice->subtotal)->toBe(250.0)
        ->and((float) $invoice->shipping_price)->toBe(25.0)
        ->and((float) $invoice->total)->toBe(275.0)
        ->and((float) $invoice->amount_paid)->toBe(275.0)
        ->and($invoice->currency)->toBe('EGP')
        ->and($invoice->snapshot_hash)->toHaveLength(64)
        ->and($invoice->verification_hash)->toHaveLength(64)
        ->and($invoice->data['snapshot_version'])->toBe('2.1.0')
        ->and($invoice->transaction_id)->not->toBeNull();

    expect(InvoiceTimeline::query()->where('invoice_id', $invoice->id)->where('event', 'generated')->count())->toBe(1);

    // Idempotent: the same order never gets a second invoice.
    $again = invsService()->generateFromOrder($order->fresh('orderItems', 'transactions'));

    expect($again->id)->toBe($invoice->id)
        ->and(Invoice::query()->where('order_id', $order->id)->count())->toBe(1);
});

it('refuses to generate when the pricing does not add up', function () {
    $order = invsOrder(['total_price' => 500]);

    expect(fn () => invsService()->generateFromOrder($order->fresh('orderItems', 'transactions')))
        ->toThrow(FinancialInvariantException::class);

    expect(Invoice::query()->count())->toBe(0);
});

it('verifies an authentic invoice and flags a tampered one', function () {
    $order = invsOrder();
    $invoice = invsService()->generateFromOrder($order->fresh('orderItems', 'transactions'));

    $verified = invsService()->verifyInvoice($invoice->uuid);

    expect($verified['authentic'])->toBeTrue()
        ->and($verified['tampered'])->toBeFalse()
        ->and($verified['invoice']->id)->toBe($invoice->id);

    Invoice::query()->whereKey($invoice->id)->update(['verification_hash' => str_repeat('0', 64)]);

    $tampered = invsService()->verifyInvoice($invoice->uuid);

    expect($tampered['authentic'])->toBeFalse()
        ->and($tampered['tampered'])->toBeTrue()
        ->and($tampered['invoice'])->toBeNull();

    expect(invsService()->verifyInvoice('00000000-0000-0000-0000-000000000000'))->toBeNull();
});

it('corrects an invoice into a linked correction row', function () {
    $order = invsOrder();
    $original = invsService()->generateFromOrder($order->fresh('orderItems', 'transactions'));

    $correction = invsService()->correctInvoice($original->id, ['total' => 260], 'price typo', 7);

    expect($correction->is_correction)->toBeTrue()
        ->and($correction->correction_to_id)->toBe($original->id)
        ->and((float) $correction->total)->toBe(260.0)
        ->and($correction->correction_reason)->toBe('price typo')
        ->and($correction->generated_by)->toBe('admin:7')
        ->and($correction->data['audit']['correction_reason'])->toBe('price typo')
        ->and($original->fresh()->status)->toBe('corrected')
        ->and(InvoiceTimeline::query()->where('invoice_id', $original->id)->where('event', 'corrected')->count())->toBe(1)
        ->and(InvoiceTimeline::query()->where('invoice_id', $correction->id)->where('event', 'generated')->count())->toBe(1);
});

it('cancels an invoice once and refuses a second cancellation', function () {
    $order = invsOrder();
    $invoice = invsService()->generateFromOrder($order->fresh('orderItems', 'transactions'));

    $cancelled = invsService()->cancelInvoice($invoice->id, 'duplicate charge');

    expect($cancelled->status)->toBe('cancelled')
        ->and($cancelled->cancellation_reason)->toBe('duplicate charge')
        ->and($cancelled->cancelled_at)->not->toBeNull()
        ->and(InvoiceTimeline::query()->where('invoice_id', $invoice->id)->where('event', 'cancelled')->count())->toBe(1);

    expect(fn () => invsService()->cancelInvoice($invoice->id, 'again'))
        ->toThrow(RuntimeException::class);
});
