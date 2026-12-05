<?php

// M9: contact parity port. Admin = legacy Rest/Routes.php lines 131-134; public inbox = lines 123-129.

use App\Enums\Permission as P;
use App\Events\ContactMessageReceived;
use App\Notifications\NewContactMessageNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Modules\Cms\Models\Contact;
use Modules\Users\Models\User;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function ctAdmin(array $permissions = []): User
{
    $user = User::factory()->create(['type' => 'admin']);
    foreach ($permissions as $p) {
        Permission::findOrCreate($p, 'api');
        $user->givePermissionTo($p);
    }
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function ctMake(array $o = []): Contact
{
    return Contact::create(array_merge([
        'name' => 'Sara',
        'email' => 'sara@example.com',
        'subject' => 'Hello',
        'message' => 'Need help',
    ], $o));
}

it('accepts public contact on both urls with 201 and validates', function () {
    Event::fake([ContactMessageReceived::class]);
    $payload = ['name' => 'Ali', 'email' => 'ali@example.com', 'subject' => 'Hi', 'message' => 'Question'];

    $this->postJson('/api/v1/contact-us', $payload)->assertCreated()->assertJsonPath('data.is_read', false)->assertJsonPath('data.is_replay', false);
    $this->postJson('/api/v1/contacts', $payload)->assertCreated();
    expect(Contact::count())->toBe(2);
    Event::assertDispatchedTimes(ContactMessageReceived::class, 2);

    $this->postJson('/api/v1/contact-us', [])->assertUnprocessable()->assertJsonValidationErrors(['name', 'email', 'subject', 'message']);
    $this->postJson('/api/v1/contact-us', array_merge($payload, ['message' => 'ab']))->assertUnprocessable();
    $this->postJson('/api/v1/contact-us', array_merge($payload, ['email' => 'nope']))->assertUnprocessable();
});

it('notifies active admins when a contact message arrives', function () {
    Notification::fake();
    $active = User::factory()->create(['type' => 'admin', 'is_active' => true]);
    $inactive = User::factory()->create(['type' => 'admin', 'is_active' => false]);
    $customer = User::factory()->create(['type' => 'customer']);

    $this->postJson('/api/v1/contact-us', ['name' => 'Ali', 'email' => 'ali@example.com', 'subject' => 'Hi', 'message' => 'Question'])->assertCreated();

    Notification::assertSentTo($active, NewContactMessageNotification::class, function ($n) use ($active) {
        $data = $n->toDatabase($active);

        return $data['resource_type'] === 'contact' && $data['customer_name'] === 'Ali' && $n->broadcastType() === 'contact.message';
    });
    Notification::assertNotSentTo($inactive, NewContactMessageNotification::class);
    Notification::assertNotSentTo($customer, NewContactMessageNotification::class);
});

it('requires auth and legacy permissions on admin routes', function () {
    $this->getJson('/api/v1/contacts')->assertUnauthorized();
    $this->deleteJson('/api/v1/contacts/delete-all')->assertUnauthorized();

    $c = ctMake();
    foreach ([
        ['GET', '/api/v1/contacts', P::VIEW_CONTACTS],
        ['GET', "/api/v1/contacts/{$c->id}", P::UPDATE_CONTACT],
        ['POST', "/api/v1/contacts/{$c->id}/reply", P::UPDATE_CONTACT],
        ['DELETE', "/api/v1/contacts/{$c->id}", P::DELETE_CONTACT],
        ['DELETE', '/api/v1/contacts/delete-all', P::DELETE_CONTACT],
        ['DELETE', '/api/v1/contacts/delete-all-read', P::DELETE_READ_CONTACTS],
    ] as [$method, $uri, $perm]) {
        ctAdmin();
        expect($this->json($method, $uri)->status())->toBe(403);
        ctAdmin([$perm]);
        expect($this->json($method, $uri)->status())->not->toBe(403);
        $c = Contact::withTrashed()->first() ?? ctMake();
        $c->restore();
    }
});

it('lists with links block and read, unread and replay filters', function () {
    ctAdmin([P::VIEW_CONTACTS]);
    ctMake(['is_read' => true]);
    ctMake();
    ctMake(['is_replay' => true, 'is_read' => true]);

    $all = $this->getJson('/api/v1/contacts')->assertOk();
    expect($all->json('data.data'))->toHaveCount(3)
        ->and($all->json('data.links'))->toHaveKeys(['current_page', 'from', 'to', 'last_page', 'path', 'per_page', 'total', 'next_page_url', 'prev_page_url', 'last_page_url', 'first_page_url'])
        ->and($all->json('data.links.total'))->toBe(3);

    expect($this->getJson('/api/v1/contacts?read=1')->json('data.links.total'))->toBe(2)
        ->and($this->getJson('/api/v1/contacts?unread=1')->json('data.links.total'))->toBe(1)
        ->and($this->getJson('/api/v1/contacts?replay=true')->json('data.links.total'))->toBe(1)
        ->and($this->getJson('/api/v1/contacts?limit=1')->json('data.data'))->toHaveCount(1);
});

it('marks a contact read on show and 404s when missing', function () {
    ctAdmin([P::UPDATE_CONTACT]);
    $c = ctMake();

    $this->getJson("/api/v1/contacts/{$c->id}")->assertOk()->assertJsonPath('data.is_read', true);
    expect($c->fresh()->is_read)->toBeTrue();
    $this->getJson('/api/v1/contacts/9999')->assertNotFound();
});

it('stores a reply as a new replay row copied from the original', function () {
    ctAdmin([P::UPDATE_CONTACT]);
    $c = ctMake();

    $res = $this->postJson("/api/v1/contacts/{$c->id}/reply", ['subject' => 'Re: Hello', 'message' => 'Sure thing'])->assertOk();
    expect($res->json('data.is_replay'))->toBeTrue()
        ->and($res->json('data.is_read'))->toBeTrue()
        ->and($res->json('data.email'))->toBe('sara@example.com')
        ->and($res->json('data.id'))->not->toBe($c->id)
        ->and(Contact::count())->toBe(2);

    $this->postJson("/api/v1/contacts/{$c->id}/reply", [])->assertUnprocessable()->assertJsonValidationErrors(['subject', 'message']);
    $this->postJson('/api/v1/contacts/9999/reply', ['subject' => 'x', 'message' => 'abc'])->assertNotFound();
});

it('soft deletes one, all, or all read contacts', function () {
    ctAdmin([P::DELETE_CONTACT, P::DELETE_READ_CONTACTS]);
    $a = ctMake();
    ctMake(['is_read' => true]);
    ctMake();

    $this->deleteJson("/api/v1/contacts/{$a->id}")->assertOk();
    $this->deleteJson("/api/v1/contacts/{$a->id}")->assertNotFound();
    expect(Contact::count())->toBe(2);

    $this->deleteJson('/api/v1/contacts/delete-all-read')->assertOk();
    expect(Contact::count())->toBe(1);

    $this->deleteJson('/api/v1/contacts/delete-all')->assertOk();
    expect(Contact::count())->toBe(0)->and(Contact::withTrashed()->count())->toBe(3);
});
