<?php

// B8f3a: the invoice read surface — legacy app/Http/Controllers/Api/InvoiceController.php (index, show,
// showByUuid, myInvoices, verify, download, view, the two signed streaming endpoints), the eight invoice
// resources and the legacy routes (packages/marvel/src/Rest/Routes.php lines 501-513, routes/api.php
// lines 332-348).

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Modules\Invoice\Models\Invoice;
use Modules\Invoice\Services\InvoiceService;
use Modules\Order\Models\Order;
use Modules\Order\Models\Transaction;
use Modules\Users\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

function inveCustomer(string $email = 'inve-customer@example.test'): User
{
    static $seq = 0;
    $seq++;

    return User::create([
        'name' => 'Invoice Customer '.$seq,
        'email' => $seq > 1 ? $seq.'-'.$email : $email,
        'password' => bcrypt('password'),
    ]);
}

function inveStaff(array $permissions = [], string $email = 'inve-staff@example.test'): User
{
    static $seq = 0;
    $seq++;

    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission, 'api');
    }

    $user = User::create([
        'name' => 'Invoice Staff '.$seq,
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

function inveActing(User $user): User
{
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function inveOrder(User $user, array $attributes = []): Order
{
    static $seq = 0;
    $seq++;

    $order = Order::create(array_merge([
        'user_id' => $user->id,
        'name' => 'Invoice Customer',
        'user_phone' => '+20116000'.$seq,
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
    ], $attributes));

    Transaction::create([
        'order_id' => $order->id,
        'user_id' => $user->id,
        'status' => 'paid',
        'amount' => 150,
        'currency' => 'EGP',
        'payment_method' => 'online',
        'paid_at' => now(),
    ]);

    return $order->refresh();
}

function inveInvoice(?User $user = null, array $attributes = []): Invoice
{
    // Generation queues the PDF job; the test queue would run it inline and flip the status.
    Queue::fake();

    $user ??= inveCustomer();

    $order = inveOrder($user);

    $invoice = app(InvoiceService::class)->generateFromOrder($order->fresh('orderItems', 'transactions'));

    if ($attributes !== []) {
        $invoice->forceFill($attributes)->save();
    }

    return $invoice->refresh();
}

function inveWithPdf(Invoice $invoice): Invoice
{
    Storage::fake('public');

    $filename = str_replace('/', '-', $invoice->invoice_number).'.pdf';
    Storage::disk('public')->put('invoices/'.$filename, '%PDF-1.4 test');

    $invoice->forceFill([
        'pdf_path' => $filename,
        'pdf_generated_at' => now(),
        'status' => 'ready',
    ])->save();

    return $invoice->refresh();
}

it('requires authentication on every invoice read endpoint', function () {
    $invoice = inveInvoice();

    $this->getJson('/api/v1/invoices')->assertUnauthorized();
    $this->getJson('/api/v1/invoices/'.$invoice->id)->assertUnauthorized();
    $this->getJson('/api/v1/invoices/uuid/'.$invoice->uuid)->assertUnauthorized();
    $this->getJson('/api/v1/general/invoices/my-invoices')->assertUnauthorized();
    $this->getJson('/api/v1/general/invoices/verify/'.$invoice->uuid)->assertUnauthorized();
});

it('gates the admin reads on their own permissions', function () {
    $invoice = inveInvoice();

    inveActing(inveStaff());
    $this->getJson('/api/v1/invoices')->assertForbidden();
    $this->getJson('/api/v1/invoices/'.$invoice->id)->assertForbidden();

    inveActing(inveStaff(['view-invoices']));
    $this->getJson('/api/v1/invoices')->assertOk();
    $this->getJson('/api/v1/invoices/'.$invoice->id)->assertForbidden();

    inveActing(inveStaff(['view-invoice']));
    $this->getJson('/api/v1/invoices/'.$invoice->id)->assertOk();
});

it('lists invoices with the legacy pagination envelope', function () {
    $invoice = inveInvoice();

    inveActing(inveStaff(['view-invoices']));

    $response = $this->getJson('/api/v1/invoices');

    $response->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonStructure([
            'status',
            'message',
            'success',
            'data' => [
                'data' => [['id', 'uuid', 'order_id', 'invoice_number', 'status', 'total', 'currency', 'is_correction']],
                'links' => ['current_page', 'per_page', 'total', 'last_page', 'path', 'first_page_url', 'last_page_url'],
            ],
        ])
        ->assertJsonPath('data.data.0.id', $invoice->id)
        ->assertJsonPath('data.links.total', 1)
        ->assertJsonPath('data.links.per_page', 15);

    $this->getJson('/api/v1/invoices?limit=500')
        ->assertOk()
        ->assertJsonPath('data.links.per_page', 100);
});

it('filters by status, user and search, and falls back on an unknown sort field', function () {
    $customer = inveCustomer();
    $mine = inveInvoice($customer);
    $other = inveInvoice(inveCustomer('inve-other@example.test'), ['status' => 'cancelled']);

    inveActing(inveStaff(['view-invoices']));

    $generated = collect($this->getJson('/api/v1/invoices?status=generated')->json('data.data'))->pluck('id');
    expect($generated)->toContain($mine->id)->not->toContain($other->id);

    $byUser = collect($this->getJson('/api/v1/invoices?user_id='.$customer->id)->json('data.data'))->pluck('id');
    expect($byUser)->toContain($mine->id)->not->toContain($other->id);

    $bySearch = collect($this->getJson('/api/v1/invoices?search='.substr($mine->invoice_number, -6))->json('data.data'))->pluck('id');
    expect($bySearch)->toContain($mine->id);

    // Unknown sort fields never reach SQL: they fall back to created_at desc.
    $mine->forceFill(['created_at' => now()->subMinute()])->save();
    $other->forceFill(['created_at' => now()])->save();

    $fallback = collect($this->getJson('/api/v1/invoices?sort_by=evil_column;--')->assertOk()->json('data.data'))->pluck('id')->all();
    expect($fallback)->toBe([$other->id, $mine->id]);

    $ascending = collect($this->getJson('/api/v1/invoices?sort_by=created_at&sort_direction=asc')->json('data.data'))->pluck('id')->all();
    expect($ascending)->toBe([$mine->id, $other->id]);
});

it('shows one invoice with its snapshot, qr content and a conditional download url', function () {
    $invoice = inveInvoice();

    inveActing(inveStaff(['view-invoice']));

    $response = $this->getJson('/api/v1/invoices/'.$invoice->id);

    $response->assertOk()
        ->assertJsonPath('data.id', $invoice->id)
        ->assertJsonPath('data.uuid', $invoice->uuid)
        ->assertJsonPath('data.invoice_number', $invoice->invoice_number)
        ->assertJsonPath('data.snapshot_hash', $invoice->snapshot_hash)
        ->assertJsonPath('data.qr_content.uuid', $invoice->uuid)
        ->assertJsonPath('data.qr_content.verification_url', url('/api/v1/general/invoices/verify/'.$invoice->uuid))
        ->assertJsonStructure([
            'data' => [
                'subtotal', 'total', 'currency', 'verification_hash', 'generation_attempts',
                'is_correction', 'verify_count', 'verification_url', 'view_url',
                'snapshot' => ['snapshot_version', 'order', 'customer', 'items', 'pricing_breakdown', 'audit'],
            ],
        ]);

    expect($response->json('data.total'))->toEqual(150.0)
        ->and($response->json('data.view_url'))->toContain('/api/v1/invoices/'.$invoice->id)
        ->and($response->json('data.download_url'))->toBeNull();

    $withPdf = inveWithPdf($invoice);
    $this->getJson('/api/v1/invoices/'.$withPdf->id)
        ->assertOk()
        ->assertJsonPath('data.download_url', url('/api/v1/invoices/'.$withPdf->uuid.'/download'));
});

it('returns 404 for unknown, malformed and uuid-in-id lookups', function () {
    $invoice = inveInvoice();

    inveActing(inveStaff(['view-invoice']));

    $this->getJson('/api/v1/invoices/999999')->assertNotFound();
    $this->getJson('/api/v1/invoices/not-an-id')->assertNotFound();
    $this->getJson('/api/v1/invoices/'.$invoice->uuid)->assertNotFound();
});

it('shows one invoice by uuid', function () {
    $invoice = inveInvoice();

    inveActing(inveStaff(['view-invoice']));

    $this->getJson('/api/v1/invoices/uuid/'.$invoice->uuid)
        ->assertOk()
        ->assertJsonPath('data.id', $invoice->id)
        ->assertJsonPath('data.uuid', $invoice->uuid);
});

it('lists only the caller invoices without the snapshot and hands out signed pdf urls', function () {
    Storage::fake('public');

    $customer = inveCustomer('inve-mine@example.test');
    $mine = inveWithPdf(inveInvoice($customer));
    inveInvoice(inveCustomer('inve-theirs@example.test'));

    inveActing($customer);

    $response = $this->getJson('/api/v1/general/invoices/my-invoices?limit=2')->assertOk();

    $items = $response->json('data.data');
    expect($items)->toHaveCount(1)
        ->and($response->json('data.links.total'))->toBe(1)
        ->and($items[0]['uuid'])->toBe($mine->uuid)
        ->and(array_keys($items[0]))->toContain('verification_url', 'view_url', 'download_url', 'pdf_generated_at')
        ->and(array_keys($items[0]))->not->toContain('snapshot');

    expect($items[0]['view_url'])->toContain('/api/v1/general/invoices/view/'.$mine->uuid)
        ->and($items[0]['view_url'])->toContain('expires=')
        ->and($items[0]['view_url'])->toContain('signature=')
        ->and($items[0]['download_url'])->toContain('/api/v1/general/invoices/download/'.$mine->uuid);

    $raw = $response->getContent();
    foreach (['"snapshot"', '"pricing_breakdown"', '"billing_address"', '"snapshot_version"'] as $needle) {
        expect($raw)->not->toContain($needle);
    }
});

it('verifies an authentic invoice and records the check', function () {
    $invoice = inveInvoice();

    inveActing(inveCustomer('inve-scanner@example.test'));

    $response = $this->getJson('/api/v1/general/invoices/verify/'.$invoice->uuid);

    $response->assertOk()
        ->assertJsonPath('data.authentic', true)
        ->assertJsonPath('data.invoice.uuid', $invoice->uuid)
        ->assertJsonPath('data.invoice.invoice_number', $invoice->invoice_number)
        ->assertJsonPath('data.order.id', $invoice->order_id)
        ->assertJsonPath('data.qr_content', url('/api/v1/general/invoices/verify/'.$invoice->uuid));

    expect($response->json('data.invoice.view_url'))->toContain('/api/v1/invoices/uuid/'.$invoice->uuid);

    $invoice->refresh();
    expect($invoice->verify_count)->toBe(1)
        ->and($invoice->verified_at)->not->toBeNull()
        ->and($invoice->last_verified_at)->not->toBeNull();

    $this->assertDatabaseHas('invoice_timeline', ['invoice_id' => $invoice->id, 'event' => 'verified']);

    $this->getJson('/api/v1/general/invoices/verify/'.$invoice->uuid)->assertOk();
    expect($invoice->refresh()->verify_count)->toBe(2);
});

it('flags a tampered invoice and returns 404 for an unknown uuid', function () {
    $invoice = inveInvoice(null, ['verification_hash' => str_repeat('0', 64)]);

    inveActing(inveCustomer('inve-scanner2@example.test'));

    $this->getJson('/api/v1/general/invoices/verify/'.$invoice->uuid)
        ->assertStatus(409)
        ->assertJsonPath('success', false)
        ->assertJsonPath('data.authentic', false)
        ->assertJsonPath('data.tampered', true)
        ->assertJsonPath('message', __('message.ERROR.INVOICE_VERIFICATION_FAILED'));

    $this->getJson('/api/v1/general/invoices/verify/00000000-0000-0000-0000-000000000000')
        ->assertNotFound()
        ->assertJsonPath('success', false);
});

it('refuses the pdf stream for a foreign invoice or an ungenerated pdf', function () {
    Storage::fake('public');

    $owner = inveCustomer('inve-owner@example.test');
    $invoice = inveInvoice($owner);

    // Owner, no PDF yet: the dedicated "not generated" notice with the status payload.
    inveActing($owner);
    $this->getJson('/api/v1/invoices/'.$invoice->uuid.'/download')
        ->assertNotFound()
        ->assertJsonPath('message', __('message.MESSAGE.INVOICE_PDF_NOT_GENERATED'))
        ->assertJsonPath('data.status', $invoice->status);

    // Stranger: indistinguishable 404.
    inveActing(inveCustomer('inve-stranger@example.test'));
    $this->getJson('/api/v1/invoices/'.$invoice->uuid.'/download')->assertNotFound();

    // Staff holding the download permission passes even though the invoice is not theirs.
    $withPdf = inveWithPdf($invoice);
    inveActing(inveStaff(['view-invoice-download']));
    $this->getJson('/api/v1/invoices/'.$withPdf->uuid.'/download')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');
});

it('streams the pdf as an attachment on download and inline on view', function () {
    $owner = inveCustomer('inve-stream@example.test');
    $invoice = inveWithPdf(inveInvoice($owner));

    inveActing($owner);

    $download = $this->get('/api/v1/invoices/'.$invoice->uuid.'/download')->assertOk();
    expect($download->headers->get('Content-Type'))->toBe('application/pdf')
        ->and((string) $download->headers->get('Content-Disposition'))->toContain('attachment');
    expect($invoice->refresh()->downloaded_at)->not->toBeNull();

    $view = $this->get('/api/v1/invoices/'.$invoice->uuid.'/view')->assertOk();
    expect($view->headers->get('Content-Type'))->toBe('application/pdf')
        ->and((string) $view->headers->get('Content-Disposition'))->toContain('inline');
});

it('serves the pdf through signed urls without a session and rejects tampering', function () {
    $owner = inveCustomer('inve-signed@example.test');
    $invoice = inveWithPdf(inveInvoice($owner));

    $viewUrl = URL::temporarySignedRoute('general.invoices.view', now()->addMinutes(10), ['uuid' => $invoice->uuid]);
    $downloadUrl = URL::temporarySignedRoute('general.invoices.download', now()->addMinutes(10), ['uuid' => $invoice->uuid]);

    $view = $this->get($viewUrl)->assertOk();
    expect($view->headers->get('Content-Type'))->toBe('application/pdf')
        ->and((string) $view->headers->get('Content-Disposition'))->toContain('inline');

    $download = $this->get($downloadUrl)->assertOk();
    expect((string) $download->headers->get('Content-Disposition'))->toContain('attachment');
    expect($invoice->refresh()->downloaded_at)->not->toBeNull();
    $this->assertDatabaseHas('invoice_timeline', ['invoice_id' => $invoice->id, 'event' => 'downloaded']);

    // Tampered signature, missing signature and expiry are all refused.
    $path = parse_url($viewUrl, PHP_URL_PATH);
    parse_str((string) parse_url($viewUrl, PHP_URL_QUERY), $params);

    $this->get($path.'?'.http_build_query(array_merge($params, ['uuid' => (string) Str::uuid()])))->assertForbidden();
    $this->get($path.'?'.http_build_query(array_diff_key($params, ['signature' => ''])))->assertForbidden();

    $expired = URL::temporarySignedRoute('general.invoices.view', now()->subMinutes(5), ['uuid' => $invoice->uuid]);
    $this->get($expired)->assertForbidden();

    // An unknown uuid behind a valid signature stays a clean 404.
    $unknown = URL::temporarySignedRoute('general.invoices.view', now()->addMinutes(10), ['uuid' => (string) Str::uuid()]);
    $this->get($unknown)->assertNotFound();
});
