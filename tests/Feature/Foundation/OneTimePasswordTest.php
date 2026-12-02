<?php

use App\Notifications\OneTimePasswordNotification;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Spatie\OneTimePasswords\Models\Concerns\HasOneTimePasswords;

class OtpFixtureModel extends User
{
    use HasOneTimePasswords, Illuminate\Notifications\Notifiable;

    protected $table = 'otp_fixtures';

    protected $guarded = [];
}

uses(RefreshDatabase::class);

beforeEach(function () {
    Schema::create('otp_fixtures', function (Blueprint $table) {
        $table->id();
        $table->timestamps();
    });
});

it('loads the ported legacy one-time-passwords config', function () {
    expect(config('one-time-passwords.default_expires_in_minutes'))->toBe(2);
    expect(config('one-time-passwords.only_one_active_one_time_password_per_user'))->toBeTrue();
    expect(config('one-time-passwords.enforce_same_origin'))->toBeTrue();
    expect(config('one-time-passwords.password_length'))->toBe(6);
    expect(config('one-time-passwords.notification'))->toBe(OneTimePasswordNotification::class);
});

it('creates and consumes a one-time password end to end', function () {
    $user = OtpFixtureModel::create();

    $oneTimePassword = $user->createOneTimePassword();

    expect($oneTimePassword->password)->toHaveLength(6);
    expect($user->consumeOneTimePassword($oneTimePassword->password)->isOk())->toBeTrue();
});

it('rejects a wrong one-time password', function () {
    $user = OtpFixtureModel::create();
    $user->createOneTimePassword();

    expect($user->consumeOneTimePassword('000000')->isOk())->toBeFalse();
});

it('expires one-time passwords after the configured minutes', function () {
    $user = OtpFixtureModel::create();
    $oneTimePassword = $user->createOneTimePassword();

    $this->travel(3)->minutes();

    expect($user->consumeOneTimePassword($oneTimePassword->password)->isOk())->toBeFalse();
});

it('queues the OTP notification on the high queue with legacy backoff', function () {
    Notification::fake();

    $user = OtpFixtureModel::create();
    $oneTimePassword = $user->createOneTimePassword();
    $user->notify(new OneTimePasswordNotification($oneTimePassword));

    Notification::assertSentTo($user, OneTimePasswordNotification::class, function ($notification) {
        return $notification->queue === config('queue.queues.high')
            && $notification->backoff() === [300, 900, 1800, 3600];
    });
});
