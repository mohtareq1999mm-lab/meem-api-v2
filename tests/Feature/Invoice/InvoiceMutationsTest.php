<?php

// B8f3b1: the invoice mutation surface — legacy app/Http/Controllers/Api/InvoiceController.php (correct,
// cancel, issueDebitNote), app/Services/Invoice/{CreditNoteService,DebitNoteService}.php,
// app/Http/Requests/Invoice/{CorrectInvoiceRequest,DebitNoteRequest}.php and the InvoiceCreated event.

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Modules\Invoice\Events\InvoiceCreated;
use Modules\Invoice\Models\CreditNote;
use Modules\Invoice\Models\DebitNote;
use Modules\Invoice\Models\Invoice;
use Modules\Invoice\Models\InvoiceTimeline;
use Modules\Invoice\Services\CreditNoteService;
use Modules\Invoice\Services\InvoiceService;
use Modules\Order\Models\Order;
use Modules\Order\Models\Transaction;
use Modules\Users\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

function invmCustomer(string $email = 'invm-customer@example.test'): User
{
    static $seq = 0;
    $seq++;

    return User::create([
        'name' => 'Invoice Mutation Customer '.$seq,
        'email' => $seq > 1 ? $seq.'-'.$email : $email,
        'password' => bcrypt('password'),
    ]);
}

function invmStaff(array $permissions = [], string $email = 'invm-staff@example.test'): User
{
    static $seq = 0;
    $seq++;

    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission, 'api');
    }

    $user = User::create([
        'name' => 'Invoice Mutation Staff '.$seq,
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

function invmActing(array $permissions): User
{
    $user = invmStaff($permissions);
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function invmInvoice(?User $user = null): Invoice
{
    // Generation queues the PDF job; the test queue would run it inline and flip the status.
    Queue::fake();

    static $seq = 0;
    $seq++;

    $user ??= invmCustomer();

    $order = Order::create([
        'user_id' => $user->id,
        'name' => 'Invoice Mutation Customer',
        'user_phone' => '+20115000'.$seq,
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

    return app(InvoiceService::class)->generateFromOrder($order->fresh('orderItems', 'transactions'));
}

it('requires authentication and the matching permission on every mutation', function () {
    $invoice = invmInvoice();

    $this->postJson('/api/v1/invoices/'.$invoice->id.'/correct', ['reason' => 'x'])->assertUnauthorized();
    $this->postJson('/api/v1/invoices/'.$invoice->id.'/cancel', ['reason' => 'x'])->assertUnauthorized();
    $this->postJson('/api/v1/invoices/'.$invoice->id.'/debit-note', ['amount' => 1, 'reason' => 'x'])->assertUnauthorized();

    invmActing(['view-invoices', 'view-invoice']);
    $this->postJson('/api/v1/invoices/'.$invoice->id.'/correct', ['reason' => 'x'])->assertForbidden();
    $this->postJson('/api/v1/invoices/'.$invoice->id.'/cancel', ['reason' => 'x'])->assertForbidden();
    $this->postJson('/api/v1/invoices/'.$invoice->id.'/debit-note', ['amount' => 1, 'reason' => 'x'])->assertForbidden();
});

it('corrects an invoice into a linked correction and marks the original corrected', function () {
    $original = invmInvoice();

    invmActing(['correct-invoice']);

    $response = $this->postJson('/api/v1/invoices/'.$original->id.'/correct', [
        'reason' => 'Wrong total printed',
        'overrides' => ['total' => 199.99],
    ]);

    $response->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('message', __('message.MESSAGE.INVOICE_CORRECTED'));

    $correctionId = (int) $response->json('data.id');
    expect($correctionId)->not->toBe($original->id);

    $this->assertDatabaseHas('invoices', [
        'id' => $correctionId,
        'is_correction' => true,
        'correction_to_id' => $original->id,
        'status' => 'generated',
    ]);

    $original->refresh();
    expect($original->status)->toBe('corrected')
        ->and($original->corrected_at)->not->toBeNull()
        ->and($original->correction_reason)->toBe('Wrong total printed');

    $correction = Invoice::query()->findOrFail($correctionId);
    expect((float) $correction->total)->toBe(199.99)
        ->and((float) $correction->subtotal)->toBe(199.99)
        ->and($correction->currency)->toBe($original->currency)
        ->and($correction->invoice_number)->not->toBe($original->invoice_number)
        ->and($correction->data['audit']['correction_reason'])->toBe('Wrong total printed');

    $this->assertDatabaseHas('invoice_timeline', ['invoice_id' => $original->id, 'event' => 'corrected']);
    $this->assertDatabaseHas('invoice_timeline', ['invoice_id' => $correctionId, 'event' => 'generated']);
});

it('validates the correction payload', function () {
    $invoice = invmInvoice();
    invmActing(['correct-invoice']);

    $uri = '/api/v1/invoices/'.$invoice->id.'/correct';

    $this->postJson($uri, [])->assertStatus(422)->assertJsonValidationErrors(['reason']);
    $this->postJson($uri, ['reason' => str_repeat('x', 501)])->assertStatus(422)->assertJsonValidationErrors(['reason']);
    $this->postJson($uri, ['reason' => 'neg', 'overrides' => ['total' => -5]])->assertStatus(422)->assertJsonValidationErrors(['overrides.total']);
    $this->postJson($uri, ['reason' => 'mail', 'overrides' => ['customer' => ['email' => 'nope']]])->assertStatus(422)->assertJsonValidationErrors(['overrides.customer.email']);
    $this->postJson($uri, ['reason' => 'x', 'overrides' => 'total'])->assertStatus(422)->assertJsonValidationErrors(['overrides']);
});

it('refuses to correct twice, correct a cancelled invoice, or correct a missing one', function () {
    invmActing(['correct-invoice']);

    $original = invmInvoice();
    $this->postJson('/api/v1/invoices/'.$original->id.'/correct', ['reason' => 'first'])->assertOk();

    $this->postJson('/api/v1/invoices/'.$original->id.'/correct', ['reason' => 'second'])
        ->assertStatus(422)
        ->assertJsonPath('success', false);

    expect(Invoice::query()->where('order_id', $original->order_id)->count())->toBe(2);

    $cancelled = invmInvoice();
    $cancelled->forceFill(['status' => 'cancelled', 'cancelled_at' => now(), 'cancellation_reason' => 'void'])->save();

    $this->postJson('/api/v1/invoices/'.$cancelled->id.'/correct', ['reason' => 'late'])->assertStatus(422);

    $missing = $this->postJson('/api/v1/invoices/424242/correct', ['reason' => 'x']);
    $missing->assertNotFound();
    expect($missing->getContent())->not->toContain('Modules\\Invoice\\Models\\Invoice');
});

it('cancels an invoice once and keeps the first reason', function () {
    $invoice = invmInvoice();
    invmActing(['cancel-invoice']);

    $this->postJson('/api/v1/invoices/'.$invoice->id.'/cancel', ['reason' => 'Duplicate invoice issued by mistake'])
        ->assertOk()
        ->assertJsonPath('message', __('message.MESSAGE.INVOICE_CANCELLED'));

    $invoice->refresh();
    expect($invoice->status)->toBe('cancelled')
        ->and($invoice->cancelled_at)->not->toBeNull()
        ->and($invoice->cancellation_reason)->toBe('Duplicate invoice issued by mistake');

    $this->assertDatabaseHas('invoice_timeline', ['invoice_id' => $invoice->id, 'event' => 'cancelled']);

    $this->postJson('/api/v1/invoices/'.$invoice->id.'/cancel', ['reason' => 'second'])
        ->assertStatus(422)
        ->assertJsonPath('success', false);

    $invoice->refresh();
    expect($invoice->cancellation_reason)->toBe('Duplicate invoice issued by mistake')
        ->and(InvoiceTimeline::query()->where('invoice_id', $invoice->id)->where('event', 'cancelled')->count())->toBe(1);
});

it('validates the cancellation reason and 404s on a missing invoice', function () {
    $invoice = invmInvoice();
    invmActing(['cancel-invoice']);

    $this->postJson('/api/v1/invoices/'.$invoice->id.'/cancel', [])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['reason']);
    $this->postJson('/api/v1/invoices/'.$invoice->id.'/cancel', ['reason' => str_repeat('y', 501)])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['reason']);

    expect($invoice->refresh()->status)->toBe('generated');

    $missing = $this->postJson('/api/v1/invoices/987654/cancel', ['reason' => 'x']);
    $missing->assertNotFound();
    expect($missing->getContent())->not->toContain('Modules\\Invoice\\Models\\Invoice');
});

it('issues sequential debit notes without touching the invoice', function () {
    $invoice = invmInvoice();
    invmActing(['issue-debit-note']);

    $first = $this->postJson('/api/v1/invoices/'.$invoice->id.'/debit-note', [
        'amount' => 25.5,
        'reason' => 'Undercharged shipping',
    ]);

    $first->assertStatus(201)
        ->assertJsonPath('success', true)
        ->assertJsonPath('message', __('message.MESSAGE.DEBIT_NOTE_ISSUED_SUCCESSFULLY'))
        ->assertJsonPath('data.invoice_id', $invoice->id)
        ->assertJsonPath('data.currency', $invoice->currency)
        ->assertJsonPath('data.reason', 'Undercharged shipping');

    expect((float) $first->json('data.amount'))->toBe(25.5)
        ->and($first->json('data.debit_note_number'))->toStartWith('DN-');

    $this->postJson('/api/v1/invoices/'.$invoice->id.'/debit-note', ['amount' => 5, 'reason' => 'second'])
        ->assertStatus(201);

    $notes = DebitNote::query()->where('invoice_id', $invoice->id)->orderBy('sequence_number')->get();
    expect($notes)->toHaveCount(2)
        ->and($notes->pluck('sequence_number')->all())->toBe([1, 2])
        ->and($notes[0]->debit_note_number)->not->toBe($notes[1]->debit_note_number)
        ->and($notes[0]->debit_note_number)->toBe($first->json('data.debit_note_number'));

    expect($invoice->refresh()->status)->toBe('generated');
});

it('validates the debit note payload and guards the invoice status', function () {
    $invoice = invmInvoice();
    invmActing(['issue-debit-note']);

    $uri = '/api/v1/invoices/'.$invoice->id.'/debit-note';

    $this->postJson($uri, ['reason' => 'x'])->assertStatus(422)->assertJsonValidationErrors(['amount']);
    $this->postJson($uri, ['amount' => 0, 'reason' => 'x'])->assertStatus(422)->assertJsonValidationErrors(['amount']);
    $this->postJson($uri, ['amount' => -1, 'reason' => 'x'])->assertStatus(422)->assertJsonValidationErrors(['amount']);
    $this->postJson($uri, ['amount' => 5])->assertStatus(422)->assertJsonValidationErrors(['reason']);
    $this->postJson($uri, ['amount' => 5, 'reason' => str_repeat('z', 501)])->assertStatus(422)->assertJsonValidationErrors(['reason']);

    $cancelled = invmInvoice();
    $cancelled->forceFill(['status' => 'cancelled', 'cancelled_at' => now(), 'cancellation_reason' => 'void'])->save();

    $this->postJson('/api/v1/invoices/'.$cancelled->id.'/debit-note', ['amount' => 10, 'reason' => 'nope'])
        ->assertStatus(422)
        ->assertJsonPath('success', false);

    expect(DebitNote::query()->count())->toBe(0);

    $this->postJson('/api/v1/invoices/777777/debit-note', ['amount' => 10, 'reason' => 'x'])->assertNotFound();
});

it('issues credit notes through both entry points with the CN series', function () {
    $invoice = invmInvoice();

    $service = app(CreditNoteService::class);

    $actor = invmStaff(['view-invoice'], 'invm-note-actor@example.test');

    $refund = $service->generateForRefund($invoice, 40.0, 'Partial refund');
    $cancellation = $service->generateForCancellation($invoice, 150.0, 'Cancelled', $actor->id);

    expect($refund->credit_note_number)->toStartWith('CN-')
        ->and($refund->type)->toBe('refund')
        ->and((float) $refund->amount)->toBe(40.0)
        ->and($refund->currency)->toBe($invoice->currency)
        ->and($refund->notes)->toBe('Credit note for '.$invoice->invoice_number)
        ->and($cancellation->type)->toBe('cancellation')
        ->and($cancellation->created_by)->toBe($actor->id)
        ->and($refund->sequence_number + 1)->toBe($cancellation->sequence_number);

    expect(CreditNote::query()->where('invoice_id', $invoice->id)->count())->toBe(2);
});

it('dispatches InvoiceCreated for a generated invoice and for its correction', function () {
    Event::fake([InvoiceCreated::class]);

    $original = invmInvoice();

    invmActing(['correct-invoice']);
    $this->postJson('/api/v1/invoices/'.$original->id.'/correct', ['reason' => 'reprint'])->assertOk();

    Event::assertDispatched(InvoiceCreated::class, 2);
    Event::assertDispatched(InvoiceCreated::class, fn (InvoiceCreated $event): bool => $event->invoice->is_correction === true);
});
