<?php

// B8f3b2: the invoice PDF pipeline — legacy app/Jobs/GenerateInvoicePdfJob.php, the pdf.invoice blade and
// POST api/v1/invoices/{id}/regenerate (packages/marvel/src/Rest/Routes.php line 507).

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\Invoice\Jobs\GenerateInvoicePdfJob;
use Modules\Invoice\Models\Invoice;
use Modules\Invoice\Models\InvoiceTimeline;
use Modules\Invoice\Services\InvoiceService;
use Modules\Order\Models\Order;
use Modules\Order\Models\Transaction;
use Modules\Users\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

function invpCustomer(string $email = 'invp-customer@example.test'): User
{
    static $seq = 0;
    $seq++;

    return User::create([
        'name' => 'Invoice Pdf Customer '.$seq,
        'email' => $seq > 1 ? $seq.'-'.$email : $email,
        'password' => bcrypt('password'),
    ]);
}

function invpStaff(array $permissions = [], string $email = 'invp-staff@example.test'): User
{
    static $seq = 0;
    $seq++;

    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission, 'api');
    }

    $user = User::create([
        'name' => 'Invoice Pdf Staff '.$seq,
        'email' => $seq.'-'.$email,
        'password' => bcrypt('password'),
        'type' => 'admin',
    ]);

    if ($permissions !== []) {
        $user->givePermissionTo($permissions);
    }

    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $user;
}

function invpActing(array $permissions): User
{
    $user = invpStaff($permissions);
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function invpInvoice(array $attributes = []): Invoice
{
    static $seq = 0;
    $seq++;

    $user = invpCustomer();

    $order = Order::create([
        'user_id' => $user->id,
        'name' => 'Invoice Pdf Customer',
        'user_phone' => '+20114000'.$seq,
        'user_email' => $user->email,
        'status' => 'completed',
        'payment_status' => 'paid',
        'fulfillment_status' => 'fulfilled',
        'price' => 140,
        'total_price' => 150,
        'shipping_price' => 10,
        'payment_method' => 'online',
        'payment_gateway' => 'myfatoorah',
        'fulfillment_type' => 'delivery',
        'shipping_method' => 'SCHEDULED',
    ]);

    Transaction::create([
        'order_id' => $order->id,
        'user_id' => $user->id,
        'status' => 'paid',
        'amount' => 150,
        'currency' => 'EGP',
        'payment_method' => 'online',
        'paid_at' => now(),
    ]);

    $invoice = app(InvoiceService::class)->generateFromOrder($order->fresh('orderItems', 'transactions'));

    if ($attributes !== []) {
        $invoice->forceFill($attributes)->save();
    }

    return $invoice->refresh();
}

it('renders the invoice pdf, stores it and marks the invoice ready', function () {
    Storage::fake('public');

    // The test queue runs the job inline, so generating the invoice already renders it.
    $invoice = invpInvoice();

    $invoice->refresh();
    $filename = str_replace('/', '-', $invoice->invoice_number).'.pdf';

    expect($invoice->status)->toBe('ready')
        ->and($invoice->pdf_path)->toBe($filename)
        ->and($invoice->pdf_generated_at)->not->toBeNull()
        ->and($invoice->generation_attempts)->toBe(1)
        ->and($invoice->last_generation_error)->toBeNull();

    Storage::disk('public')->assertExists('invoices/'.$filename);

    $content = Storage::disk('public')->get('invoices/'.$filename);

    expect($content)->toStartWith('%PDF-')
        ->and($invoice->pdf_checksum)->toBe(md5($content));

    // Keep a copy so the rendered layout can be inspected by eye.
    @file_put_contents('/tmp/invoice-sample.pdf', $content);
});

it('records the failure and keeps the error when the render breaks', function () {
    Storage::fake('public');

    $invoice = invpInvoice();
    $invoice->forceFill([
        'data' => array_merge($invoice->data, ['items' => 'not-an-array']),
    ])->save();

    $thrown = null;

    try {
        (new GenerateInvoicePdfJob($invoice->refresh()))->handle();
    } catch (Throwable $e) {
        $thrown = $e;
    }

    expect($thrown)->not->toBeNull();

    $invoice->refresh();
    expect($invoice->status)->toBe('failed')
        ->and($invoice->generation_attempts)->toBe(2)
        ->and($invoice->last_generation_error)->not->toBeNull();
});

it('queues the pdf job for a generated invoice and for its correction', function () {
    Queue::fake();

    $invoice = invpInvoice();
    Queue::assertPushedOn(config('queue.queues.high'), GenerateInvoicePdfJob::class);

    invpActing(['correct-invoice']);
    Queue::fake();

    $this->postJson('/api/v1/invoices/'.$invoice->id.'/correct', ['reason' => 'reprint'])->assertOk();

    Queue::assertPushedOn(config('queue.queues.high'), GenerateInvoicePdfJob::class);
});

it('regenerates the pdf for an invoice that can be regenerated', function () {
    Queue::fake();
    $invoice = invpInvoice();
    invpActing(['regenerate-invoice']);

    $response = $this->postJson('/api/v1/invoices/'.$invoice->id.'/regenerate');

    $response->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.invoice_id', $invoice->id)
        ->assertJsonPath('data.status', 'pdf_generating');

    $invoice->refresh();
    expect($invoice->status)->toBe('pdf_generating')
        ->and($invoice->generation_attempts)->toBe(1)
        ->and($invoice->last_generation_error)->toBeNull();

    Queue::assertPushed(GenerateInvoicePdfJob::class);
    $this->assertDatabaseHas('invoice_timeline', ['invoice_id' => $invoice->id, 'event' => 'pdf_regenerated']);
});

it('allows regeneration from the failed and ready states', function () {
    Queue::fake();
    invpActing(['regenerate-invoice']);

    foreach (['failed', 'ready'] as $status) {
        $invoice = invpInvoice();
        $invoice->forceFill([
            'status' => $status,
            'pdf_path' => $status === 'ready' ? 'x.pdf' : null,
            'pdf_generated_at' => $status === 'ready' ? now() : null,
            'last_generation_error' => $status === 'failed' ? 'boom' : null,
        ])->save();

        $this->postJson('/api/v1/invoices/'.$invoice->id.'/regenerate')->assertOk();

        expect($invoice->refresh()->status)->toBe('pdf_generating');
    }
});

it('refuses regeneration from a state that cannot be regenerated', function () {
    Queue::fake();
    invpActing(['regenerate-invoice']);

    $invoice = invpInvoice();
    Queue::fake();
    $invoice->forceFill(['status' => 'cancelled', 'cancelled_at' => now(), 'cancellation_reason' => 'void'])->save();

    $this->postJson('/api/v1/invoices/'.$invoice->id.'/regenerate')
        ->assertStatus(422)
        ->assertJsonPath('success', false);

    expect($invoice->refresh()->status)->toBe('cancelled');
    Queue::assertNothingPushed();
});

it('gates regeneration and 404s on a missing invoice', function () {
    Queue::fake();
    $invoice = invpInvoice();

    $this->postJson('/api/v1/invoices/'.$invoice->id.'/regenerate')->assertUnauthorized();

    invpActing(['view-invoice']);
    $this->postJson('/api/v1/invoices/'.$invoice->id.'/regenerate')->assertForbidden();

    invpActing(['regenerate-invoice']);
    $this->postJson('/api/v1/invoices/999999/regenerate')->assertNotFound();

    expect(InvoiceTimeline::query()->where('event', 'pdf_regenerated')->count())->toBe(0);
});
