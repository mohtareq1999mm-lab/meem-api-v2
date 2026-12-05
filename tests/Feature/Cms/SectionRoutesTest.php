<?php

// M6: sections + section-types parity port. Legacy Rest/Routes.php lines 368-374.

use App\Enums\Permission as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\Cms\Models\Section;
use Modules\Cms\Models\SectionType;
use Modules\Cms\Models\SectionTypeSetting;
use Modules\Users\Models\User;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function secAdmin(array $permissions = []): User
{
    $user = User::factory()->create(['type' => 'admin']);
    foreach ($permissions as $p) {
        Permission::findOrCreate($p, 'api');
        $user->givePermissionTo($p);
    }
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function secType(string $type = 'banners', array $front = [], array $back = []): SectionType
{
    $t = SectionType::firstOrCreate(['type' => $type]);
    SectionTypeSetting::create(['section_type_id' => $t->id, 'setting_key' => 'front', 'value' => $front]);
    SectionTypeSetting::create(['section_type_id' => $t->id, 'setting_key' => 'back', 'value' => $back]);

    return $t;
}

function secMake(string $type = 'banners', array $o = []): Section
{
    return Section::create(array_merge([
        'type' => $type,
        'title' => ['en' => 'Title', 'ar' => 'عنوان'],
        'endpoint' => 'general/'.$type,
    ], $o));
}

it('rejects section routes without a token', function () {
    $this->getJson('/api/v1/sections')->assertUnauthorized();
    $this->getJson('/api/v1/section-types')->assertUnauthorized();
    $this->getJson('/api/v1/section-types/banners/settings')->assertUnauthorized();
});

it('gates routes on their legacy permissions', function (string $method, string $uri, string $permission) {
    // Route-model binding runs before controller middleware, so the section must exist.
    $uri = str_replace('/sections/1', '/sections/'.secMake()->id, $uri);

    secAdmin();
    expect($this->json($method, $uri)->status())->toBe(403);

    secAdmin([$permission]);
    expect($this->json($method, $uri, [])->status())->not->toBe(403);
})->with([
    ['GET', '/api/v1/sections', P::VIEW_SECTIONS],
    ['GET', '/api/v1/sections/types', P::VIEW_SECTIONS],
    ['POST', '/api/v1/sections', P::CREATE_SECTIONS],
    ['PUT', '/api/v1/sections/reorder', P::UPDATE_SECTIONS],
    ['PATCH', '/api/v1/sections/1/toggle-active', P::UPDATE_SECTIONS],
    ['DELETE', '/api/v1/sections/1', P::DELETE_SECTIONS],
    ['GET', '/api/v1/section-types', P::VIEW_SECTION_TYPES],
    ['GET', '/api/v1/section-types/banners/settings', P::VIEW_SECTION_TYPES],
    ['PUT', '/api/v1/section-types/banners/settings', P::UPDATE_SECTION_TYPES],
]);

it('creates a section with 200, default endpoint and type settings fallback', function () {
    secAdmin([P::CREATE_SECTIONS]);
    secType('banners', ['autoplay' => true], ['slug' => 'x']);

    $r = $this->postJson('/api/v1/sections', ['type' => 'banners', 'title' => ['en' => 'Hi', 'ar' => 'أهلا']])->assertOk();

    expect($r->json('data.type'))->toBe('banners')
        ->and($r->json('data.setting'))->toEqual(['front' => ['autoplay' => true], 'back' => ['slug' => 'x']])
        ->and($r->json('data.endpoint'))->toBe('general/banners?slug=x')
        ->and(Section::sole()->endpoint)->toBe('general/banners');
});

it('registers the hero type on demand and defaults its title', function () {
    secAdmin([P::CREATE_SECTIONS]);

    $this->postJson('/api/v1/sections', ['type' => 'hero'])->assertOk();

    $hero = SectionType::where('type', 'hero')->firstOrFail();
    expect($hero->settings()->where('setting_key', 'front')->first()->value)->toEqual(['autoplay' => true, 'loop' => true, 'muted' => true])
        ->and(Section::sole()->getTranslation('title', 'en'))->toBe('Hero');
});

it('validates store payloads and the with_product slug rule', function () {
    secAdmin([P::CREATE_SECTIONS]);
    secType('banners');

    $this->postJson('/api/v1/sections', ['type' => 'nope', 'title' => ['en' => 'a']])->assertUnprocessable()->assertJsonValidationErrors('type');
    $this->postJson('/api/v1/sections', ['type' => 'banners'])->assertUnprocessable()->assertJsonValidationErrors('title');
    $this->postJson('/api/v1/sections', [
        'type' => 'banners', 'title' => ['en' => 'a'], 'with_product' => true, 'setting' => ['back' => ['limit' => 3]],
    ])->assertUnprocessable()->assertJsonValidationErrors('setting.back');
});

it('lists ordered, shows, updates, toggles and deletes', function () {
    secAdmin([P::VIEW_SECTIONS, P::UPDATE_SECTIONS, P::DELETE_SECTIONS]);
    secType('banners');
    $a = secMake();
    $b = secMake();

    expect($this->getJson('/api/v1/sections')->assertOk()->json('data.*.id'))->toBe([$a->id, $b->id]);
    $this->getJson("/api/v1/sections/{$a->id}")->assertOk()->assertJsonPath('data.id', $a->id);

    $this->putJson("/api/v1/sections/{$a->id}", ['title_visible' => false])->assertOk()->assertJsonPath('data.title', null);

    $this->patchJson("/api/v1/sections/{$a->id}/toggle-active")->assertOk()->assertJsonPath('data.is_active', false);

    $this->deleteJson("/api/v1/sections/{$a->id}")->assertOk();
    expect(Section::count())->toBe(1);
});

it('reorders sections and validates ids', function () {
    secAdmin([P::UPDATE_SECTIONS]);
    secType('banners');
    $a = secMake();
    $b = secMake();

    $this->putJson('/api/v1/sections/reorder', ['sections' => [$b->id, $a->id]])->assertOk();
    expect(Section::ordered()->pluck('id')->all())->toBe([$b->id, $a->id]);

    $this->putJson('/api/v1/sections/reorder', ['sections' => [999]])->assertUnprocessable();
    $this->putJson('/api/v1/sections/reorder', ['sections' => [$a->id, $a->id]])->assertUnprocessable();
});

it('lists unique section type names including hero', function () {
    secAdmin([P::VIEW_SECTIONS, P::VIEW_SECTION_TYPES]);
    secType('banners');

    $types = $this->getJson('/api/v1/sections/types')->assertOk()->json('data');
    expect(array_values($types))->toContain('banners', 'hero');

    expect(array_values($this->getJson('/api/v1/section-types')->assertOk()->json('data')))->toContain('banners', 'hero');
});

it('shows section type settings by name and by numeric id, 404 when unknown', function () {
    secAdmin([P::VIEW_SECTION_TYPES]);
    $t = secType('banners', ['a' => 1], ['b' => 2]);

    $this->getJson('/api/v1/section-types/banners')->assertOk()->assertJsonPath('data', ['front' => ['a' => 1], 'back' => ['b' => 2]]);
    $this->getJson("/api/v1/section-types/{$t->id}")->assertOk()->assertJsonPath('data.front', ['a' => 1]);
    $this->getJson('/api/v1/section-types/banners/settings')->assertOk()->assertJsonPath('data.back', ['b' => 2]);
    $this->getJson('/api/v1/section-types/ghost')->assertNotFound();
    $this->getJson('/api/v1/section-types/ghost/settings')->assertNotFound();
});

it('replaces settings on post, put and patch and leaves absent keys deleted', function (string $method) {
    secAdmin([P::UPDATE_SECTION_TYPES]);
    $t = secType('banners', ['a' => 1], ['b' => 2]);

    $this->json($method, '/api/v1/section-types/banners/settings', ['front' => ['z' => 9]])
        ->assertOk()
        ->assertJsonPath('data', ['front' => ['z' => 9], 'back' => []]);

    expect($t->settings()->count())->toBe(1);
})->with(['POST', 'PUT', 'PATCH']);

it('rejects non-array settings and 404s unknown type on update', function () {
    secAdmin([P::UPDATE_SECTION_TYPES]);
    secType('banners');

    $this->putJson('/api/v1/section-types/banners/settings', ['front' => 'x'])->assertUnprocessable();
    $this->putJson('/api/v1/section-types/ghost/settings', [])->assertNotFound();
});

it('does not route section-type store, update or destroy', function () {
    secAdmin([P::CREATE_SECTION_TYPES, P::UPDATE_SECTION_TYPES, P::DELETE_SECTION_TYPES]);

    expect($this->postJson('/api/v1/section-types', ['type' => 'x'])->status())->toBe(405)
        ->and($this->deleteJson('/api/v1/section-types/1')->status())->toBe(405);
});
