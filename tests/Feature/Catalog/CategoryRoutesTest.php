<?php

// K2: categories parity port. Route surface = legacy Rest/Routes.php lines 184 and
// 197 (feature toggle + apiResource) under /api/v1 in the legacy admin group
// (auth:sanctum + throttle:admin + lang), plus the storefront reads from
// legacy routes/api.php lines 69-70 under /api/v1/general.

use App\Enums\Permission as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\Catalog\Models\Category;
use Modules\Users\Models\User;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function categoryAdmin(array $permissions = []): User
{
    $user = User::factory()->create(['type' => 'admin']);
    foreach ($permissions as $p) {
        Permission::findOrCreate($p, 'api');
        $user->givePermissionTo($p);
    }
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function categoryMake(array $overrides = []): Category
{
    static $i = 0;
    $i++;

    return Category::create(array_merge([
        'name' => ['en' => "Category {$i}", 'ar' => "فئة {$i}"],
        'slug' => "category-{$i}",
        'status' => true,
    ], $overrides));
}

// ---- auth + permission matrix ----

it('rejects every admin categories route without a token', function () {
    $this->getJson('/api/v1/categories')->assertUnauthorized();
    $this->postJson('/api/v1/categories', [])->assertUnauthorized();
    $this->getJson('/api/v1/categories/1')->assertUnauthorized();
    $this->putJson('/api/v1/categories/1', [])->assertUnauthorized();
    $this->deleteJson('/api/v1/categories/1')->assertUnauthorized();
    $this->putJson('/api/v1/categories/feature', [])->assertUnauthorized();
});

it('gates each categories route on its own legacy permission', function (string $method, string $uri, string $permission) {
    categoryAdmin();
    expect($this->json($method, $uri)->status())->toBe(403);

    categoryAdmin([$permission]);
    expect($this->json($method, $uri, [])->status())->not->toBe(403);
})->with([
    ['GET', '/api/v1/categories', P::VIEW_CATEGORIES],
    ['POST', '/api/v1/categories', P::CREATE_CATEGORY],
    ['GET', '/api/v1/categories/1', P::VIEW_CATEGORIES],
    ['PUT', '/api/v1/categories/1', P::UPDATE_CATEGORY],
    ['DELETE', '/api/v1/categories/1', P::DELETE_CATEGORY],
    ['PUT', '/api/v1/categories/feature', P::UPDATE_CATEGORY],
]);

// ---- index ----

it('returns the legacy hand-built pagination envelope on index', function () {
    categoryAdmin([P::VIEW_CATEGORIES]);
    categoryMake(['slug' => 'one']);
    categoryMake(['slug' => 'two']);

    $json = $this->getJson('/api/v1/categories')->assertOk()->json();

    expect(array_keys($json['data']))->toBe([
        'data', 'page', 'current_page', 'from', 'to', 'last_page', 'path', 'per_page', 'total',
        'next_page_url', 'prev_page_url', 'last_page_url', 'first_page_url',
    ]);
    expect($json['data']['total'])->toBe(2);
    expect($json['data']['per_page'])->toBe(15);
    // details is not part of the index payload (legacy mergeWhen on routeIs('categories.index')).
    expect(array_keys($json['data']['data'][0]))->not->toContain('details');
    expect($json['data']['data'][0])->toHaveKeys([
        'id', 'name', 'slug', 'parent_id', 'parent', 'level', 'image', 'is_featured',
        'active_nav', 'products_count', 'status',
    ]);
});

it('filters index by parent, level, status, featured and search', function () {
    categoryAdmin([P::VIEW_CATEGORIES]);
    $parent = categoryMake(['name' => ['en' => 'Root', 'ar' => 'جذر'], 'slug' => 'root']);
    $child = categoryMake([
        'name' => ['en' => 'Leaf', 'ar' => 'ورقة'],
        'slug' => 'leaf',
        'parent_id' => $parent->id,
        'is_featured' => true,
        'status' => false,
    ]);

    $roots = $this->getJson('/api/v1/categories?parent=1')->assertOk()->json();
    expect($roots['data']['total'])->toBe(1);
    expect($roots['data']['data'][0]['slug'])->toBe('root');

    $byParent = $this->getJson("/api/v1/categories?parent_id={$parent->id}")->assertOk()->json();
    expect($byParent['data']['total'])->toBe(1);
    expect($byParent['data']['data'][0]['slug'])->toBe('leaf');

    $byLevel = $this->getJson('/api/v1/categories?level=2')->assertOk()->json();
    expect($byLevel['data']['total'])->toBe(1);
    expect($byLevel['data']['data'][0]['level'])->toBe(2);

    $featured = $this->getJson('/api/v1/categories?feature-category=1')->assertOk()->json();
    expect($featured['data']['total'])->toBe(1);
    expect($featured['data']['data'][0]['slug'])->toBe('leaf');

    $inactive = $this->getJson('/api/v1/categories?status=0')->assertOk()->json();
    expect($inactive['data']['total'])->toBe(1);
    expect($inactive['data']['data'][0]['slug'])->toBe('leaf');

    $searched = $this->getJson('/api/v1/categories?search=Root')->assertOk()->json();
    expect($searched['data']['total'])->toBe(1);
    expect($searched['data']['data'][0]['slug'])->toBe('root');

    expect($child->level)->toBe(2);
});

it('caps the index page size at 100', function () {
    categoryAdmin([P::VIEW_CATEGORIES]);

    $json = $this->getJson('/api/v1/categories?per_page=500')->assertOk()->json();

    expect($json['data']['per_page'])->toBe(100);
});

// ---- store ----

it('creates a category with both images and answers 200', function () {
    Storage::fake('categories');
    categoryAdmin([P::CREATE_CATEGORY]);

    $this->post('/api/v1/categories', [
        'name' => ['en' => 'Shoes', 'ar' => 'أحذية'],
        'details' => 'All kinds of shoes',
        'active_nav' => 'true',
        'image-desktop' => UploadedFile::fake()->image('desktop.png'),
        'image-mobile' => UploadedFile::fake()->image('mobile.png'),
    ], ['Accept' => 'application/json'])->assertOk();

    $category = Category::query()->firstOrFail();
    expect($category->getTranslation('name', 'en'))->toBe('Shoes');
    expect($category->slug)->toBe('shoes');
    expect($category->level)->toBe(1);
    expect($category->active_nav)->toBeTrue();
    expect($category->hasMedia('categories-desktop'))->toBeTrue();
    expect($category->hasMedia('categories-mobile'))->toBeTrue();
});

it('creates a child category at level 2', function () {
    Storage::fake('categories');
    categoryAdmin([P::CREATE_CATEGORY]);
    $parent = categoryMake(['slug' => 'root']);

    $this->post('/api/v1/categories', [
        'name' => ['en' => 'Sneakers', 'ar' => 'سنيكرز'],
        'parent_id' => $parent->id,
        'image-desktop' => UploadedFile::fake()->image('desktop.png'),
        'image-mobile' => UploadedFile::fake()->image('mobile.png'),
    ], ['Accept' => 'application/json'])->assertOk();

    $child = Category::query()->where('slug', 'sneakers')->firstOrFail();
    expect($child->level)->toBe(2);
    expect($child->parent_id)->toBe($parent->id);
});

it('validates the create payload', function (array $payload, string $field) {
    Storage::fake('categories');
    categoryAdmin([P::CREATE_CATEGORY]);

    $this->post('/api/v1/categories', $payload, ['Accept' => 'application/json'])
        ->assertStatus(422)
        ->assertJsonValidationErrors($field);
})->with([
    'name missing' => [['image-desktop' => 'x', 'image-mobile' => 'x'], 'name'],
    'images missing' => [['name' => ['en' => 'Solo']], 'image-desktop'],
    'unknown parent' => [[
        'name' => ['en' => 'Solo'],
        'parent_id' => 999,
        'image-desktop' => 'x',
        'image-mobile' => 'x',
    ], 'parent_id'],
]);

// ---- show ----

it('shows a category with the ar/en name map, its parent and its children', function () {
    categoryAdmin([P::VIEW_CATEGORIES]);
    $parent = categoryMake(['name' => ['en' => 'Root', 'ar' => 'جذر'], 'slug' => 'root']);
    $child = categoryMake([
        'name' => ['en' => 'Leaf', 'ar' => 'ورقة'],
        'slug' => 'leaf',
        'parent_id' => $parent->id,
    ]);

    $json = $this->getJson("/api/v1/categories/{$parent->id}")->assertOk()->json();

    expect($json['data']['name'])->toBe(['ar' => 'جذر', 'en' => 'Root']);
    expect($json['data']['children'])->toHaveCount(1);
    expect($json['data']['children'][0]['slug'])->toBe('leaf');
    expect($json['data'])->toHaveKey('details');

    $childJson = $this->getJson("/api/v1/categories/{$child->id}")->assertOk()->json();
    // The admin group carries the `lang` middleware, whose default locale is en.
    expect($childJson['data']['parent'])->toBe(['id' => $parent->id, 'name' => 'Root', 'slug' => 'root']);
});

it('answers 404 for an unknown category', function () {
    categoryAdmin([P::VIEW_CATEGORIES]);

    $this->getJson('/api/v1/categories/999')->assertNotFound();
});

// ---- update ----

it('updates a category and regenerates the slug from the english name', function () {
    categoryAdmin([P::UPDATE_CATEGORY]);
    $category = categoryMake(['name' => ['en' => 'Old Name', 'ar' => 'قديم'], 'slug' => 'old-name']);

    $this->putJson("/api/v1/categories/{$category->id}", ['name' => ['en' => 'New Name', 'ar' => 'جديد']])
        ->assertOk();

    $category->refresh();
    expect($category->getTranslation('name', 'en'))->toBe('New Name');
    expect($category->slug)->toBe('new-name');
});

it('moves a category under a parent and re-levels its descendants', function () {
    categoryAdmin([P::UPDATE_CATEGORY]);
    $root = categoryMake(['slug' => 'root']);
    $middle = categoryMake(['slug' => 'middle']);
    $leaf = categoryMake(['slug' => 'leaf', 'parent_id' => $middle->id]);

    $this->putJson("/api/v1/categories/{$middle->id}", ['parent_id' => $root->id])->assertOk();

    expect($middle->fresh()->level)->toBe(2);
    expect($leaf->fresh()->level)->toBe(3);
});

it('rejects a circular parent', function () {
    categoryAdmin([P::UPDATE_CATEGORY]);
    $root = categoryMake(['slug' => 'root']);
    $child = categoryMake(['slug' => 'child', 'parent_id' => $root->id]);

    $this->putJson("/api/v1/categories/{$root->id}", ['parent_id' => $child->id])
        ->assertStatus(422)
        ->assertJsonValidationErrors('parent_id');
});

it('answers 404 when updating an unknown category', function () {
    categoryAdmin([P::UPDATE_CATEGORY]);

    $this->putJson('/api/v1/categories/999', ['status' => 0])->assertNotFound();
});

// ---- destroy ----

it('soft deletes a category', function () {
    categoryAdmin([P::DELETE_CATEGORY]);
    $category = categoryMake();

    $this->deleteJson("/api/v1/categories/{$category->id}")->assertOk();

    expect(Category::query()->find($category->id))->toBeNull();
    expect(Category::withTrashed()->find($category->id))->not->toBeNull();
});

it('answers 404 when deleting an unknown category', function () {
    categoryAdmin([P::DELETE_CATEGORY]);

    $this->deleteJson('/api/v1/categories/999')->assertNotFound();
});

it('soft deletes a parent category and leaves its children in place', function () {
    categoryAdmin([P::DELETE_CATEGORY]);
    $root = categoryMake(['slug' => 'root']);
    $child = categoryMake(['slug' => 'child', 'parent_id' => $root->id]);

    // Legacy destroy is a soft delete, so the restrictOnDelete foreign key on
    // parent_id never fires and the CANNOT_DELETE_CATEGORY_WITH_ASSOCIATED_RESOURCES
    // branch stays for the hard-delete paths only.
    $this->deleteJson("/api/v1/categories/{$root->id}")->assertOk();

    expect(Category::query()->find($root->id))->toBeNull();
    expect(Category::query()->find($child->id))->not->toBeNull();
});

// ---- feature toggle ----

it('toggles the featured flag', function () {
    categoryAdmin([P::UPDATE_CATEGORY]);
    $category = categoryMake();
    expect((bool) $category->is_featured)->toBeFalse();

    $this->putJson('/api/v1/categories/feature', ['id' => $category->id])->assertOk();
    expect((bool) $category->fresh()->is_featured)->toBeTrue();

    $this->putJson('/api/v1/categories/feature', ['id' => $category->id])->assertOk();
    expect((bool) $category->fresh()->is_featured)->toBeFalse();
});

it('validates the feature toggle payload', function () {
    categoryAdmin([P::UPDATE_CATEGORY]);

    $this->putJson('/api/v1/categories/feature', [])->assertStatus(422);
    $this->putJson('/api/v1/categories/feature', ['id' => 999])->assertStatus(422);
});

// ---- storefront reads ----

it('serves the storefront category list without a token and hides inactive categories', function () {
    categoryMake(['slug' => 'visible', 'status' => true, 'details' => 'Shown']);
    categoryMake(['slug' => 'hidden', 'status' => false]);

    $json = $this->getJson('/api/v1/general/categories')->assertOk()->json();

    $rows = $json['data']['data'] ?? $json['data'];
    expect($rows)->toHaveCount(1);
    expect($rows[0]['slug'])->toBe('visible');
    expect($rows[0])->toHaveKeys(['id', 'name', 'slug', 'active_nav', 'image', 'details']);
});

it('serves a single storefront category by slug with its children', function () {
    $parent = categoryMake(['name' => ['en' => 'Root', 'ar' => 'جذر'], 'slug' => 'root']);
    categoryMake(['name' => ['en' => 'Leaf', 'ar' => 'ورقة'], 'slug' => 'leaf', 'parent_id' => $parent->id]);

    $this->getJson('/api/v1/general/categories/root')
        ->assertOk()
        ->assertJsonPath('data.slug', 'root')
        ->assertJsonPath('data.name', 'جذر')
        ->assertJsonPath('data.children.0.slug', 'leaf');
});

it('answers 404 for an unknown storefront category', function () {
    $this->getJson('/api/v1/general/categories/nope')->assertNotFound();
});
