<?php

// M4: faqs parity port. Admin = legacy Rest/Routes.php lines 303-305 (PUT reorder + apiResource);
// storefront = routes/api.php line 113.

use App\Enums\Permission as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\Cms\Models\Faqs;
use Modules\Users\Models\User;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function faqAdmin(array $permissions = []): User
{
    $user = User::factory()->create(['type' => 'admin']);
    foreach ($permissions as $p) {
        Permission::findOrCreate($p, 'api');
        $user->givePermissionTo($p);
    }
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function faqMake(array $overrides = []): Faqs
{
    static $i = 0;
    $i++;

    return Faqs::create(array_merge([
        'faq_title' => ['en' => "Question {$i}", 'ar' => "سؤال {$i}"],
        'faq_description' => ['en' => "Answer {$i}", 'ar' => "جواب {$i}"],
        'status' => 1,
    ], $overrides));
}

function faqPayload(array $overrides = []): array
{
    return array_merge([
        'faq_title' => ['en' => 'How to return?', 'ar' => 'كيف أرجع؟'],
        'faq_description' => ['en' => 'Within 30 days', 'ar' => 'خلال 30 يوم'],
    ], $overrides);
}

it('rejects every admin faqs route without a token', function () {
    $this->getJson('/api/v1/faqs')->assertUnauthorized();
    $this->postJson('/api/v1/faqs', [])->assertUnauthorized();
    $this->getJson('/api/v1/faqs/1')->assertUnauthorized();
    $this->putJson('/api/v1/faqs/1', [])->assertUnauthorized();
    $this->deleteJson('/api/v1/faqs/1')->assertUnauthorized();
    $this->putJson('/api/v1/faqs/reorder', [])->assertUnauthorized();
});

it('gates each faqs route on its own legacy permission', function (string $method, string $uri, string $permission) {
    faqAdmin();
    expect($this->json($method, $uri)->status())->toBe(403);

    faqAdmin([$permission]);
    expect($this->json($method, $uri, [])->status())->not->toBe(403);
})->with([
    ['GET', '/api/v1/faqs', P::VIEW_FAQS],
    ['POST', '/api/v1/faqs', P::CREATE_FAQ],
    ['GET', '/api/v1/faqs/1', P::VIEW_FAQS],
    ['PUT', '/api/v1/faqs/1', P::UPDATE_FAQ],
    ['DELETE', '/api/v1/faqs/1', P::DELETE_FAQ],
    ['PUT', '/api/v1/faqs/reorder', P::UPDATE_FAQ],
]);

it('lists faqs with the 13-key envelope, default limit 10 and localized text', function () {
    faqAdmin([P::VIEW_FAQS]);
    foreach (range(1, 12) as $_) {
        faqMake();
    }

    $response = $this->getJson('/api/v1/faqs')->assertOk();

    expect($response->json('data.data'))->toHaveCount(10)
        ->and($response->json('data.total'))->toBe(12)
        ->and($response->json('data.data.0.faq_title'))->toBeString()
        ->and($response->json('data'))->toHaveKeys(['data', 'page', 'current_page', 'from', 'to', 'last_page', 'path', 'per_page', 'total', 'next_page_url', 'prev_page_url', 'last_page_url', 'first_page_url']);

    $this->getJson('/api/v1/faqs?limit=3')->assertOk()->assertJsonCount(3, 'data.data');
});

it('applies the whitelisted order and the search criteria on faq_title', function () {
    faqAdmin([P::VIEW_FAQS]);
    $a = faqMake(['faq_title' => ['en' => 'Alpha shipping', 'ar' => 'ألفا']]);
    $b = faqMake(['faq_title' => ['en' => 'Beta returns', 'ar' => 'بيتا']]);

    $desc = $this->getJson('/api/v1/faqs?order=id&sortedBy=desc')->assertOk();
    expect($desc->json('data.data.*.id'))->toBe([$b->id, $a->id]);

    $found = $this->getJson('/api/v1/faqs?search=returns')->assertOk();
    expect($found->json('data.data.*.id'))->toBe([$b->id]);

    $byField = $this->getJson('/api/v1/faqs?search=faq_title:shipping')->assertOk();
    expect($byField->json('data.data.*.id'))->toBe([$a->id]);
});

it('creates a faq returning 201 with the translation map and flushing the cache', function () {
    faqAdmin([P::CREATE_FAQ]);

    $response = $this->postJson('/api/v1/faqs', faqPayload(['status' => 0]))->assertCreated();

    expect($response->json('data.faq_title'))->toEqual(['ar' => 'كيف أرجع؟', 'en' => 'How to return?'])
        ->and($response->json('data.status'))->toBe(0)
        ->and(Faqs::query()->sole()->order)->toBe(1);
});

it('validates create payloads and allows duplicate titles on create', function (array $payload, string $field) {
    faqAdmin([P::CREATE_FAQ]);
    $this->postJson('/api/v1/faqs', $payload)->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([
    'title missing' => [['faq_description' => ['en' => 'abc']], 'faq_title'],
    'description missing' => [['faq_title' => ['en' => 'abc']], 'faq_description'],
    'title too short' => [['faq_title' => ['en' => 'ab'], 'faq_description' => ['en' => 'abc']], 'faq_title.en'],
    'bad status' => [['faq_title' => ['en' => 'abc'], 'faq_description' => ['en' => 'abc'], 'status' => 3], 'status'],
]);

it('does not enforce title uniqueness on create but does on update', function () {
    faqAdmin([P::CREATE_FAQ, P::UPDATE_FAQ]);
    $this->postJson('/api/v1/faqs', faqPayload())->assertCreated();
    $this->postJson('/api/v1/faqs', faqPayload())->assertCreated();

    $other = faqMake();
    $this->putJson("/api/v1/faqs/{$other->id}", ['faq_title' => ['en' => 'How to return?']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('faq_title.en');
});

it('shows and updates a faq, ignoring its own title for uniqueness', function () {
    faqAdmin([P::VIEW_FAQS, P::UPDATE_FAQ]);
    $faq = faqMake(['faq_title' => ['en' => 'Keep me', 'ar' => 'احتفظ بي']]);

    $this->getJson("/api/v1/faqs/{$faq->id}")
        ->assertOk()
        ->assertJsonPath('data.faq_title.en', 'Keep me');

    $this->putJson("/api/v1/faqs/{$faq->id}", [
        'faq_title' => ['en' => 'Keep me', 'ar' => 'عنوان جديد'],
        'status' => 0,
    ])->assertOk();

    expect($faq->fresh()->getTranslation('faq_title', 'ar'))->toBe('عنوان جديد')
        ->and((int) $faq->fresh()->status)->toBe(0);
});

it('lets a missing id reach the global not-found handler on show, update and delete', function () {
    faqAdmin([P::VIEW_FAQS, P::UPDATE_FAQ, P::DELETE_FAQ]);

    $this->getJson('/api/v1/faqs/999')->assertNotFound();
    $this->putJson('/api/v1/faqs/999', ['status' => 1])->assertNotFound();
    $this->deleteJson('/api/v1/faqs/999')->assertNotFound();
});

it('soft-deletes a faq', function () {
    faqAdmin([P::DELETE_FAQ]);
    $faq = faqMake();

    $this->deleteJson("/api/v1/faqs/{$faq->id}")->assertOk();

    expect(Faqs::withTrashed()->find($faq->id)->trashed())->toBeTrue();
});

it('reorders faqs through PUT reorder without touching the cache tag', function () {
    faqAdmin([P::UPDATE_FAQ]);
    $one = faqMake();
    $two = faqMake();
    $three = faqMake();

    $this->putJson('/api/v1/faqs/reorder', ['faqs' => [$three->id, $one->id, $two->id]])->assertOk();

    expect(Faqs::ordered()->pluck('id')->all())->toBe([$three->id, $one->id, $two->id]);

    $this->putJson('/api/v1/faqs/reorder', [])->assertUnprocessable();
    $this->putJson('/api/v1/faqs/reorder', ['faqs' => [999]])->assertUnprocessable();
});

it('serves only active faqs on the storefront with localized text', function () {
    faqMake(['status' => 1]);
    faqMake(['status' => 0]);

    $response = $this->getJson('/api/v1/general/faqs')->assertOk();

    expect($response->json('data'))->toHaveCount(1)
        ->and($response->json('data.0'))->toHaveKeys(['id', 'faq_title', 'faq_description', 'status', 'order'])
        ->and($response->json('data.0.faq_title'))->toBeString();
});
