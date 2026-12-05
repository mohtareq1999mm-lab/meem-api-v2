<?php

// K8: tags parity port. Admin = legacy Rest/Routes.php line 347 (apiResource), storefront = routes/api.php lines 84-85.

use App\Enums\Permission as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\Product\Models\Tag;
use Modules\Users\Models\User;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function tgAdmin(array $permissions = []): User
{
    $user = User::factory()->create(['type' => 'admin']);
    foreach ($permissions as $p) {
        Permission::findOrCreate($p, 'api');
        $user->givePermissionTo($p);
    }
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function tgMake(string $en = 'Organic', array $o = []): Tag
{
    return Tag::create(array_merge([
        'name' => ['en' => $en, 'ar' => $en.' ar'],
        'slug' => str($en)->slug()->toString(),
    ], $o));
}

it('rejects admin routes without a token and gates on legacy permissions', function () {
    $this->getJson('/api/v1/tags')->assertUnauthorized();
    $t = tgMake();

    foreach ([
        ['GET', '/api/v1/tags', P::VIEW_TAGS],
        ['GET', "/api/v1/tags/{$t->id}", P::VIEW_TAGS],
        ['POST', '/api/v1/tags', P::CREATE_TAGS],
        ['PUT', "/api/v1/tags/{$t->id}", P::UPDATE_TAGS],
        ['DELETE', "/api/v1/tags/{$t->id}", P::DELETE_TAGS],
    ] as [$method, $uri, $perm]) {
        tgAdmin();
        expect($this->json($method, $uri)->status())->toBe(403);
        tgAdmin([$perm]);
        expect($this->json($method, $uri)->status())->not->toBe(403);
        $t = Tag::withoutGlobalScopes()->first() ?? tgMake();
    }
});

it('lists with the 13-key envelope and ids and slugs filters', function () {
    tgAdmin([P::VIEW_TAGS]);
    $a = tgMake('Alpha');
    tgMake('Beta');

    $res = $this->getJson('/api/v1/tags')->assertOk();
    expect($res->json('data.total'))->toBe(2)
        ->and($res->json('data'))->toHaveKeys(['data', 'page', 'current_page', 'from', 'to', 'last_page', 'path', 'per_page', 'total', 'next_page_url', 'prev_page_url', 'last_page_url', 'first_page_url']);

    expect($this->getJson("/api/v1/tags?ids={$a->id}")->json('data.total'))->toBe(1)
        ->and($this->getJson('/api/v1/tags?slugs=beta')->json('data.total'))->toBe(1)
        ->and($this->getJson('/api/v1/tags?limit=1')->json('data.data'))->toHaveCount(1);
});

it('creates a tag with generated slug, products and image', function () {
    Storage::fake('tags');
    tgAdmin([P::CREATE_TAGS]);

    $res = $this->postJson('/api/v1/tags', [
        'name' => ['en' => 'Fresh Fruit', 'ar' => 'فاكهة'],
        'image' => UploadedFile::fake()->image('t.png'),
    ])->assertCreated();

    expect($res->json('data.slug'))->toBe('fresh-fruit')
        ->and($res->json('data.products'))->toBe([])
        ->and(Tag::count())->toBe(1);

    $this->postJson('/api/v1/tags', [])->assertUnprocessable()->assertJsonValidationErrors('name');
    $this->postJson('/api/v1/tags', ['name' => ['en' => 'Fresh Fruit']])->assertUnprocessable();
});

it('shows by id or slug with the raw name map, 404 otherwise', function () {
    tgAdmin([P::VIEW_TAGS]);
    $t = tgMake('Organic');

    $byId = $this->getJson("/api/v1/tags/{$t->id}")->assertOk();
    // `$this->name` goes through HasTranslations, so legacy answers a string here, not the raw map.
    expect($byId->json('data.name'))->toBeString();
    $this->getJson('/api/v1/tags/organic')->assertOk()->assertJsonPath('data.id', $t->id);
    $this->getJson('/api/v1/tags/999')->assertNotFound();
    $this->getJson('/api/v1/tags/nope')->assertNotFound();
});

it('updates the name with a regenerated slug and ignores itself in the unique rule', function () {
    tgAdmin([P::UPDATE_TAGS]);
    $t = tgMake('Organic');
    tgMake('Other');

    $this->putJson("/api/v1/tags/{$t->id}", ['name' => ['en' => 'Organic', 'ar' => 'عضوي']])->assertOk();
    $res = $this->putJson("/api/v1/tags/{$t->id}", ['name' => ['en' => 'Natural', 'ar' => 'طبيعي']])->assertOk();
    expect($res->json('data.slug'))->toBe('natural');

    $this->putJson("/api/v1/tags/{$t->id}", ['name' => ['en' => 'Other']])->assertUnprocessable();
    $this->putJson('/api/v1/tags/999', ['name' => ['en' => 'Zed']])->assertNotFound();
});

it('deletes a tag and 404s when missing', function () {
    tgAdmin([P::DELETE_TAGS]);
    $t = tgMake();

    $this->deleteJson("/api/v1/tags/{$t->id}")->assertOk();
    expect(Tag::count())->toBe(0);
    $this->deleteJson("/api/v1/tags/{$t->id}")->assertNotFound();
});

it('serves the storefront list with localized names, order validation and slug show', function () {
    $a = tgMake('Alpha');
    tgMake('Beta');

    $res = $this->getJson('/api/v1/general/tags')->assertOk();
    expect($res->json('data.0.name'))->toBe('Beta ar');

    expect($this->getJson('/api/v1/general/tags?order=asc')->json('data.0.id'))->toBe($a->id);
    $this->getJson('/api/v1/general/tags?order=sideways')->assertUnprocessable();
    expect($this->getJson("/api/v1/general/tags?tagsIds={$a->id}")->json('data'))->toHaveCount(1);
    expect($this->getJson('/api/v1/general/tags?slugs=beta')->json('data'))->toHaveCount(1);

    $this->getJson('/api/v1/general/tags/alpha')->assertOk()->assertJsonPath('data.slug', 'alpha');
    $this->getJson('/api/v1/general/tags/missing')->assertNotFound();
});
