<?php

use App\Enums\QueueName;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Contracts\Queue\ShouldQueue;

it('resolves queue names from config with neutral fallbacks', function () {
    expect(QueueName::HIGH->resolved())->toBe('high');
    expect(QueueName::MEDIUM->resolved())->toBe('medium');
    expect(QueueName::high())->toBe('high');
    expect(QueueName::medium())->toBe('medium');
});

it('resolves deployment-specific physical queue names from env config', function () {
    config(['queue.queues.high' => 'meem-high', 'queue.queues.medium' => 'meem-medium']);

    expect(QueueName::HIGH->resolved())->toBe('meem-high');
    expect(QueueName::MEDIUM->resolved())->toBe('meem-medium');
    expect(QueueName::high())->toBe('meem-high');
    expect(QueueName::medium())->toBe('meem-medium');
});

it('keeps neutral enum values as safe fallbacks', function () {
    expect(QueueName::HIGH->value)->toBe('high');
    expect(QueueName::MEDIUM->value)->toBe('medium');
});

it('queues the verify-email notification on the medium queue', function () {
    $notification = new VerifyEmailNotification;

    expect($notification)->toBeInstanceOf(ShouldQueue::class);
    expect($notification->queue)->toBe(config('queue.queues.medium'));
});
