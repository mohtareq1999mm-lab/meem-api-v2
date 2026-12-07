<?php

// B10: COD settlement admin routes (legacy Rest/Routes.php 747-761).

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\Currency\Models\Currency;
use Modules\Finance\Models\CodSettlementMatchAudit;
use Modules\Finance\Models\CodSettlementStatement;
use Modules\Finance\Models\SettlementImportFile;
use Modules\Finance\Services\CodSettlementService;
use Modules\Order\Models\Order;
use Modules\Users\Models\User;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

const CDS_PERMISSIONS = [
    'cod-settlement.view',
    'cod-settlement.match',
    'cod-settlement.close',
    'cod-settlement.accept',
];

function cdsCurrency(string $code = 'EGP', int $places = 2): Currency
{
    return Currency::query()->firstOrCreate(
        ['code' => $code],
        ['name' => ['en' => $code, 'ar' => $code], 'symbol' => $code, 'decimal_places' => $places, 'is_active' => true]
    );
}

function cdsAdmin(array $permissions = CDS_PERMISSIONS): User
{
    cdsCurrency();

    $user = User::factory()->create(['type' => 'admin']);

    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission, 'api');
        $user->givePermissionTo($permission);
    }

    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function cdsOrder(array $overrides = []): Order
{
    static $n = 0;
    $n++;
    cdsCurrency();

    return Order::create(array_merge([
        'user_id' => User::factory()->create(['type' => 'customer', 'email' => "cds{$n}@example.test"])->id,
        'name' => 'Mohammed',
        'user_phone' => '+201151410813',
        'status' => 'processing',
        'price' => 100,
        'total_price' => 100,
        'shipping_type' => 'local',
        'currency_code' => 'EGP',
    ], $overrides));
}

/**
 * @param  array<int, array<string, mixed>>  $lines
 */
function cdsStatement(array $lines, array $overrides = []): CodSettlementStatement
{
    static $n = 0;
    $n++;
    cdsCurrency();

    return app(CodSettlementService::class)->createStatement(array_merge([
        'statement_key' => "cds-statement-{$n}",
        'provider_code' => 'aramex',
        'mode' => 'production',
        'account_code' => "acc-{$n}",
        'period_start' => '2026-12-01',
        'period_end' => '2026-12-05',
        'currency_code' => 'EGP',
        'lines' => $lines,
    ], $overrides));
}

function cdsMatchedLine(Order $order, string $amount = '100.00'): array
{
    return ['order_id' => $order->id, 'expected' => $amount, 'received' => $amount];
}

function cdsUnmatchedLine(string $awb = 'CDS-UNKNOWN-AWB'): array
{
    return ['awb' => $awb, 'expected' => '100.00', 'received' => '90.00'];
}

it('rejects the settlement routes without a token', function () {
    $this->getJson('/api/v1/admin/cod-settlements/statements')->assertUnauthorized();
    $this->getJson('/api/v1/admin/cod-settlements/statements/1')->assertUnauthorized();
    $this->postJson('/api/v1/admin/cod-settlements/statements/import', [])->assertUnauthorized();
    $this->postJson('/api/v1/admin/cod-settlements/statements/1/close', [])->assertUnauthorized();
    $this->postJson('/api/v1/admin/cod-settlements/statements/1/accept', [])->assertUnauthorized();
});

it('gates each settlement route on its own permission', function () {
    $statement = cdsStatement([cdsMatchedLine(cdsOrder())]);
    $line = $statement->lines->first();

    cdsAdmin(['cod-settlement.view']);

    $this->getJson('/api/v1/admin/cod-settlements/statements')->assertOk();
    $this->getJson("/api/v1/admin/cod-settlements/statements/{$statement->id}")->assertOk();

    $this->postJson("/api/v1/admin/cod-settlements/statements/{$statement->id}/lines/{$line->id}/match", [
        'order_id' => 1,
        'reason' => 'nope',
    ])->assertForbidden();
    $this->postJson("/api/v1/admin/cod-settlements/statements/{$statement->id}/close", [])->assertForbidden();
    $this->postJson("/api/v1/admin/cod-settlements/statements/{$statement->id}/accept", [])->assertForbidden();
    $this->postJson("/api/v1/admin/cod-settlements/statements/{$statement->id}/reject", ['reason' => 'no'])->assertForbidden();
});

it('lists settlement statements with filters and shows one with its lines', function () {
    $statement = cdsStatement([cdsMatchedLine(cdsOrder())]);
    cdsStatement([cdsMatchedLine(cdsOrder())], ['provider_code' => 'bosta', 'mode' => 'sandbox']);

    cdsAdmin();

    $this->getJson('/api/v1/admin/cod-settlements/statements')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.status', 'open');

    $this->getJson('/api/v1/admin/cod-settlements/statements?provider_code=bosta&mode=sandbox')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.provider_code', 'bosta');

    $this->getJson('/api/v1/admin/cod-settlements/statements?mode=nope')
        ->assertUnprocessable();

    $this->getJson("/api/v1/admin/cod-settlements/statements/{$statement->id}")
        ->assertOk()
        ->assertJsonPath('data.statement_key', $statement->statement_key)
        ->assertJsonPath('data.expected_minor', 10000)
        ->assertJsonPath('data.received_minor', 10000)
        ->assertJsonPath('data.variance_minor', 0)
        ->assertJsonPath('data.lines.0.match_status', 'matched');

    $this->getJson('/api/v1/admin/cod-settlements/statements/999999')->assertNotFound();
});

it('manually matches an unmatched line and audits the decision', function () {
    $order = cdsOrder();
    $statement = cdsStatement([cdsUnmatchedLine()]);
    $line = $statement->lines->first();

    expect($line->match_status)->toBe('unmatched')
        ->and($line->order_id)->toBeNull();

    $admin = cdsAdmin();

    $this->postJson("/api/v1/admin/cod-settlements/statements/{$statement->id}/lines/{$line->id}/match", [
        'order_id' => $order->id,
        'reason' => 'Provider export omits the AWB',
    ])
        ->assertOk()
        ->assertJsonPath('data.order_id', $order->id)
        ->assertJsonPath('data.match_status', 'matched')
        ->assertJsonPath('data.match_method', 'manual');

    expect(CodSettlementMatchAudit::query()->where('line_id', $line->id)->count())->toBe(1);

    $this->postJson("/api/v1/admin/cod-settlements/statements/{$statement->id}/lines/{$line->id}/match", [
        'order_id' => 999999,
        'reason' => 'ghost order',
    ])->assertUnprocessable();

    $this->postJson("/api/v1/admin/cod-settlements/statements/{$statement->id}/lines/{$line->id}/match", [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['order_id', 'reason']);
});

it('accepts and rejects statements explicitly without touching the other', function () {
    $accepted = cdsStatement([cdsMatchedLine(cdsOrder())]);
    $rejected = cdsStatement([cdsMatchedLine(cdsOrder())], ['statement_key' => 'cds-reject-me']);

    cdsAdmin();

    $this->postJson("/api/v1/admin/cod-settlements/statements/{$accepted->id}/accept", ['reason' => 'Finance approval AP-1'])
        ->assertOk()
        ->assertJsonPath('data.acceptance_status', 'accepted');

    // Re-accepting is idempotent, not an error.
    $this->postJson("/api/v1/admin/cod-settlements/statements/{$accepted->id}/accept", [])
        ->assertOk()
        ->assertJsonPath('data.acceptance_status', 'accepted');

    $this->postJson("/api/v1/admin/cod-settlements/statements/{$rejected->id}/reject", ['reason' => 'Wrong period'])
        ->assertOk()
        ->assertJsonPath('data.acceptance_status', 'rejected');

    $this->postJson("/api/v1/admin/cod-settlements/statements/{$rejected->id}/reject", [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['reason']);

    expect($accepted->fresh()->acceptance_status)->toBe('accepted')
        ->and($rejected->fresh()->acceptance_status)->toBe('rejected')
        ->and($accepted->fresh()->superseded_at)->toBeNull();
});

it('blocks closing with unmatched or varying lines and closes a clean statement', function () {
    $dirty = cdsStatement([cdsUnmatchedLine()]);
    $varying = cdsStatement([
        ['order_id' => cdsOrder()->id, 'expected' => '100.00', 'received' => '95.00'],
    ], ['statement_key' => 'cds-varying']);
    $clean = cdsStatement([cdsMatchedLine(cdsOrder())], ['statement_key' => 'cds-clean']);

    cdsAdmin();

    $this->postJson("/api/v1/admin/cod-settlements/statements/{$dirty->id}/close", [])
        ->assertUnprocessable();
    expect($dirty->fresh()->status)->toBe('open');

    // Variance beyond the approved (zero) tolerance never closes on its own.
    $this->postJson("/api/v1/admin/cod-settlements/statements/{$varying->id}/close", ['reason' => 'approved shortfall'])
        ->assertUnprocessable();
    expect($varying->fresh()->status)->toBe('open');

    $this->postJson("/api/v1/admin/cod-settlements/statements/{$clean->id}/close", ['reason' => 'reconciled'])
        ->assertOk()
        ->assertJsonPath('data.status', 'closed');

    expect($clean->fresh()->status)->toBe('closed');
});

it('imports a settlement file once and returns the duplicate on re-import', function () {
    Storage::fake('private');
    cdsAdmin();

    $csv = "order_id,expected,received\n1,100.00,100.00\n";
    $payload = [
        'statement_key' => 'cds-import-1',
        'provider_code' => 'aramex',
        'mode' => 'production',
        'account_code' => 'main',
    ];

    $this->postJson('/api/v1/admin/cod-settlements/statements/import', $payload + [
        'file' => UploadedFile::fake()->createWithContent('statement.csv', $csv),
    ])
        ->assertCreated()
        ->assertJsonPath('data.duplicate', false)
        ->assertJsonPath('data.file.parsed_line_count', 1)
        ->assertJsonPath('data.file.statement_key', 'cds-import-1');

    $this->postJson('/api/v1/admin/cod-settlements/statements/import', $payload + [
        'file' => UploadedFile::fake()->createWithContent('statement.csv', $csv),
    ])
        ->assertOk()
        ->assertJsonPath('data.duplicate', true);

    expect(SettlementImportFile::query()->count())->toBe(1);
});

it('rejects an unsupported settlement file', function () {
    Storage::fake('private');
    cdsAdmin();

    $this->postJson('/api/v1/admin/cod-settlements/statements/import', [
        'statement_key' => 'cds-import-bad',
        'provider_code' => 'aramex',
        'mode' => 'production',
        'account_code' => 'main',
        'file' => UploadedFile::fake()->createWithContent('statement.txt', 'not a statement'),
    ])->assertUnprocessable();

    $this->postJson('/api/v1/admin/cod-settlements/statements/import', [
        'statement_key' => 'cds-import-bad',
        'provider_code' => 'aramex',
        'mode' => 'production',
        'account_code' => 'main',
        'file' => UploadedFile::fake()->createWithContent('statement.csv', "a,b\n1,2\n"),
    ])->assertUnprocessable();

    expect(SettlementImportFile::query()->count())->toBe(0);
});
