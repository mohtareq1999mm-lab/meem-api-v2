<?php

// M3: heroes parity port. Admin surface = legacy Rest/Routes.php lines 178-181 (singular `hero`
// prefix: PATCH change-status, PATCH {id}/toggle-active, apiResource); storefront = routes/api.php line 82.

use App\Enums\Permission as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\Cms\Models\Hero;
use Modules\Users\Models\User;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('heroes');
});

function heroAdmin(array $permissions = []): User
{
    $user = User::factory()->create(['type' => 'admin']);
    foreach ($permissions as $p) {
        Permission::findOrCreate($p, 'api');
        $user->givePermissionTo($p);
    }
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function heroMake(array $overrides = []): Hero
{
    return Hero::create(array_merge([
        'type' => 'image',
        'description' => ['en' => 'Welcome', 'ar' => 'أهلا'],
        'is_active' => false,
    ], $overrides));
}

// ---- auth + permissions ----

it('rejects every admin hero route without a token', function () {
    $this->getJson('/api/v1/hero')->assertUnauthorized();
    $this->postJson('/api/v1/hero', [])->assertUnauthorized();
    $this->getJson('/api/v1/hero/1')->assertUnauthorized();
    $this->putJson('/api/v1/hero/1', [])->assertUnauthorized();
    $this->deleteJson('/api/v1/hero/1')->assertUnauthorized();
    $this->patchJson('/api/v1/hero/change-status', [])->assertUnauthorized();
    $this->patchJson('/api/v1/hero/1/toggle-active')->assertUnauthorized();
});

it('gates each hero route on its own legacy permission', function (string $method, string $uri, string $permission) {
    heroAdmin();
    expect($this->json($method, $uri)->status())->toBe(403);

    heroAdmin([$permission]);
    expect($this->json($method, $uri, [])->status())->not->toBe(403);
})->with([
    ['GET', '/api/v1/hero', P::VIEW_HERO],
    ['POST', '/api/v1/hero', P::CREATE_HERO],
    ['GET', '/api/v1/hero/1', P::VIEW_HERO],
    ['PUT', '/api/v1/hero/1', P::UPDATE_HERO],
    ['DELETE', '/api/v1/hero/1', P::DELETE_HERO],
    ['PATCH', '/api/v1/hero/change-status', P::UPDATE_HERO],
    ['PATCH', '/api/v1/hero/1/toggle-active', P::UPDATE_HERO],
]);

// ---- index ----

it('lists heroes active-first then newest, with filters and a clamped limit', function () {
    heroAdmin([P::VIEW_HERO]);
    $old = heroMake(['is_active' => false]);
    $video = heroMake(['type' => 'video', 'is_active' => false]);
    $active = heroMake(['is_active' => true]);

    $all = $this->getJson('/api/v1/hero')->assertOk();
    expect($all->json('data.data.*.id'))->toBe([$active->id, $video->id, $old->id])
        ->and($all->json('data'))->toHaveKeys(['data', 'page', 'current_page', 'from', 'to', 'last_page', 'path', 'per_page', 'total', 'next_page_url', 'prev_page_url', 'last_page_url', 'first_page_url']);

    $this->getJson('/api/v1/hero?is_active=1')->assertOk()->assertJsonCount(1, 'data.data');
    $this->getJson('/api/v1/hero?active=false')->assertOk()->assertJsonCount(2, 'data.data');
    $this->getJson('/api/v1/hero?type=video')->assertOk()->assertJsonCount(1, 'data.data');
    $this->getJson('/api/v1/hero?per_page=0')->assertOk()->assertJsonPath('data.per_page', 1);
});

// ---- store ----

it('creates an image hero returning 201 and deactivating the previous active hero', function () {
    heroAdmin([P::CREATE_HERO]);
    $previous = heroMake(['is_active' => true]);

    $response = $this->post('/api/v1/hero', [
        'type' => 'image',
        'description' => json_encode(['en' => 'New', 'ar' => 'جديد']),
        'media' => UploadedFile::fake()->image('hero.png'),
    ], ['Accept' => 'application/json'])->assertCreated();

    $hero = Hero::query()->latest('id')->first();
    expect($hero->is_active)->toBeTrue()
        ->and($previous->fresh()->is_active)->toBeFalse()
        ->and($hero->getFirstMedia(Hero::COLLECTION_IMAGE))->not->toBeNull()
        ->and($response->json('data.description'))->toEqual(['en' => 'New', 'ar' => 'جديد'])
        ->and($response->json('data.media.collection_name'))->toBe('hero-image');
});

it('wraps a plain string description into both locales', function () {
    heroAdmin([P::CREATE_HERO]);

    $this->post('/api/v1/hero', [
        'type' => 'image',
        'description' => 'Same text',
        'is_active' => 'false',
        'media' => UploadedFile::fake()->image('hero.png'),
    ], ['Accept' => 'application/json'])->assertCreated();

    $hero = Hero::query()->sole();
    expect($hero->getTranslations('description'))->toEqual(['en' => 'Same text', 'ar' => 'Same text'])
        ->and($hero->is_active)->toBeFalse();
});

it('rejects invalid hero payloads', function (array $payload, string $field) {
    heroAdmin([P::CREATE_HERO]);
    $this->post('/api/v1/hero', $payload, ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'type missing' => [[], 'type'],
    'bad type' => [['type' => 'gif'], 'type'],
    'media missing' => [['type' => 'image'], 'media'],
]);

it('rejects a non-video file for a video hero', function () {
    heroAdmin([P::CREATE_HERO]);
    $this->post('/api/v1/hero', [
        'type' => 'video',
        'media' => UploadedFile::fake()->image('not-video.png'),
    ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('media');
});

// ---- show / update / destroy ----

it('shows a hero with the translation map, 404 when missing', function () {
    heroAdmin([P::VIEW_HERO]);
    $hero = heroMake();

    $response = $this->getJson("/api/v1/hero/{$hero->id}")->assertOk();
    expect($response->json('data.description'))->toEqual(['en' => 'Welcome', 'ar' => 'أهلا'])
        ->and($response->json('data.description_translations'))->toEqual(['en' => 'Welcome', 'ar' => 'أهلا'])
        ->and($response->json('data.media'))->toBeNull();

    $this->getJson('/api/v1/hero/999')->assertNotFound();
});

it('updates description and activation, deactivating others, and 404s when missing', function () {
    heroAdmin([P::UPDATE_HERO]);
    $other = heroMake(['is_active' => true]);
    $hero = heroMake(['is_active' => false]);

    $this->putJson("/api/v1/hero/{$hero->id}", [
        'description' => ['en' => 'Changed'],
        'is_active' => true,
    ])->assertOk();

    expect($hero->fresh()->getTranslation('description', 'en'))->toBe('Changed')
        ->and($hero->fresh()->is_active)->toBeTrue()
        ->and($other->fresh()->is_active)->toBeFalse();

    $this->putJson('/api/v1/hero/999', ['is_active' => true])->assertNotFound();
});

it('requires media when the type changes on update', function () {
    heroAdmin([P::UPDATE_HERO]);
    $hero = heroMake(['type' => 'image']);

    $this->putJson("/api/v1/hero/{$hero->id}", ['type' => 'video'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('media');
});

it('deletes a hero and its media', function () {
    heroAdmin([P::DELETE_HERO]);
    $hero = heroMake();

    $this->deleteJson("/api/v1/hero/{$hero->id}")->assertOk();

    expect(Hero::query()->find($hero->id))->toBeNull();
    $this->deleteJson("/api/v1/hero/{$hero->id}")->assertNotFound();
});

// ---- status ----

it('toggles activation and deactivates the other heroes when turning on', function () {
    heroAdmin([P::UPDATE_HERO]);
    $active = heroMake(['is_active' => true]);
    $hero = heroMake(['is_active' => false]);

    $this->patchJson("/api/v1/hero/{$hero->id}/toggle-active")->assertOk();
    expect($hero->fresh()->is_active)->toBeTrue()
        ->and($active->fresh()->is_active)->toBeFalse();

    $this->patchJson("/api/v1/hero/{$hero->id}/toggle-active")->assertOk();
    expect($hero->fresh()->is_active)->toBeFalse();

    $this->patchJson('/api/v1/hero/999/toggle-active')->assertNotFound();
});

it('change-status sets an explicit state from is_active or status, else toggles', function () {
    heroAdmin([P::UPDATE_HERO]);
    $hero = heroMake(['is_active' => false]);

    $this->patchJson('/api/v1/hero/change-status', ['id' => $hero->id, 'is_active' => true])->assertOk();
    expect($hero->fresh()->is_active)->toBeTrue();

    $this->patchJson('/api/v1/hero/change-status', ['id' => $hero->id, 'status' => false])->assertOk();
    expect($hero->fresh()->is_active)->toBeFalse();

    $this->patchJson('/api/v1/hero/change-status', ['id' => $hero->id])->assertOk();
    expect($hero->fresh()->is_active)->toBeTrue();

    $this->patchJson('/api/v1/hero/change-status', ['id' => 999])->assertUnprocessable();
});

// ---- storefront ----

it('serves the newest active hero on the storefront, null when none', function () {
    $this->getJson('/api/v1/general/hero')->assertOk()->assertJsonPath('data', null);

    heroMake(['is_active' => true, 'description' => ['en' => 'Older', 'ar' => 'أقدم']]);
    $newest = heroMake(['is_active' => true, 'description' => ['en' => 'Newest', 'ar' => 'الأحدث']]);
    heroMake(['is_active' => false]);

    $response = $this->getJson('/api/v1/general/hero')->assertOk();
    expect($response->json('data.id'))->toBe($newest->id)
        ->and($response->json('data'))->toHaveKeys(['id', 'type', 'description', 'is_active', 'media'])
        ->and($response->json('data.description'))->toBeString();
});

it('flushes the hero cache through the observer when a hero changes', function () {
    $hero = heroMake(['is_active' => true]);
    $this->getJson('/api/v1/general/hero')->assertOk()->assertJsonPath('data.id', $hero->id);

    $hero->update(['is_active' => false]);

    $this->getJson('/api/v1/general/hero')->assertOk()->assertJsonPath('data', null);
});
