<?php

use App\Support\NoticeTranslator;

// Legacy: packages/marvel/src/Support/NoticeTranslator.php lines 57-92.

beforeEach(fn () => app()->setLocale('en'));

it('resolves message.<key> first', function () {
    expect(app(NoticeTranslator::class)->translate('too_many_requests'))
        ->toBe('Too many requests. Please try again later.');
});

it('resolves a key in the catalogue by its full name', function () {
    expect(app(NoticeTranslator::class)->translate('guest_checkout.rate_limited'))
        ->toBe('Too many requests. Please wait a moment and try again.');
});

it('fails closed: an unknown key-like input becomes the generic message', function () {
    expect(app(NoticeTranslator::class)->translate('SOME.UNKNOWN_KEY'))
        ->toBe('Something went wrong.');
});

it('passes already-translated prose through unchanged', function () {
    expect(app(NoticeTranslator::class)->translate('Already translated text'))
        ->toBe('Already translated text');
});

it('strips the configured notice domain prefix', function () {
    config(['shop.app_notice_domain' => 'app.']);

    expect(app(NoticeTranslator::class)->translate('app.too_many_requests'))
        ->toBe('Too many requests. Please try again later.');
});

it('returns the Arabic text when the locale is ar', function () {
    app()->setLocale('ar');

    expect(app(NoticeTranslator::class)->translate('SOME.UNKNOWN_KEY'))->toBe('حدث خطأ ما');
});
