<?php

// K9: legacy Rest/Routes.php lines 395-414. Raw localized map inside the admin group, no permission gate.

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\Users\Models\User;

uses(RefreshDatabase::class);

it('requires authentication', function () {
    $this->getJson('/api/v1/product-type')->assertUnauthorized();
});

it('returns the nine localized keys without an envelope for any authenticated user', function () {
    Sanctum::actingAs(User::factory()->create(['type' => 'admin']), ['*'], 'sanctum');

    $res = $this->withHeaders(['lang' => 'en'])->getJson('/api/v1/product-type')->assertOk();

    expect(array_keys($res->json()))->toBe([
        'best_product_sales', 'brands_product', 'new_arrivals', 'all_product_discounts',
        'product_discount_today_or_low_qty', 'flash_sales_product', 'flash_sales_end_today',
        'product_for_parent_category', 'flash_sales_end_week',
    ])->and($res->json('new_arrivals'))->toBe('New Arrivals');

    $ar = $this->withHeaders(['lang' => 'ar'])->getJson('/api/v1/product-type')->assertOk();
    expect($ar->json('new_arrivals'))->toBe('وصل حديثاً');
});
