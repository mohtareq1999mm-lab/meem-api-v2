<?php

// B4: product reviews parity port (legacy Rest/Routes.php 240-243, routes/api.php 325-326).

use App\Enums\ItemType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use Modules\Product\Events\ReviewApproved;
use Modules\Product\Events\ReviewRejected;
use Modules\Product\Models\Product;
use Modules\Product\Models\Review;
use Modules\Users\Models\User;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function rvwUser(array $permissions = [], string $type = 'customer'): User
{
    $user = User::factory()->create(['type' => $type]);
    foreach ($permissions as $p) {
        Permission::findOrCreate($p, 'api');
        $user->givePermissionTo($p);
    }
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function rvwProduct(): Product
{
    static $n = 0;
    $n++;

    return Product::create([
        'name' => ['en' => "Review product {$n}", 'ar' => "منتج {$n}"],
        'slug' => "review-product-{$n}",
        'description' => ['en' => 'd', 'ar' => 'و'],
        'price' => 100,
        'quantity' => 5,
        'status' => true,
        'product_type' => 'simple',
        'item_type' => ItemType::PHYSICAL,
    ]);
}

function rvwReview(Product $product, User $user, bool $approved = false, int $rating = 4): Review
{
    return Review::create([
        'user_id' => $user->id,
        'product_id' => $product->id,
        'comment' => 'nice',
        'rating' => $rating,
        'approved' => $approved,
    ]);
}

it('rejects the storefront review routes without a token', function () {
    $this->postJson('/api/v1/general/products/1/reviews', [])->assertUnauthorized();
    $this->putJson('/api/v1/general/products/reviews/1', [])->assertUnauthorized();
});

it('rejects the admin review routes without a token', function () {
    $this->getJson('/api/v1/reviews?product_id=1')->assertUnauthorized();
    $this->patchJson('/api/v1/reviews/1/toggle-approve')->assertUnauthorized();
    $this->deleteJson('/api/v1/reviews/1')->assertUnauthorized();
});

it('creates a review and validates the payload', function () {
    $user = rvwUser();
    $product = rvwProduct();

    $this->postJson("/api/v1/general/products/{$product->id}/reviews", [])
        ->assertUnprocessable()->assertJsonValidationErrors(['product_id', 'comment', 'rating']);
    $this->postJson("/api/v1/general/products/{$product->id}/reviews", ['product_id' => $product->id, 'comment' => 'x', 'rating' => 6])
        ->assertUnprocessable()->assertJsonValidationErrors(['rating']);

    $this->postJson("/api/v1/general/products/{$product->id}/reviews", ['product_id' => $product->id, 'comment' => 'great', 'rating' => 5])
        ->assertOk()
        ->assertJsonPath('data.rating', 5)
        ->assertJsonPath('data.comment', 'great')
        ->assertJsonPath('data.is_approved', false);

    expect(Review::where('user_id', $user->id)->where('product_id', $product->id)->count())->toBe(1);
});

it('returns 404 when reviewing an unknown or inactive product', function () {
    rvwUser();
    $product = rvwProduct();
    $product->update(['status' => false]);

    $this->postJson("/api/v1/general/products/{$product->id}/reviews", ['product_id' => $product->id, 'comment' => 'x', 'rating' => 3])
        ->assertNotFound();
});

it('lets only the author update a review', function () {
    $owner = rvwUser();
    $product = rvwProduct();
    $review = rvwReview($product, $owner);

    $this->putJson("/api/v1/general/products/reviews/{$review->id}", ['comment' => 'better', 'rating' => 2])
        ->assertOk()->assertJsonPath('data.comment', 'better')->assertJsonPath('data.rating', 2);

    rvwUser();
    $this->putJson("/api/v1/general/products/reviews/{$review->id}", ['comment' => 'hijack', 'rating' => 1])
        ->assertNotFound();
    expect($review->fresh()->comment)->toBe('better');

    $this->putJson('/api/v1/general/products/reviews/999999', ['comment' => 'x', 'rating' => 1])->assertNotFound();
});

it('gates the admin review routes on their permissions', function () {
    $product = rvwProduct();
    $review = rvwReview($product, User::factory()->create());

    rvwUser([], 'admin');
    $this->getJson("/api/v1/reviews?product_id={$product->id}")->assertForbidden();
    $this->patchJson("/api/v1/reviews/{$review->id}/toggle-approve")->assertForbidden();

    rvwUser(['view-contacts'], 'admin');
    $this->getJson("/api/v1/reviews?product_id={$product->id}")->assertOk();
    $this->deleteJson("/api/v1/reviews/{$review->id}")->assertForbidden();
});

it('requires product_id on the admin index and lists that product reviews', function () {
    $product = rvwProduct();
    $other = rvwProduct();
    $author = User::factory()->create();
    rvwReview($product, $author);
    rvwReview($product, User::factory()->create());
    rvwReview($other, $author);

    rvwUser(['view-contacts'], 'admin');
    $this->getJson('/api/v1/reviews')->assertUnprocessable()->assertJsonValidationErrors(['product_id']);
    $this->getJson('/api/v1/reviews?product_id=999999')->assertUnprocessable();

    $response = $this->getJson("/api/v1/reviews?product_id={$product->id}")->assertOk();
    expect($response->json('data.data') ?? $response->json('data'))->toHaveCount(2);
});

it('toggles approval and fires the matching event', function () {
    Event::fake([ReviewApproved::class, ReviewRejected::class]);
    $product = rvwProduct();
    $review = rvwReview($product, User::factory()->create());

    rvwUser(['approve-reviews'], 'admin');
    $this->patchJson("/api/v1/reviews/{$review->id}/toggle-approve")->assertOk()
        ->assertJsonPath('data.is_approved', true);
    Event::assertDispatched(ReviewApproved::class);

    $this->patchJson("/api/v1/reviews/{$review->id}/toggle-approve")->assertOk()
        ->assertJsonPath('data.is_approved', false);
    Event::assertDispatched(ReviewRejected::class);

    $this->patchJson('/api/v1/reviews/999999/toggle-approve')->assertStatus(400);
});

it('shows and soft-deletes a review', function () {
    $product = rvwProduct();
    $review = rvwReview($product, User::factory()->create());

    rvwUser(['delete-reviews', 'view-contacts'], 'admin');
    $this->getJson("/api/v1/reviews/{$review->id}")->assertOk()->assertJsonPath('data.id', $review->id);
    $this->deleteJson("/api/v1/reviews/{$review->id}")->assertOk();
    expect(Review::count())->toBe(0)->and(Review::withTrashed()->count())->toBe(1);
});

it('exposes the approved rating average and reviews on the product detail', function () {
    $product = rvwProduct();
    $a = User::factory()->create();
    $b = User::factory()->create();
    $c = User::factory()->create();
    rvwReview($product, $a, true, 5);
    rvwReview($product, $b, true, 3);
    rvwReview($product, $c, false, 1);

    $response = $this->getJson("/api/v1/general/products/{$product->slug}")->assertOk();
    expect($response->json('data.reviews'))->toHaveCount(2);
    expect((float) $response->json('data.ratings'))->toBe(4.0);
});
