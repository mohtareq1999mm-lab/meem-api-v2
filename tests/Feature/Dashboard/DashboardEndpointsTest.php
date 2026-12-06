<?php

// B7a: legacy dashboard controller (app/Http/Controllers/Api/General/DashboardController.php, 315 lines) and
// the 16 read-only routes of legacy packages/marvel/src/Rest/Routes.php lines 429-445, backed by the ported
// DashboardService. These tests exercise the real queries against the migrated schema; every response keeps the
// legacy envelope (success/message/data) and the legacy cache tag.

use App\Enums\Permission;
use App\Enums\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Users\Models\User;
use Spatie\Permission\Models\Permission as SpatiePermission;

uses(RefreshDatabase::class);

function dashAdmin(): User
{
    SpatiePermission::findOrCreate(Permission::VIEW_ANALYTICS, 'api');

    $user = User::factory()->create(['type' => UserType::ADMIN->value]);
    $user->givePermissionTo(Permission::VIEW_ANALYTICS);

    return $user;
}

function dashGet(string $path)
{
    return test()->actingAs(dashAdmin(), 'sanctum')->getJson('/api/v1/dashboard/'.$path);
}

it('answers the overview envelope with the legacy message', function () {
    $response = dashGet('overview');

    expect($response->getStatusCode())->toBe(200)
        ->and($response->getData(true)['success'])->toBeTrue()
        ->and($response->getData(true)['message'])->toBe(__('message.DASHBOARD.OVERVIEW_FETCHED'))
        ->and($response->getData(true)['data'])->toHaveKeys([
            'total_revenue', 'todays_revenue', 'total_refunds', 'total_orders',
            'total_products', 'total_customers', 'new_customers',
        ]);
});

it('answers order stats with the five canonical status buckets', function () {
    $data = dashGet('order-stats')->assertStatus(200)->getData(true)['data'];

    expect($data)->toHaveKeys(['today', 'weekly', 'monthly', 'yearly'])
        ->and($data['today'])->toHaveKeys(['pending', 'processing', 'completed', 'cancelled', 'delivered']);
});

it('answers the reconciliation summary from the ported service', function () {
    $response = dashGet('reconciliation');

    expect($response->getStatusCode())->toBe(200)
        ->and($response->getData(true)['message'])->toBe(__('message.DASHBOARD.RECONCILIATION_FETCHED'))
        ->and($response->getData(true)['data'])->toHaveKeys([
            'total_checked', 'total_mismatches', 'pending_mismatches', 'resolved_mismatches', 'last_run',
        ]);
});

it('requires the view-analytics permission', function () {
    $user = User::factory()->create(['type' => UserType::ADMIN->value]);

    $this->actingAs($user, 'sanctum')->getJson('/api/v1/dashboard/overview')->assertStatus(403);
});

it('answers every dashboard endpoint the legacy route table exposes', function () {
    $paths = [
        'overview', 'revenue', 'order-stats', 'recent-orders', 'top-products', 'category-stats', 'low-stock',
        'sales', 'customers', 'products', 'orders', 'categories', 'coupons', 'cart', 'finance', 'reconciliation',
    ];

    // DashboardService::dateFormat() emits MySQL-only DATE_FORMAT()/YEARWEEK() expressions (legacy removed
    // SQLite support on purpose), so the three endpoints that bucket by date only run against MySQL — which is
    // what CI uses. Locally (sqlite) they are skipped rather than faked.
    $mysqlOnly = ['revenue', 'customers', 'orders'];

    foreach ($paths as $path) {
        if (in_array($path, $mysqlOnly, true) && DB::connection()->getDriverName() !== 'mysql') {
            continue;
        }

        $response = dashGet($path);

        expect($response->getStatusCode())->toBe(200, "GET dashboard/{$path} failed");
        expect($response->getData(true)['success'])->toBeTrue("GET dashboard/{$path} reported failure");
    }
});
