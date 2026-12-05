<?php

// M5: content-pages parity port. Admin = legacy Rest/Routes.php lines 365-367;
// storefront = routes/api.php lines 92-95.

use App\Enums\Permission as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\Cms\Models\ContentPage;
use Modules\Cms\Models\Section;
use Modules\Cms\Models\SectionType;
use Modules\Users\Models\User;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function cpAdmin(array $permissions = []): User
{
    $user = User::factory()->create(['type' => 'admin']);
    foreach ($permissions as $p) {
        Permission::findOrCreate($p, 'api');
        $user->givePermissionTo($p);
    }
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function cpMake(string $en = 'Home', array $o = []): ContentPage
{
    return ContentPage::create(array_merge([
        'title' => ['en' => $en, 'ar' => 'ع'.$en],
        'slug' => str($en)->slug()->toString(),
        'is_active' => true,
    ], $o));
}

function cpSection(array $o = []): Section
{
    SectionType::firstOrCreate(['type' => 'banners']);

    return Section::create(array_merge([
        'type' => 'banners',
        'title' => ['en' => 'S', 'ar' => 'س'],
        'endpoint' => 'general/banners',
    ], $o));
}

it('rejects admin routes without a token', function () {
    $this->getJson('/api/v1/content-pages')->assertUnauthorized();
    $this->postJson('/api/v1/content-pages/1/attach-sections', [])->assertUnauthorized();
});

it('gates routes on legacy permissions', function (string $method, string $uri, string $permission) {
    $uri = str_replace('/content-pages/1', '/content-pages/'.cpMake()->id, $uri);

    cpAdmin();
    expect($this->json($method, $uri)->status())->toBe(403);

    cpAdmin([$permission]);
    expect($this->json($method, $uri, [])->status())->not->toBe(403);
})->with([
    ['GET', '/api/v1/content-pages', P::VIEW_CONTENT_PAGES],
    ['GET', '/api/v1/content-pages/1', P::VIEW_CONTENT_PAGES],
    ['POST', '/api/v1/content-pages', P::CREATE_CONTENT_PAGES],
    ['PUT', '/api/v1/content-pages/1', P::UPDATE_CONTENT_PAGES],
    ['POST', '/api/v1/content-pages/1/attach-sections', P::UPDATE_CONTENT_PAGES],
    ['PATCH', '/api/v1/content-pages/1/toggle-active', P::UPDATE_CONTENT_PAGES],
    ['DELETE', '/api/v1/content-pages/1', P::DELETE_CONTENT_PAGES],
]);

it('creates a page with 201, slug from the English title and validates', function () {
    cpAdmin([P::CREATE_CONTENT_PAGES]);

    $r = $this->postJson('/api/v1/content-pages', ['title' => ['en' => 'About Us', 'ar' => 'من نحن']])->assertCreated();
    expect($r->json('data.slug'))->toBe('about-us')->and($r->json('data.is_active'))->toBeTrue();

    $this->postJson('/api/v1/content-pages', ['title' => ['en' => 'About Us']])->assertUnprocessable();
    $this->postJson('/api/v1/content-pages', ['title' => ['ar' => 'x']])->assertUnprocessable()->assertJsonValidationErrors('title.en');
    $this->postJson('/api/v1/content-pages', ['title' => ['en' => str_repeat('a', 31)]])->assertUnprocessable();
});

it('lists, shows with sections, updates and 404s a missing update', function () {
    cpAdmin([P::VIEW_CONTENT_PAGES, P::UPDATE_CONTENT_PAGES]);
    $page = cpMake();
    cpSection(['content_page_id' => $page->id]);

    $this->getJson('/api/v1/content-pages')->assertOk()->assertJsonPath('data.0.sections.0.type', 'banners');
    $this->getJson("/api/v1/content-pages/{$page->id}")->assertOk()->assertJsonPath('data.slug', 'home');

    $this->putJson("/api/v1/content-pages/{$page->id}", ['is_active' => 0])->assertOk()->assertJsonPath('data.is_active', false);
    $this->putJson('/api/v1/content-pages/999', ['is_active' => 0])->assertNotFound();
    $this->putJson("/api/v1/content-pages/{$page->id}", ['title' => ['en' => 'Home']])->assertOk();
    cpMake('Other');
    $this->putJson("/api/v1/content-pages/{$page->id}", ['title' => ['en' => 'Other']])->assertUnprocessable();
});

it('toggles and deletes, nulling section links', function () {
    cpAdmin([P::UPDATE_CONTENT_PAGES, P::DELETE_CONTENT_PAGES]);
    $page = cpMake();
    $s = cpSection(['content_page_id' => $page->id]);

    $this->patchJson("/api/v1/content-pages/{$page->id}/toggle-active")->assertOk()->assertJsonPath('data.is_active', false);
    $this->deleteJson("/api/v1/content-pages/{$page->id}")->assertOk();

    expect(ContentPage::count())->toBe(0)->and($s->fresh()->content_page_id)->toBeNull();
});

it('attaches sections and detaches all on an empty list', function () {
    cpAdmin([P::UPDATE_CONTENT_PAGES]);
    $page = cpMake();
    $a = cpSection();
    $b = cpSection();

    $r = $this->postJson("/api/v1/content-pages/{$page->id}/attach-sections", ['sections' => [$a->id, $b->id]])->assertOk();
    expect($r->json('data.sections'))->toHaveCount(2);

    $this->postJson("/api/v1/content-pages/{$page->id}/attach-sections", ['sections' => [999]])->assertUnprocessable();
    $this->postJson("/api/v1/content-pages/{$page->id}/attach-sections", ['sections' => []])->assertOk()->assertJsonMissingPath('data.sections');
    expect(Section::whereNotNull('content_page_id')->count())->toBe(0);
});

it('serves only active pages and active sections on the storefront', function () {
    $page = cpMake();
    cpMake('Hidden', ['is_active' => false]);
    cpSection(['content_page_id' => $page->id]);
    cpSection(['content_page_id' => $page->id, 'is_active' => false]);

    $list = $this->getJson('/api/v1/general/content-pages')->assertOk();
    expect($list->json('data'))->toHaveCount(1)->and($list->json('data.0.sections'))->toHaveCount(1);

    $this->getJson('/api/v1/general/content-pages/home')->assertOk()->assertJsonPath('data.slug', 'home');
    $this->getJson('/api/v1/general/content-pages/hidden')->assertNotFound();
});

it('flushes the storefront cache when a page changes', function () {
    $page = cpMake();
    $this->getJson('/api/v1/general/content-pages/home')->assertOk()->assertJsonPath('data.title', 'عHome');

    $page->update(['title' => ['en' => 'Home2', 'ar' => 'عHome2']]);
    $this->getJson('/api/v1/general/content-pages/home')->assertJsonPath('data.title', 'عHome2');
});
