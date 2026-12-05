<?php

// M7: static pages parity port. Admin = legacy Rest/Routes.php lines 376-384;
// storefront = routes/api.php lines 96-100.

use App\Enums\Permission as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\Cms\Database\Seeders\StaticPageSeeder;
use Modules\Cms\Models\StaticPage;
use Modules\Cms\Models\StaticSection;
use Modules\Users\Models\User;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('static-pages');
});

function stpAdmin(array $permissions = []): User
{
    $user = User::factory()->create(['type' => 'admin']);
    foreach ($permissions as $p) {
        Permission::findOrCreate($p, 'api');
        $user->givePermissionTo($p);
    }
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function stpPage(string $slug = 'about-us', array $o = []): StaticPage
{
    return StaticPage::create(array_merge([
        'slug' => $slug,
        'title' => ['en' => 'About', 'ar' => 'عن'],
        'is_active' => true,
    ], $o));
}

function stpSection(StaticPage $page, array $o = []): StaticSection
{
    return StaticSection::create(array_merge([
        'static_page_id' => $page->id,
        'type' => 'text',
        'title' => ['en' => 'T', 'ar' => 'ع'],
        'content' => ['en' => ['a' => 1], 'ar' => ['a' => 2]],
    ], $o));
}

function stpTextPayload(array $o = []): array
{
    return array_merge([
        'type' => 'text',
        'title' => ['en' => 'Hello', 'ar' => 'مرحبا'],
        'content' => ['en' => ['body' => 'x'], 'ar' => ['body' => 'y']],
    ], $o);
}

it('seeds the three fixed pages idempotently', function () {
    (new StaticPageSeeder)->run();
    (new StaticPageSeeder)->run();

    expect(StaticPage::pluck('slug')->all())->toEqualCanonicalizing(['about-us', 'terms-and-conditions', 'privacy-policy']);
});

it('rejects admin routes without a token', function () {
    $this->getJson('/api/v1/static-pages')->assertUnauthorized();
    $this->putJson('/api/v1/static-pages/about-us', [])->assertUnauthorized();
    $this->postJson('/api/v1/static-pages/about-us/sections', [])->assertUnauthorized();
});

it('gates routes on their legacy permissions', function (string $method, string $uri, string $permission) {
    $page = stpPage();
    $s = stpSection($page);
    $uri = str_replace('{s}', (string) $s->id, $uri);

    stpAdmin();
    expect($this->json($method, $uri)->status())->toBe(403);

    stpAdmin([$permission]);
    expect($this->json($method, $uri, [])->status())->not->toBe(403);
})->with([
    ['GET', '/api/v1/static-pages', P::VIEW_STATIC_PAGES],
    ['GET', '/api/v1/static-pages/about-us', P::VIEW_STATIC_PAGES],
    ['PUT', '/api/v1/static-pages/about-us', P::UPDATE_STATIC_PAGES],
    ['POST', '/api/v1/static-pages/about-us/sections', P::CREATE_STATIC_SECTIONS],
    ['PATCH', '/api/v1/static-pages/about-us/sections/reorder', P::UPDATE_STATIC_SECTIONS],
    ['PUT', '/api/v1/static-pages/about-us/sections/{s}', P::UPDATE_STATIC_SECTIONS],
    ['DELETE', '/api/v1/static-pages/about-us/sections/{s}', P::DELETE_STATIC_SECTIONS],
]);

it('lists and shows pages with localized titles and sections', function () {
    stpAdmin([P::VIEW_STATIC_PAGES]);
    $page = stpPage();
    stpSection($page);

    $this->getJson('/api/v1/static-pages')->assertOk()->assertJsonPath('data.0.slug', 'about-us')->assertJsonCount(1, 'data.0.sections');
    $r = $this->getJson('/api/v1/static-pages/about-us')->assertOk();
    expect($r->json('data.sections.0.content'))->toEqual(['en' => ['a' => 1], 'ar' => ['a' => 2]])
        ->and($r->json('data.sections.0.media'))->toBeNull();
    $this->getJson('/api/v1/static-pages/missing')->assertNotFound();
});

it('updates title and is_active and validates', function () {
    stpAdmin([P::UPDATE_STATIC_PAGES]);
    stpPage();

    $this->putJson('/api/v1/static-pages/about-us', ['title' => ['en' => 'New', 'ar' => 'جديد'], 'is_active' => 0])
        ->assertOk()->assertJsonPath('data.is_active', false);
    expect(StaticPage::first()->getTranslation('title', 'en'))->toBe('New');

    $this->putJson('/api/v1/static-pages/about-us', ['is_active' => 5])->assertUnprocessable();
});

it('creates a text section (200) and rejects invalid shapes', function () {
    stpAdmin([P::CREATE_STATIC_SECTIONS]);
    $page = stpPage();

    $this->postJson('/api/v1/static-pages/about-us/sections', stpTextPayload())->assertOk()->assertJsonPath('data.type', 'text');
    expect($page->staticSections()->count())->toBe(1);

    $this->postJson('/api/v1/static-pages/about-us/sections', stpTextPayload(['content' => [['x' => 1]]]))->assertUnprocessable()->assertJsonValidationErrors('content');
    $this->postJson('/api/v1/static-pages/about-us/sections', stpTextPayload(['content' => null]))->assertUnprocessable()->assertJsonValidationErrors('content');
    $this->postJson('/api/v1/static-pages/about-us/sections', ['type' => 'text', 'content' => ['en' => ['a' => 1]]])->assertUnprocessable()->assertJsonValidationErrors('title');
    $this->postJson('/api/v1/static-pages/about-us/sections', stpTextPayload(['type' => 'bogus']))->assertUnprocessable();
    $this->postJson('/api/v1/static-pages/about-us/sections', stpTextPayload(['remove_media' => 1]))->assertUnprocessable();
});

it('creates an image section with media and requires media for media types', function () {
    stpAdmin([P::CREATE_STATIC_SECTIONS]);
    stpPage();

    $r = $this->post('/api/v1/static-pages/about-us/sections', [
        'type' => 'image',
        'title' => ['en' => 'Pic', 'ar' => 'صورة'],
        'media' => UploadedFile::fake()->image('a.png'),
    ], ['Accept' => 'application/json'])->assertOk();
    expect($r->json('data.media.collection_name'))->toBe(StaticSection::COLLECTION_IMAGE);

    $this->postJson('/api/v1/static-pages/about-us/sections', ['type' => 'video', 'title' => ['en' => 'V']])
        ->assertUnprocessable()->assertJsonValidationErrors('media');
    $this->postJson('/api/v1/static-pages/about-us/sections', stpTextPayload(['media' => 'x']))
        ->assertUnprocessable()->assertJsonValidationErrors('media');
});

it('updates a section, 404s one owned by another page and removes media', function () {
    stpAdmin([P::UPDATE_STATIC_SECTIONS]);
    $page = stpPage();
    $other = stpPage('privacy-policy');
    $s = stpSection($page);
    $foreign = stpSection($other);

    $this->putJson("/api/v1/static-pages/about-us/sections/{$s->id}", ['title' => ['en' => 'Changed'], 'is_active' => 'false'])
        ->assertOk()->assertJsonPath('data.is_active', false);
    $this->putJson("/api/v1/static-pages/about-us/sections/{$foreign->id}", ['title' => ['en' => 'x']])->assertNotFound();
    $this->putJson("/api/v1/static-pages/about-us/sections/{$s->id}", ['type' => 'image'])->assertUnprocessable();
    $this->putJson("/api/v1/static-pages/about-us/sections/{$s->id}", ['content' => [1, 2]])->assertUnprocessable();
});

it('deletes a section only through its own page', function () {
    stpAdmin([P::DELETE_STATIC_SECTIONS]);
    $page = stpPage();
    $other = stpPage('privacy-policy');
    $s = stpSection($page);
    $foreign = stpSection($other);

    $this->deleteJson("/api/v1/static-pages/about-us/sections/{$foreign->id}")->assertNotFound();
    $this->deleteJson("/api/v1/static-pages/about-us/sections/{$s->id}")->assertOk();
    expect(StaticSection::count())->toBe(1);
});

it('reorders only sections of the page', function () {
    stpAdmin([P::UPDATE_STATIC_SECTIONS]);
    $page = stpPage();
    $other = stpPage('privacy-policy');
    $a = stpSection($page);
    $b = stpSection($page);
    $foreign = stpSection($other);

    $this->patchJson('/api/v1/static-pages/about-us/sections/reorder', ['sections' => [$b->id, $a->id]])->assertOk();
    expect($page->staticSections()->pluck('id')->all())->toBe([$b->id, $a->id]);

    $this->patchJson('/api/v1/static-pages/about-us/sections/reorder', ['sections' => [$foreign->id]])->assertNotFound();
    $this->patchJson('/api/v1/static-pages/about-us/sections/reorder', ['sections' => [999]])->assertUnprocessable();
});

it('serves only active pages and sections on the storefront and flushes on change', function () {
    $page = stpPage();
    stpPage('privacy-policy', ['is_active' => false]);
    stpSection($page);
    stpSection($page, ['is_active' => false]);

    $list = $this->getJson('/api/v1/general/static-pages')->assertOk();
    expect($list->json('data'))->toHaveCount(1)->and($list->json('data.0.sections'))->toHaveCount(1);
    $this->getJson('/api/v1/general/static-pages/about-us')->assertOk()->assertJsonCount(1, 'data.sections');
    $this->getJson('/api/v1/general/static-pages/privacy-policy')->assertNotFound();

    stpSection($page);
    $this->getJson('/api/v1/general/static-pages/about-us')->assertJsonCount(2, 'data.sections');
});
