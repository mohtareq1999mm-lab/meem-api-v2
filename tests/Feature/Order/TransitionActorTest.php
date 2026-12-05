<?php

// B8d2b1: the transition actor VO + the delivery completion invariant (legacy
// app/ValueObjects/TransitionActor.php, app/Services/Order/DeliveryCompletionInvariant.php).
// Pure domain surface: no routes.

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Order\Models\Order;
use Modules\Order\Models\Transaction;
use Modules\Order\Services\DeliveryCompletionInvariant;
use Modules\Order\ValueObjects\TransitionActor;
use Modules\Users\Models\User;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function ordactUser(array $permissions = []): User
{
    static $seq = 0;
    $seq++;

    $user = User::factory()->create([
        'type' => 'admin',
        'email' => 'ordact'.$seq.'@example.test',
    ]);

    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission, 'api');
        $user->givePermissionTo($permission);
    }

    return $user;
}

function ordactOrder(array $attributes = []): Order
{
    static $seq = 0;
    $seq++;

    return Order::create(array_merge([
        'name' => 'Actor Owner '.$seq,
        'user_phone' => '+2011300000'.$seq,
        'user_email' => 'ordacto'.$seq.'@example.test',
        'price' => 100,
        'total_price' => 100,
        'shipping_price' => 0,
        'status' => 'pending',
    ], $attributes));
}

it('gives system and gateway actors payment authority by construction', function () {
    expect(TransitionActor::system()->hasPaymentAuthority())->toBeTrue()
        ->and(TransitionActor::gateway()->hasPaymentAuthority())->toBeTrue()
        ->and(TransitionActor::system()->historyActorType())->toBe('system')
        ->and(TransitionActor::system()->historyActorId())->toBeNull()
        ->and(TransitionActor::gateway()->historyActorType())->toBe('system');
});

it('gives a guest actor no authority at all', function () {
    expect(TransitionActor::guest()->hasPaymentAuthority())->toBeFalse()
        ->and(TransitionActor::guest()->canForceDeliver())->toBeFalse()
        ->and(TransitionActor::guest()->historyActorId())->toBeNull();
});

it('resolves an anonymous user to the system actor', function () {
    $actor = TransitionActor::user(null);

    expect($actor->kind)->toBe(TransitionActor::KIND_SYSTEM)
        ->and($actor->historyActorType())->toBe('system')
        ->and($actor->hasPaymentAuthority())->toBeTrue();
});

it('classifies a plain user as user with no payment authority', function () {
    $user = ordactUser();
    $actor = TransitionActor::user($user);

    expect($actor->kind)->toBe(TransitionActor::KIND_USER)
        ->and($actor->historyActorType())->toBe('user')
        ->and($actor->historyActorId())->toBe($user->id)
        ->and($actor->hasPaymentAuthority())->toBeFalse()
        ->and($actor->canForceDeliver())->toBeFalse();
});

it('classifies a payments.mark_paid holder as admin with payment authority', function () {
    $user = ordactUser(['payments.mark_paid']);
    $actor = TransitionActor::user($user);

    expect($actor->kind)->toBe(TransitionActor::KIND_ADMIN)
        ->and($actor->historyActorType())->toBe('admin')
        ->and($actor->hasPaymentAuthority())->toBeTrue()
        // payments.mark_paid does not grant the force-deliver escape hatch.
        ->and($actor->canForceDeliver())->toBeFalse();
});

it('classifies an update-order-status holder as admin without payment authority', function () {
    $user = ordactUser(['update-order-status']);
    $actor = TransitionActor::user($user);

    expect($actor->kind)->toBe(TransitionActor::KIND_ADMIN)
        ->and($actor->historyActorType())->toBe('admin')
        ->and($actor->hasPaymentAuthority())->toBeFalse()
        ->and($actor->canForceDeliver())->toBeTrue();
});

it('keeps an explicit admin actor admin and derives authority from permissions', function () {
    $user = ordactUser(['update-order-status']);
    $actor = TransitionActor::admin($user);

    expect($actor->kind)->toBe(TransitionActor::KIND_ADMIN)
        ->and($actor->historyActorType())->toBe('admin')
        ->and($actor->canForceDeliver())->toBeTrue()
        ->and($actor->hasPaymentAuthority())->toBeFalse()
        ->and(TransitionActor::admin(null)->kind)->toBe(TransitionActor::KIND_SYSTEM);
});

it('reads paid from the payment status mirror or a paid transaction', function () {
    $invariant = app(DeliveryCompletionInvariant::class);

    $unpaid = ordactOrder();
    expect($invariant->isPaid($unpaid))->toBeFalse();

    $mirrored = ordactOrder(['payment_status' => Order::PAYMENT_STATUS_SUCCESS]);
    expect($invariant->isPaid($mirrored))->toBeTrue();

    $transactional = ordactOrder();
    Transaction::create([
        'order_id' => $transactional->id,
        'payment_method' => 'cod',
        'status' => 'paid',
        'amount' => 100,
        'currency' => 'EGP',
    ]);
    expect($invariant->isPaid($transactional))->toBeTrue();
});

it('refuses delivery completion without a fulfillment domain, even when paid', function () {
    $invariant = app(DeliveryCompletionInvariant::class);
    $paid = ordactOrder(['payment_status' => Order::PAYMENT_STATUS_SUCCESS]);

    // v2 has no fulfillments table yet, so the invariant fails closed (ticket doc, deviation 1).
    expect($invariant->mayComplete($paid))->toBeFalse();
});
