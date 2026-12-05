<?php

// MK1: promotions parity port. Admin = legacy Rest/Routes.php line 344 (apiResource);
// storefront = routes/api.php lines 87-88.

use App\Enums\ItemType;
use App\Enums\Permission as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\Marketing\Models\Promotion;
use Modules\Product\Models\Product;
use Modules\Users\Models\User;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function pmAdmin(array $permissions = []): User
{
    $user = User::factory()->create(['type' => 'admin']);
    foreach ($permissions as $p) {
        Permission::findOrCreate($p, 'api');
        $user->givePermissionTo($p);
    }
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function pmProduct(): Product
{
    static $n = 0;
    $n++;

    return Product::create([
        'name' => ['en' => "Promo product {$n}", 'ar' => "منتج {$n}"],
        'slug' => "promo-product-{$n}",
        'description' => ['en' => 'd', 'ar' => 'و'],
        'price' => 100,
        'quantity' => 5,
        'status' => true,
        'product_type' => 'simple',
        'item_type' => ItemType::PHYSICAL,
    ]);
}

function pmMake(array $overrides = []): Promotion
{
    static $i = 0;
    $i++;

    return Promotion::create(array_merge([
        'name' => ['en' => "Sale {$i}", 'ar' => "تخفيض {$i}"],
        'type' => 'price',
        'type_amount' => 'percentage',
        'value' => 10,
        'max_discount_amount' => 50,
        'minimum_order_amount' => 0,
        'apply_to' => 'specific_products',
        'status' => true,
    ], $overrides));
}

function pmPayload(array $overrides = []): array
{
    return array_merge([
        'name' => ['en' => 'Summer sale', 'ar' => 'تخفيضات الصيف'],
        'image-desktop' => UploadedFile::fake()->image('d.jpg'),
        'image-mobile' => UploadedFile::fake()->image('m.jpg'),
        'type' => 'price',
        'type_amount' => 'percentage',
        'discount' => 15,
        'max_discount_amount' => 40,
        'minimum_order_amount' => 0,
        'apply_to' => 'all_products',
    ], $overrides);
}

it('rejects every admin promotions route without a token', function () {
    $this->getJson('/api/v1/promotions')->assertUnauthorized();
    $this->postJson('/api/v1/promotions', [])->assertUnauthorized();
    $this->getJson('/api/v1/promotions/1')->assertUnauthorized();
    $this->putJson('/api/v1/promotions/1', [])->assertUnauthorized();
    $this->deleteJson('/api/v1/promotions/1')->assertUnauthorized();
});

it('gates each promotions route on its own legacy permission', function (string $method, string $uri, string $permission) {
    pmAdmin();
    expect($this->json($method, $uri)->status())->toBe(403);

    pmAdmin([$permission]);
    expect($this->json($method, $uri, [])->status())->not->toBe(403);
})->with([
    ['GET', '/api/v1/promotions', P::VIEW_PROMOTION],
    ['POST', '/api/v1/promotions', P::CREATE_PROMOTION],
    ['GET', '/api/v1/promotions/1', P::VIEW_PROMOTION],
    ['PUT', '/api/v1/promotions/1', P::UPDATE_PROMOTION],
    ['DELETE', '/api/v1/promotions/1', P::DELETE_PROMOTION],
]);

it('lists promotions with the 13-key envelope and default limit 15', function () {
    pmAdmin([P::VIEW_PROMOTION]);
    foreach (range(1, 17) as $_) {
        pmMake();
    }

    $response = $this->getJson('/api/v1/promotions')->assertOk();

    expect($response->json('data.data'))->toHaveCount(15)
        ->and($response->json('data.total'))->toBe(17)
        ->and($response->json('data'))->toHaveKeys(['data', 'page', 'current_page', 'from', 'to', 'last_page', 'path', 'per_page', 'total', 'next_page_url', 'prev_page_url', 'last_page_url', 'first_page_url']);

    $this->getJson('/api/v1/promotions?limit=4')->assertOk()->assertJsonCount(4, 'data.data');
});

it('filters the list by search, status, type and type_amount', function () {
    pmAdmin([P::VIEW_PROMOTION]);
    $a = pmMake(['name' => ['en' => 'Alpha', 'ar' => 'ألفا'], 'type_amount' => 'fixed_rate']);
    pmMake(['name' => ['en' => 'Beta', 'ar' => 'بيتا'], 'status' => false, 'type' => 'quantity', 'required_quantity_type' => 2]);

    expect($this->getJson('/api/v1/promotions?search=Alpha')->json('data.data.*.id'))->toBe([$a->id])
        ->and($this->getJson('/api/v1/promotions?search='.$a->code)->json('data.total'))->toBe(1)
        ->and($this->getJson('/api/v1/promotions?status=false')->json('data.total'))->toBe(1)
        ->and($this->getJson('/api/v1/promotions?status=true')->json('data.total'))->toBe(1)
        ->and($this->getJson('/api/v1/promotions?type=quantity')->json('data.total'))->toBe(1)
        ->and($this->getJson('/api/v1/promotions?type_amount=fixed_rate')->json('data.total'))->toBe(1);
});

it('generates a unique code on create and mirrors discount and value', function () {
    $specific = pmMake(['discount' => 20, 'value' => null]);
    $all = pmMake(['apply_to' => 'all_products']);

    expect($specific->code)->toStartWith('PRO')->toHaveLength(13)
        ->and($all->code)->toStartWith('ALL')
        ->and($specific->fresh()->value)->toBe(20.0)
        ->and($all->fresh()->discount)->toBe(10.0);
});

it('stores a promotion with both images and returns 201', function () {
    Storage::fake('promotions');
    pmAdmin([P::CREATE_PROMOTION]);

    $response = $this->post('/api/v1/promotions', pmPayload(), ['Accept' => 'application/json'])->assertCreated();

    $data = $response->json('data');
    expect($data['name'])->toBeString()
        ->and($data['discount'])->toEqual(15)
        ->and($data['value'])->toEqual(15)
        ->and($data['image']['desktop'])->toBeString()
        ->and($data['image']['mobile'])->toBeString()
        ->and($data['code'])->toStartWith('ALL')
        ->and(Promotion::count())->toBe(1);
});

it('validates the store payload', function () {
    pmAdmin([P::CREATE_PROMOTION]);

    $this->postJson('/api/v1/promotions', [])->assertUnprocessable()
        ->assertJsonValidationErrors(['name', 'type', 'type_amount', 'apply_to']);

    $this->postJson('/api/v1/promotions', pmPayload(['apply_to' => 'specific_products']))
        ->assertUnprocessable()->assertJsonValidationErrors(['product_ids']);

    $this->postJson('/api/v1/promotions', pmPayload(['apply_to' => 'all_products', 'product_ids' => [1]]))
        ->assertUnprocessable()->assertJsonValidationErrors(['product_ids']);
});

it('syncs product_ids on store and update', function () {
    Storage::fake('promotions');
    pmAdmin([P::CREATE_PROMOTION, P::UPDATE_PROMOTION]);
    $p1 = pmProduct();
    $p2 = pmProduct();

    $this->post('/api/v1/promotions', pmPayload(['apply_to' => 'specific_products', 'product_ids' => [$p1->id, $p2->id]]), ['Accept' => 'application/json'])->assertCreated();
    $promotion = Promotion::first();
    expect($promotion->products()->count())->toBe(2);

    $this->putJson("/api/v1/promotions/{$promotion->id}", ['product_ids' => [$p1->id]])->assertOk();
    expect($promotion->products()->pluck('products.id')->all())->toBe([$p1->id]);
});

it('updates a promotion and answers 400 for an unknown id', function () {
    pmAdmin([P::UPDATE_PROMOTION]);
    $promotion = pmMake();

    $this->putJson("/api/v1/promotions/{$promotion->id}", ['discount' => 25])->assertOk();
    expect($promotion->fresh()->discount)->toBe(25.0);

    $this->putJson('/api/v1/promotions/999999', ['discount' => 25])->assertStatus(400);
});

it('shows a promotion, 404 for unknown', function () {
    pmAdmin([P::VIEW_PROMOTION]);
    $promotion = pmMake();

    $response = $this->getJson("/api/v1/promotions/{$promotion->id}")->assertOk();
    expect($response->json('data.id'))->toBe($promotion->id)
        ->and($response->json('data.is_valid'))->toBeTrue()
        ->and($response->json('data'))->not->toHaveKey('products');

    $this->getJson('/api/v1/promotions/999999')->assertNotFound();
});

it('deletes a promotion, 400 for unknown', function () {
    pmAdmin([P::DELETE_PROMOTION]);
    $promotion = pmMake();

    $this->deleteJson("/api/v1/promotions/{$promotion->id}")->assertOk();
    expect(Promotion::count())->toBe(0);

    $this->deleteJson('/api/v1/promotions/999999')->assertStatus(400);
});

it('serves only valid promotions on the storefront index', function () {
    pmMake(['name' => ['en' => 'Live', 'ar' => 'حي']]);
    pmMake(['status' => false]);
    pmMake(['end_at' => now()->subDays(2)->toDateString()]);
    pmMake(['start_at' => now()->addDays(2)->toDateString()]);
    pmMake(['limiter' => 1, 'usage' => 1]);

    $response = $this->getJson('/api/v1/general/promotions')->assertOk();

    expect($response->json('data'))->toHaveCount(1)
        ->and($response->json('data.0'))->toHaveKeys(['id', 'name', 'slug', 'status', 'image']);
});

it('clamps the limit, filters by promotionsId and orders by id', function () {
    $one = pmMake();
    pmMake();
    $three = pmMake();

    $this->getJson('/api/v1/general/promotions?limit=1')->assertOk()->assertJsonCount(1, 'data');

    $response = $this->getJson("/api/v1/general/promotions?promotionsId={$three->id},{$one->id}&order=asc")->assertOk();
    expect($response->json('data.*.id'))->toBe([$one->id, $three->id]);
});

it('shows a promotion by slug with its active products, 404 otherwise', function () {
    $promotion = pmMake();
    $active = pmProduct();
    $inactive = pmProduct();
    $inactive->update(['status' => false]);
    $promotion->products()->sync([$active->id, $inactive->id]);

    $response = $this->getJson("/api/v1/general/promotions/{$promotion->slug}")->assertOk();
    expect($response->json('data.id'))->toBe($promotion->id)
        ->and($response->json('data.products'))->toHaveCount(1);

    $viaQuery = $this->getJson('/api/v1/general/promotions?slug='.$promotion->slug.'&with_product=1')->assertOk();
    expect($viaQuery->json('data.id'))->toBe($promotion->id);

    $this->getJson('/api/v1/general/promotions/missing-slug')->assertNotFound();
    $this->getJson('/api/v1/general/promotions?slug=missing-slug')->assertNotFound();
});

it('matches the slug with a LIKE, as legacy does', function () {
    $promotion = pmMake(['name' => ['en' => 'Winter clearance', 'ar' => 'شتاء'], 'slug' => 'winter-clearance']);

    $this->getJson('/api/v1/general/promotions/clearance')->assertOk()
        ->assertJsonPath('data.id', $promotion->id);
});
