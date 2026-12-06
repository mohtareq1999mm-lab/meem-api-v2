<?php

// B8f1: invoice foundation — schema, models, numbering, snapshot integrity and the snapshot builder
// (legacy app/Models/Invoice.php, app/Models/InvoiceSequence.php, app/Models/InvoiceTimeline.php,
// app/Enums/InvoiceStatus.php, app/Services/Invoice/{InvoiceNumberService, InvoiceTimelineService,
// SnapshotIntegrityService, InvoiceSnapshotService}.php).

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Invoice\Enums\InvoiceStatus;
use Modules\Invoice\Models\Invoice;
use Modules\Invoice\Models\InvoiceSequence;
use Modules\Invoice\Models\InvoiceTimeline;
use Modules\Invoice\Services\InvoiceNumberService;
use Modules\Invoice\Services\InvoiceSnapshotService;
use Modules\Invoice\Services\InvoiceTimelineService;
use Modules\Invoice\Services\SnapshotIntegrityService;
use Modules\Order\Models\Order;
use Modules\Order\Models\OrderProduct;

uses(RefreshDatabase::class);

function invfOrder(array $attributes = []): Order
{
    static $seq = 0;
    $seq++;

    return Order::create(array_merge([
        'name' => 'Invoice Owner '.$seq,
        'user_phone' => '+2011600000'.$seq,
        'user_email' => 'invf'.$seq.'@example.test',
        'price' => 250,
        'total_price' => 275,
        'shipping_price' => 25,
        'status' => 'pending',
    ], $attributes));
}

/**
 * @param  array<string, mixed>  $attributes
 */
function invfInvoice(Order $order, array $attributes = []): Invoice
{
    static $seq = 0;
    $seq++;

    return Invoice::create(array_merge([
        'order_id' => $order->id,
        'invoice_number' => 'INV-2026-'.str_pad((string) $seq, 6, '0', STR_PAD_LEFT),
        'invoice_series' => 'INV',
        'sequence_number' => $seq,
        'sequence_year' => 2026,
        'subtotal' => 250,
        'shipping_price' => 25,
        'total' => 275,
        'amount_paid' => 275,
        'currency' => 'EGP',
        'status' => 'generated',
        'data' => ['snapshot_version' => '2.1.0'],
        'generated_at' => now(),
        'generated_by' => 'system',
    ], $attributes));
}

it('numbers invoices sequentially per series and year', function () {
    $service = app(InvoiceNumberService::class);
    $year = (int) now()->year;

    $first = $service->generateNext();
    $second = $service->generateNext();
    $other = $service->generateNext('CRN');

    expect($first)->toBe(['number' => "INV-{$year}-000001", 'series' => 'INV', 'sequence' => 1, 'year' => $year])
        ->and($second['number'])->toBe("INV-{$year}-000002")
        ->and($second['sequence'])->toBe(2)
        ->and($other['number'])->toBe("CRN-{$year}-000001")
        ->and((int) InvoiceSequence::query()->where('series', 'INV')->value('last_sequence'))->toBe(2);
});

it('hashes snapshots independently of key order', function () {
    $integrity = app(SnapshotIntegrityService::class);

    $a = ['b' => 1, 'a' => ['y' => 2, 'x' => 3]];
    $b = ['a' => ['x' => 3, 'y' => 2], 'b' => 1];

    $hash = $integrity->computeHash($a);

    expect($hash)->toBe($integrity->computeHash($b))
        ->and($hash)->toHaveLength(64)
        ->and($integrity->verify($a, $hash))->toBeTrue()
        ->and($integrity->verify(['b' => 2, 'a' => ['y' => 2, 'x' => 3]], $hash))->toBeFalse();
});

it('builds a full snapshot from the order and its items', function () {
    $order = invfOrder([
        'address' => ['street' => '1 Nile St', 'city' => 'Giza', 'zip' => '12511'],
        'notes' => 'leave at door',
        'payment_method' => 'cod',
    ]);

    OrderProduct::create([
        'order_id' => $order->id,
        'product_id' => null,
        'product_name' => 'Kettle',
        'product_sku' => 'KTL-1',
        'product_quantity' => 2,
        'product_price' => 125,
        'product_total_price' => 250,
        'is_gift' => false,
    ]);

    $snapshot = app(InvoiceSnapshotService::class)->buildFullSnapshot($order->fresh('orderItems'));

    expect($snapshot['snapshot_version'])->toBe('2.1.0')
        ->and($snapshot['snapshot_schema'])->toBe(3)
        ->and($snapshot['order']['id'])->toBe($order->id)
        ->and($snapshot['customer']['name'])->toBe($order->name)
        ->and($snapshot['billing_address']['city'])->toBe('Giza')
        ->and($snapshot['items'])->toHaveCount(1)
        ->and($snapshot['items'][0]['product_name'])->toBe('Kettle')
        ->and($snapshot['items'][0]['quantity'])->toBe(2)
        ->and($snapshot['items'][0]['unit_price'])->toBe(125.0)
        ->and($snapshot['items'][0]['total_price'])->toBe(250.0)
        ->and($snapshot['pricing_breakdown']['subtotal'])->toBe(250.0)
        ->and($snapshot['pricing_breakdown']['total'])->toBe(275.0)
        ->and($snapshot['pricing_breakdown']['currency'])->toBe('EGP')
        ->and($snapshot['payment']['method'])->toBe('cod')
        ->and($snapshot['notes'])->toBe('leave at door')
        ->and($snapshot['taxes'])->toBe([]);
});

it('assigns a uuid and refuses an illegal status transition', function () {
    $order = invfOrder();
    $invoice = invfInvoice($order);

    expect($invoice->uuid)->not->toBeNull()
        ->and($invoice->getRouteKeyName())->toBe('uuid');

    $invoice->status = InvoiceStatus::ARCHIVED->value;

    expect(fn () => $invoice->save())->toThrow(RuntimeException::class);

    $invoice->status = InvoiceStatus::READY->value;
    $invoice->save();

    expect($invoice->fresh()->status)->toBe('ready')
        ->and($invoice->isStatusTransitionAllowed('generated', 'ready'))->toBeTrue()
        ->and($invoice->isStatusTransitionAllowed('cancelled', 'ready'))->toBeFalse();
});

it('records timeline events with the invoice number and amount', function () {
    $order = invfOrder();
    $invoice = invfInvoice($order);

    app(InvoiceTimelineService::class)->recordGenerated($invoice);
    app(InvoiceTimelineService::class)->recordCancelled($invoice, 'duplicate');

    $rows = InvoiceTimeline::query()->where('invoice_id', $invoice->id)->orderBy('id')->get();

    expect($rows)->toHaveCount(2)
        ->and($rows[0]->event)->toBe('generated')
        ->and($rows[0]->new_status)->toBe('generated')
        ->and($rows[0]->metadata['invoice_number'])->toBe($invoice->invoice_number)
        ->and((float) $rows[0]->metadata['total'])->toBe(275.0)
        ->and($rows[0]->actor_id)->toBeNull()
        ->and($rows[1]->event)->toBe('cancelled')
        ->and($rows[1]->metadata['reason'])->toBe('duplicate');
});
