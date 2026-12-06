<?php

// B7b: legacy admin analytics (app/Http/Controllers/Api/Admin/AnalyticsController.php, 163 lines, backed by
// app/Services/Analytics/OrderAnalyticsService.php, 398 lines) and the CSV exports
// (AnalyticsExportController 88 lines + AnalyticsExportService 141 lines), on the routes of legacy
// packages/marvel/src/Rest/Routes.php lines 446-450 and 516-520.

use App\Enums\Permission;
use App\Enums\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Users\Models\User;
use Spatie\Permission\Models\Permission as SpatiePermission;

uses(RefreshDatabase::class);

function anlAdmin(string $permission = Permission::VIEW_ANALYTICS): User
{
    SpatiePermission::findOrCreate($permission, 'api');

    $user = User::factory()->create(['type' => UserType::ADMIN->value]);
    $user->givePermissionTo($permission);

    return $user;
}

it('serves the orders time series with the legacy envelope', function () {
    // OrderAnalyticsService buckets with MySQL DATE_FORMAT (legacy removed SQLite support on purpose), so this
    // endpoint only runs on MySQL — which is what CI uses.
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('MySQL-only DATE_FORMAT bucketing');
    }

    $response = $this->actingAs(anlAdmin(), 'sanctum')
        ->getJson('/api/v1/dashboard/time-series?metric=orders&period=7d&granularity=day');

    expect($response->getStatusCode())->toBe(200)
        ->and($response->getData(true)['message'])->toBe(__('message.MESSAGE.ANALYTICS_TIME_SERIES'))
        ->and($response->getData(true)['data'])->toHaveKeys(['metric', 'period', 'granularity', 'series'])
        ->and($response->getData(true)['data']['series'])->toBeArray();
});

it('rejects a time series request without a metric', function () {
    $this->actingAs(anlAdmin(), 'sanctum')
        ->getJson('/api/v1/dashboard/time-series')
        ->assertStatus(422);
});

it('answers top customers and segmentation from the ported service', function () {
    $admin = anlAdmin();

    $top = $this->actingAs($admin, 'sanctum')->getJson('/api/v1/dashboard/top-customers?limit=5');
    expect($top->getStatusCode())->toBe(200)
        ->and($top->getData(true)['message'])->toBe(__('message.MESSAGE.ANALYTICS_TOP_CUSTOMERS'));

    $seg = $this->actingAs($admin, 'sanctum')->getJson('/api/v1/dashboard/customer-segmentation');
    expect($seg->getStatusCode())->toBe(200)
        ->and($seg->getData(true)['message'])->toBe(__('message.MESSAGE.ANALYTICS_SEGMENTATION'));
});

it('answers performance with the empty-shape fallback when the metrics view is absent', function () {
    $response = $this->actingAs(anlAdmin(), 'sanctum')->getJson('/api/v1/dashboard/performance?period=24h');

    expect($response->getStatusCode())->toBe(200)
        ->and($response->getData(true)['message'])->toBe(__('message.MESSAGE.ANALYTICS_PERFORMANCE'))
        ->and($response->getData(true)['data'])->toHaveKeys(['period', 'sla_compliance', 'bottlenecks']);
});

it('clears the analytics cache', function () {
    $response = $this->actingAs(anlAdmin(), 'sanctum')->postJson('/api/v1/dashboard/clear-cache');

    expect($response->getStatusCode())->toBe(200)
        ->and($response->getData(true)['message'])->toBe(__('message.MESSAGE.ANALYTICS_CACHE_CLEARED'));
});

it('requires the view-analytics permission', function () {
    $user = User::factory()->create(['type' => UserType::ADMIN->value]);

    $this->actingAs($user, 'sanctum')->getJson('/api/v1/dashboard/top-customers')->assertStatus(403);
});

it('exports orders as a CSV download', function () {
    $response = $this->actingAs(anlAdmin(Permission::EXPORT_ANALYTICS), 'sanctum')
        ->post('/api/v1/admin/analytics/export/orders', [
            'date_from' => '2026-01-01',
            'date_to' => '2026-12-31',
        ]);

    // response()->download() labels the file by its .csv extension; the body is the legacy header row.
    expect($response->getStatusCode())->toBe(200)
        ->and($response->headers->get('content-disposition'))->toContain('.csv')
        ->and($response->streamedContent())->toStartWith('id,order_number');
});

it('validates the export date window', function () {
    $this->actingAs(anlAdmin(Permission::EXPORT_ANALYTICS), 'sanctum')
        ->postJson('/api/v1/admin/analytics/export/orders', ['date_from' => '2026-12-31', 'date_to' => '2026-01-01'])
        ->assertStatus(422);
});

it('exports customer lifetime value and performance metrics', function () {
    $admin = anlAdmin(Permission::EXPORT_ANALYTICS);

    $ltv = $this->actingAs($admin, 'sanctum')->post('/api/v1/admin/analytics/export/customer-ltv');
    expect($ltv->getStatusCode())->toBe(200)
        ->and($ltv->headers->get('content-disposition'))->toContain('.csv');

    $perf = $this->actingAs($admin, 'sanctum')->post('/api/v1/admin/analytics/export/performance', [
        'date_from' => '2026-01-01',
        'date_to' => '2026-12-31',
    ]);
    expect($perf->getStatusCode())->toBe(200)
        ->and($perf->headers->get('content-disposition'))->toContain('.csv');
});
