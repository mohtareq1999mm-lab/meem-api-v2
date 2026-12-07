<?php

// B5: product google-ads admin surface. Legacy routes/api.php lines 393-403,
// app/Http/Controllers/Api/Admin/GoogleAdsController.php, app/Services/GoogleAdsCampaignService.php,
// app/Services/GoogleAds/GoogleAdsService.php, app/Jobs/PublishGoogleAdJob.php.

use App\Enums\ItemType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Modules\Marketing\Jobs\PublishGoogleAdJob;
use Modules\Marketing\Models\GoogleAdCampaign;
use Modules\Marketing\Services\GoogleAds\GoogleAdsCampaignService;
use Modules\Product\Models\Product;
use Modules\Users\Models\User;

uses(RefreshDatabase::class);

function gadAdmin(): User
{
    $user = User::factory()->create(['type' => 'admin']);
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function gadProduct(): Product
{
    static $n = 0;
    $n++;

    return Product::create([
        'name' => ['en' => "Ads product {$n}", 'ar' => "منتج {$n}"],
        'slug' => "ads-product-{$n}",
        'description' => ['en' => 'd', 'ar' => 'و'],
        'price' => 100,
        'quantity' => 5,
        'status' => true,
        'product_type' => 'simple',
        'item_type' => ItemType::PHYSICAL,
    ]);
}

function gadCampaign(Product $product, array $overrides = []): GoogleAdCampaign
{
    return GoogleAdCampaign::create(array_merge([
        'product_id' => $product->id,
        'daily_budget' => 50,
        'product_url' => 'https://shop.test/products/x',
        'headlines' => ['One', 'Two', 'Three'],
        'descriptions' => ['First description', 'Second description'],
        'status' => GoogleAdCampaign::STATUS_PROCESSING,
    ], $overrides));
}

function gadConfigure(): void
{
    config()->set('google.ads.enabled', true);
    config()->set('google.ads.developer_token', 'dev-token');
    config()->set('google.ads.login_customer_id', '123-456-7890');
    config()->set('google.ads.customer_id', '1234567890');
    config()->set('google.ads.oauth.client_id', 'client-id');
    config()->set('google.ads.oauth.client_secret', 'client-secret');
    config()->set('google.ads.oauth.refresh_token', 'refresh-token');
}

function gadPayload(): array
{
    return [
        'daily_budget' => 50,
        'headlines' => ['Buy now', 'Best price', 'Free delivery'],
        'descriptions' => ['Fast shipping nationwide', 'Shop the new collection'],
    ];
}

it('rejects the google ads admin routes without a token', function () {
    $this->getJson('/api/v1/products/1/google-ads')->assertUnauthorized();
    $this->postJson('/api/v1/products/1/google-ads', [])->assertUnauthorized();
    $this->patchJson('/api/v1/google-ads/1/toggle')->assertUnauthorized();
});

it('lists the campaigns of one product newest first and 404s an unknown product', function () {
    gadAdmin();
    $product = gadProduct();
    $other = gadProduct();

    $older = gadCampaign($product, ['status' => GoogleAdCampaign::STATUS_FAILED]);
    $older->forceFill(['created_at' => now()->subDay()])->save();
    $newer = gadCampaign($product);

    gadCampaign($other);

    $data = $this->getJson("/api/v1/products/{$product->id}/google-ads")->assertOk()->json('data');

    expect($data)->toHaveCount(2)
        ->and($data[0]['id'])->toBe($newer->id)
        ->and($data[1]['id'])->toBe($older->id)
        ->and($data[0]['status'])->toBe('PROCESSING');

    $this->getJson('/api/v1/products/999999/google-ads')->assertNotFound();
});

it('validates the campaign payload and queues a processing campaign', function () {
    Queue::fake();
    gadAdmin();
    $product = gadProduct();

    $this->postJson("/api/v1/products/{$product->id}/google-ads", [])->assertStatus(422);
    $this->postJson("/api/v1/products/{$product->id}/google-ads", [
        'daily_budget' => 0,
        'headlines' => ['a'],
        'descriptions' => ['b'],
    ])->assertStatus(422);

    $response = $this->postJson("/api/v1/products/{$product->id}/google-ads", gadPayload())->assertStatus(202);

    $campaign = GoogleAdCampaign::findOrFail($response->json('data.id'));

    expect($campaign->status)->toBe('PROCESSING')
        ->and($campaign->product_id)->toBe($product->id)
        ->and($campaign->product_url)->toBe(
            rtrim((string) config('app.frontend_url', config('app.url')), '/')."/products/{$product->slug}"
        )
        ->and($campaign->headlines)->toBe(['Buy now', 'Best price', 'Free delivery']);

    Queue::assertPushed(PublishGoogleAdJob::class);
});

it('fails the campaign closed when google ads is dark', function () {
    $product = gadProduct();
    $campaign = gadCampaign($product);

    $job = new PublishGoogleAdJob($campaign, 'https://shop.test/products/x', ['a', 'b', 'c'], ['d', 'e']);

    try {
        $job->handle(app(GoogleAdsCampaignService::class));
        $this->fail('The publish job should fail closed with no Google Ads configuration.');
    } catch (RuntimeException $e) {
        expect($e->getMessage())->toContain('GOOGLE_ADS_ENABLED');
        $job->failed($e);
    }

    $fresh = $campaign->fresh();
    expect($fresh->status)->toBe('FAILED')
        ->and($fresh->error_message)->toContain('disabled')
        ->and($fresh->google_campaign_id)->toBeNull();
});

it('rejects the toggle for an unpublished campaign and while dark', function () {
    gadAdmin();
    $product = gadProduct();

    $unpublished = gadCampaign($product);
    $first = $this->patchJson("/api/v1/google-ads/{$unpublished->id}/toggle")->assertStatus(422);
    expect($first->json('success'))->toBeFalse()
        ->and($first->json('message'))->toContain('has not been published');

    $published = gadCampaign($product, [
        'google_campaign_id' => '555',
        'google_campaign_resource' => 'customers/1234567890/campaigns/555',
        'status' => GoogleAdCampaign::STATUS_ENABLED,
    ]);
    $second = $this->patchJson("/api/v1/google-ads/{$published->id}/toggle")->assertStatus(422);
    expect($second->json('message'))->toContain('GOOGLE_ADS_ENABLED');
    expect($published->fresh()->status)->toBe('ENABLED');
});

it('publishes a campaign through the five google ads operations when configured', function () {
    gadConfigure();

    Http::fake([
        'oauth2.googleapis.com/*' => Http::response(['access_token' => 'access-token', 'expires_in' => 3600]),
        'googleads.googleapis.com/*/campaignBudgets:mutate' => Http::response([
            'results' => [['resourceName' => 'customers/1234567890/campaignBudgets/111']],
        ]),
        'googleads.googleapis.com/*/adGroups:mutate' => Http::response([
            'results' => [['resourceName' => 'customers/1234567890/adGroups/333']],
        ]),
        'googleads.googleapis.com/*/adGroupAds:mutate' => Http::response([
            'results' => [['resourceName' => 'customers/1234567890/adGroupAds/444']],
        ]),
        'googleads.googleapis.com/*/campaigns:mutate' => Http::sequence()
            ->push(['results' => [['resourceName' => 'customers/1234567890/campaigns/222']]])
            ->push(['results' => [['resourceName' => 'customers/1234567890/campaigns/222']]]),
    ]);

    $product = gadProduct();
    $campaign = gadCampaign($product);

    $job = new PublishGoogleAdJob(
        $campaign,
        'https://shop.test/products/x',
        ['Buy now', 'Best price', 'Free delivery'],
        ['Fast shipping nationwide', 'Shop the new collection'],
    );
    $job->handle(app(GoogleAdsCampaignService::class));

    $fresh = $campaign->fresh();
    expect($fresh->status)->toBe('ENABLED')
        ->and($fresh->google_budget_resource)->toBe('customers/1234567890/campaignBudgets/111')
        ->and($fresh->google_campaign_id)->toBe('222')
        ->and($fresh->google_campaign_resource)->toBe('customers/1234567890/campaigns/222')
        ->and($fresh->google_ad_group_resource)->toBe('customers/1234567890/adGroups/333')
        ->and($fresh->google_ad_resource)->toBe('customers/1234567890/adGroupAds/444')
        ->and($fresh->error_message)->toBeNull();

    Http::assertSent(function ($request) {
        return str_contains($request->url(), 'campaignBudgets:mutate')
            && $request['operations'][0]['create']['amountMicros'] === '50000000'
            && $request['operations'][0]['create']['explicitlyShared'] === false;
    });

    Http::assertSent(function ($request) {
        return str_contains($request->url(), 'campaigns:mutate')
            && ($request['operations'][0]['create']['status'] ?? null) === 'PAUSED'
            && $request->hasHeader('developer-token', 'dev-token')
            && $request->hasHeader('login-customer-id', '1234567890');
    });

    Http::assertSent(function ($request) {
        return str_contains($request->url(), 'campaigns:mutate')
            && ($request['operations'][0]['update']['status'] ?? null) === 'ENABLED'
            && ($request['operations'][0]['updateMask'] ?? null) === 'status';
    });

    Http::assertSent(function ($request) {
        return str_contains($request->url(), 'adGroupAds:mutate')
            && $request['operations'][0]['create']['ad']['finalUrls'][0] === 'https://shop.test/products/x'
            && count($request['operations'][0]['create']['ad']['responsiveSearchAd']['headlines']) === 3;
    });
});

it('toggles a published campaign and flips the stored status', function () {
    gadConfigure();
    gadAdmin();
    $product = gadProduct();

    Http::fake([
        'oauth2.googleapis.com/*' => Http::response(['access_token' => 'access-token', 'expires_in' => 3600]),
        'googleads.googleapis.com/*/campaigns:mutate' => Http::response([
            'results' => [['resourceName' => 'customers/1234567890/campaigns/555']],
        ]),
    ]);

    $campaign = gadCampaign($product, [
        'google_campaign_id' => '555',
        'google_campaign_resource' => 'customers/1234567890/campaigns/555',
        'status' => GoogleAdCampaign::STATUS_ENABLED,
    ]);

    $response = $this->patchJson("/api/v1/google-ads/{$campaign->id}/toggle")->assertOk();
    expect($response->json('data.status'))->toBe('PAUSED');
    expect($campaign->fresh()->status)->toBe('PAUSED');

    $this->patchJson("/api/v1/google-ads/{$campaign->id}/toggle")->assertOk();
    expect($campaign->fresh()->status)->toBe('ENABLED');

    Http::assertSent(function ($request) {
        return str_contains($request->url(), 'campaigns:mutate')
            && str_ends_with($request['operations'][0]['update']['resourceName'], '/campaigns/555');
    });
});
