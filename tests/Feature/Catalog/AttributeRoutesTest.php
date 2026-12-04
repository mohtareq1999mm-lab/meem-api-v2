<?php

// K3: attributes parity port. Route surface = legacy Rest/Routes.php line 204
// (apiResource attributes) under /api/v1 in the legacy admin group
// (auth:sanctum + throttle:admin + lang). The commented-out attribute-values
// resource in the legacy file is not routed there either.

use App\Enums\Permission as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Modules\Catalog\Models\Attribute;
use Modules\Catalog\Models\AttributeValue;
use Modules\Users\Models\User;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function attributeAdmin(array $permissions = []): User
{
    $user = User::factory()->create(['type' => 'admin']);
    foreach ($permissions as $p) {
        Permission::findOrCreate($p, 'api');
        $user->givePermissionTo($p);
    }
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function attributeMake(array $overrides = [], array $values = []): Attribute
{
    static $i = 0;
    $i++;

    $name = $overrides['name'] ?? ['en' => "Attribute {$i}", 'ar' => "خاصية {$i}"];

    // The legacy controller always sets the slug through the repository's
    // makeSlug before the model saves, so the model's Sluggable never fires here.
    $attribute = Attribute::create(array_merge([
        'name' => $name,
        'slug' => Str::slug($name['en']),
    ], $overrides));

    foreach ($values as $value) {
        AttributeValue::create(['value' => $value, 'attribute_id' => $attribute->id]);
    }

    return $attribute;
}

// ---- auth + permission matrix ----

it('rejects every attributes route without a token', function () {
    $this->getJson('/api/v1/attributes')->assertUnauthorized();
    $this->postJson('/api/v1/attributes', [])->assertUnauthorized();
    $this->getJson('/api/v1/attributes/1')->assertUnauthorized();
    $this->putJson('/api/v1/attributes/1', [])->assertUnauthorized();
    $this->deleteJson('/api/v1/attributes/1')->assertUnauthorized();
});

it('gates each attributes route on its own legacy permission', function (string $method, string $uri, string $permission) {
    attributeAdmin();
    expect($this->json($method, $uri)->status())->toBe(403);

    attributeAdmin([$permission]);
    expect($this->json($method, $uri, [])->status())->not->toBe(403);
})->with([
    ['GET', '/api/v1/attributes', P::VIEW_ATTRIBUTES],
    ['POST', '/api/v1/attributes', P::CREATE_ATTRIBUTE],
    ['GET', '/api/v1/attributes/1', P::VIEW_ATTRIBUTES],
    ['PUT', '/api/v1/attributes/1', P::UPDATE_ATTRIBUTE],
    ['DELETE', '/api/v1/attributes/1', P::DELETE_ATTRIBUTE],
]);

// ---- index ----

it('returns the legacy hand-built pagination envelope with the values loaded', function () {
    attributeAdmin([P::VIEW_ATTRIBUTES]);
    attributeMake(['name' => ['en' => 'Color', 'ar' => 'لون']], [['en' => 'Red', 'ar' => 'أحمر']]);

    $json = $this->getJson('/api/v1/attributes')->assertOk()->json();

    expect(array_keys($json['data']))->toBe([
        'data', 'page', 'current_page', 'from', 'to', 'last_page', 'path', 'per_page', 'total',
        'next_page_url', 'prev_page_url', 'last_page_url', 'first_page_url',
    ]);
    expect($json['data']['total'])->toBe(1);
    // On the index the name is the locale string, not the {ar,en} map.
    expect($json['data']['data'][0]['name'])->toBe('Color');
    expect($json['data']['data'][0]['values'])->toHaveCount(1);
    expect($json['data']['data'][0]['values'][0]['value'])->toBe(['ar' => 'أحمر', 'en' => 'Red']);
    expect($json['data']['data'][0]['values'][0]['slug'])->toBe('red');
});

it('honours the whitelisted order parameter on index', function () {
    attributeAdmin([P::VIEW_ATTRIBUTES]);
    attributeMake(['name' => ['en' => 'Aaa', 'ar' => 'أ']]);
    attributeMake(['name' => ['en' => 'Bbb', 'ar' => 'ب']]);

    $json = $this->getJson('/api/v1/attributes?order=name&sortedBy=desc')->assertOk()->json();

    expect($json['data']['data'][0]['name'])->toBe('Bbb');
});

// ---- store ----

it('creates an attribute with its values and answers 201', function () {
    attributeAdmin([P::CREATE_ATTRIBUTE]);

    $this->postJson('/api/v1/attributes', [
        'name' => ['en' => 'Size', 'ar' => 'مقاس'],
        'values' => [
            ['value' => ['en' => 'Small', 'ar' => 'صغير']],
            ['value' => ['en' => 'Large', 'ar' => 'كبير']],
        ],
    ])->assertStatus(201);

    $attribute = Attribute::query()->firstOrFail();
    expect($attribute->getTranslation('name', 'en'))->toBe('Size');
    expect($attribute->slug)->toBe('size');
    expect($attribute->values()->orderBy('id')->pluck('slug')->all())->toBe(['small', 'large']);
});

it('validates the create payload', function (array $payload, string $field) {
    attributeAdmin([P::CREATE_ATTRIBUTE]);

    $this->postJson('/api/v1/attributes', $payload)
        ->assertStatus(422)
        ->assertJsonValidationErrors($field);
})->with([
    'name missing' => [['name' => ['en' => 'Solo']], 'name.ar'],
    'value not an array' => [[
        'name' => ['en' => 'Size', 'ar' => 'مقاس'],
        'values' => [['value' => 'Small']],
    ], 'values.0.value'],
]);

it('rejects a duplicate translated name', function () {
    attributeAdmin([P::CREATE_ATTRIBUTE]);
    attributeMake(['name' => ['en' => 'Color', 'ar' => 'لون']]);

    $this->postJson('/api/v1/attributes', ['name' => ['en' => 'Color', 'ar' => 'لون٢']])
        ->assertStatus(422)
        ->assertJsonValidationErrors('name.en');
});

// ---- show ----

it('shows an attribute by id and by slug with the ar/en name map', function () {
    attributeAdmin([P::VIEW_ATTRIBUTES]);
    $attribute = attributeMake(['name' => ['en' => 'Color', 'ar' => 'لون']], [['en' => 'Red', 'ar' => 'أحمر']]);

    $this->getJson("/api/v1/attributes/{$attribute->id}")
        ->assertOk()
        ->assertJsonPath('data.name', ['ar' => 'لون', 'en' => 'Color'])
        ->assertJsonPath('data.slug', 'color');

    $this->getJson("/api/v1/attributes/{$attribute->slug}")
        ->assertOk()
        ->assertJsonPath('data.id', $attribute->id);
});

it('answers 404 for an unknown attribute', function () {
    attributeAdmin([P::VIEW_ATTRIBUTES]);

    $this->getJson('/api/v1/attributes/999')->assertNotFound();
    $this->getJson('/api/v1/attributes/no-such-attribute')->assertNotFound();
});

// ---- update ----

it('updates the name and syncs the values by slug', function () {
    attributeAdmin([P::UPDATE_ATTRIBUTE]);
    $attribute = attributeMake(['name' => ['en' => 'Color', 'ar' => 'لون']], [
        ['en' => 'Red', 'ar' => 'أحمر'],
        ['en' => 'Blue', 'ar' => 'أزرق'],
    ]);

    $this->putJson("/api/v1/attributes/{$attribute->id}", [
        'name' => ['en' => 'Colour', 'ar' => 'لون'],
        'values' => [
            ['value' => ['en' => 'Red', 'ar' => 'أحمر']],
            ['value' => ['en' => 'Green', 'ar' => 'أخضر']],
        ],
    ])->assertOk();

    $attribute->refresh();
    expect($attribute->getTranslation('name', 'en'))->toBe('Colour');
    expect($attribute->slug)->toBe('colour');
    // Red stays, Green is added, Blue is deleted.
    expect($attribute->values()->pluck('slug')->sort()->values()->all())->toBe(['green', 'red']);
});

it('answers 404 when updating an unknown attribute', function () {
    attributeAdmin([P::UPDATE_ATTRIBUTE]);

    $this->putJson('/api/v1/attributes/999', ['name' => ['en' => 'Nope', 'ar' => 'لا']])->assertNotFound();
});

// ---- destroy ----

it('deletes an attribute and cascades to its values', function () {
    attributeAdmin([P::DELETE_ATTRIBUTE]);
    $attribute = attributeMake(values: [['en' => 'Red', 'ar' => 'أحمر']]);

    $this->deleteJson("/api/v1/attributes/{$attribute->id}")->assertOk();

    expect(Attribute::query()->find($attribute->id))->toBeNull();
    expect(AttributeValue::query()->where('attribute_id', $attribute->id)->count())->toBe(0);
});

it('answers 404 when deleting an unknown attribute', function () {
    attributeAdmin([P::DELETE_ATTRIBUTE]);

    $this->deleteJson('/api/v1/attributes/999')->assertNotFound();
});
