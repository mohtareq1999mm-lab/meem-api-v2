<?php

// K4 (export half): brands export ported from legacy Rest/Routes.php lines 165-169,
// BrandExportController, ExportBrandsJob and BrandsExport
// (docs/specs/catalog/tickets/K4-brands-export.md).

use App\Enums\FileOperationType;
use App\Enums\Permission as P;
use App\Enums\Role;
use App\Models\Import;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\Catalog\Jobs\ExportBrandsJob;
use Modules\Catalog\Models\Brand;
use Modules\Users\Models\User;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

beforeEach(function () {
    // Heartbeat signals live on disk and outlive the database between cases.
    File::deleteDirectory(storage_path('app/imports'));
});

function brandExportUser(array $permissions = []): User
{
    $user = User::factory()->create(['type' => 'admin']);
    foreach ($permissions as $p) {
        Permission::findOrCreate($p, 'api');
        $user->givePermissionTo($p);
    }
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function brandExportRow(array $overrides = []): Import
{
    return Import::create(array_merge([
        'type' => FileOperationType::BRAND_EXPORT,
        'file_path' => '',
        'file_name' => '',
        'status' => 'pending',
        'total_rows' => 0,
        'created_by' => User::factory()->create(['type' => 'admin'])->id,
    ], $overrides));
}

function brandExportBrand(array $overrides = []): Brand
{
    static $n = 0;
    $n++;

    return Brand::create(array_merge([
        'name' => ['en' => "Brand {$n}", 'ar' => "ماركة {$n}"],
        'details' => ['en' => 'd', 'ar' => 'و'],
        'slug' => "brand-export-{$n}",
        'status' => true,
    ], $overrides));
}

it('rejects every brand export route without a token', function (string $method, string $uri) {
    $this->json($method, $uri, [])->assertUnauthorized();
})->with([
    ['GET', '/api/v1/brands/export'],
    ['POST', '/api/v1/brands/export'],
    ['GET', '/api/v1/brands/export/1'],
    ['GET', '/api/v1/brands/export/1/download'],
    ['POST', '/api/v1/brands/export/1/cancel'],
]);

it('gates every brand export route on export-brand', function (string $method, string $uri) {
    brandExportUser([]);
    $this->json($method, $uri, [])->assertForbidden();

    brandExportUser([P::EXPORT_BRAND]);
    expect($this->json($method, $uri, [])->status())->not->toBe(403);
})->with([
    ['GET', '/api/v1/brands/export'],
    ['POST', '/api/v1/brands/export'],
    ['GET', '/api/v1/brands/export/1'],
    ['GET', '/api/v1/brands/export/1/download'],
    ['POST', '/api/v1/brands/export/1/cancel'],
]);

it('starts a brand export and dispatches the job', function () {
    Queue::fake();
    $user = brandExportUser([P::EXPORT_BRAND]);

    $res = $this->getJson('/api/v1/brands/export')->assertStatus(202);
    $res->assertJsonPath('data.status', 'pending');

    $row = Import::findOrFail($res->json('data.export_id'));
    expect($row->type)->toBe(FileOperationType::BRAND_EXPORT)
        ->and($row->status)->toBe('pending')
        ->and($row->created_by)->toBe($user->id)
        ->and($row->file_path)->toBe('')
        ->and($row->file_name)->toBe('');

    Queue::assertPushed(ExportBrandsJob::class);
});

it('replays the same brand export for a repeated idempotency key', function () {
    Queue::fake();
    brandExportUser([P::EXPORT_BRAND]);

    $first = $this->getJson('/api/v1/brands/export', ['Idempotency-Key' => 'abc'])->assertStatus(202);
    $second = $this->getJson('/api/v1/brands/export', ['Idempotency-Key' => 'abc'])->assertStatus(202);

    expect($second->json('data.export_id'))->toBe($first->json('data.export_id'))
        ->and(Import::whereOperationType(FileOperationType::BRAND_EXPORT)->count())->toBe(1);
});

it('answers the brand status envelope with no-cache headers', function () {
    $user = brandExportUser([P::EXPORT_BRAND]);
    $row = brandExportRow(['created_by' => $user->id, 'total_rows' => 2, 'processed_rows' => 2, 'success_rows' => 2]);

    $res = $this->getJson("/api/v1/brands/export/{$row->id}")->assertOk();

    $res->assertJsonPath('status', 200)
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.id', $row->id)
        ->assertJsonPath('data.successful_rows', 2)
        ->assertJsonPath('data.error_count', 0);

    expect($res->headers->get('Cache-Control'))->toContain('no-store');
});

it('answers 404 for another user brand export and lets a super admin read it', function () {
    $owner = brandExportUser([P::EXPORT_BRAND]);
    $row = brandExportRow(['created_by' => $owner->id]);

    brandExportUser([P::EXPORT_BRAND]);
    $this->getJson("/api/v1/brands/export/{$row->id}")->assertNotFound();

    $admin = User::factory()->create(['type' => 'admin']);
    Spatie\Permission\Models\Role::create(['name' => Role::SUPER_ADMIN, 'display_name' => 'Super Admin', 'guard_name' => 'api']);
    $admin->assignRole(Role::SUPER_ADMIN);
    Permission::findOrCreate(P::EXPORT_BRAND, 'api');
    $admin->givePermissionTo(P::EXPORT_BRAND);
    Sanctum::actingAs($admin, ['*'], 'sanctum');

    $this->getJson("/api/v1/brands/export/{$row->id}")->assertOk();
});

it('cancels a pending brand export and answers 409 on a terminal one', function () {
    $user = brandExportUser([P::EXPORT_BRAND]);
    $row = brandExportRow(['created_by' => $user->id]);

    $this->postJson("/api/v1/brands/export/{$row->id}/cancel")
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled');
    expect($row->fresh()->status)->toBe('cancelled');

    $done = brandExportRow(['created_by' => $user->id, 'status' => 'completed']);
    $this->postJson("/api/v1/brands/export/{$done->id}/cancel")->assertStatus(409);
});

it('answers 409 for a brand download that is not ready and serves the completed file', function () {
    Storage::fake('imports');
    $user = brandExportUser([P::EXPORT_BRAND]);

    $pending = brandExportRow(['created_by' => $user->id, 'status' => 'processing']);
    $this->getJson("/api/v1/brands/export/{$pending->id}/download")->assertStatus(409);

    Storage::disk('imports')->put('brands.xlsx', 'xlsx-bytes');
    $ready = brandExportRow(['created_by' => $user->id, 'status' => 'completed', 'file_path' => 'brands.xlsx', 'file_name' => 'brands.xlsx']);

    $res = $this->get("/api/v1/brands/export/{$ready->id}/download")->assertOk();
    expect($res->headers->get('content-type'))->toContain('spreadsheetml')
        ->and($res->headers->get('content-disposition'))->toContain('brands.xlsx');
});

it('writes the brands workbook and marks the export completed', function () {
    Storage::fake('imports');
    brandExportBrand(['name' => ['en' => 'Alpha', 'ar' => 'ألفا']]);
    brandExportBrand(['name' => ['en' => 'Beta', 'ar' => 'بيتا']]);

    $row = brandExportRow();
    (new ExportBrandsJob($row->id))->handle();

    $row->refresh();
    expect($row->status)->toBe('completed')
        ->and($row->total_rows)->toBe(2)
        ->and($row->processed_rows)->toBe(2)
        ->and($row->failed_rows)->toBe(0)
        ->and($row->file_path)->not->toBe('');

    Storage::disk('imports')->assertExists($row->file_path);

    $sheet = IOFactory::load(Storage::disk('imports')->path($row->file_path))->getActiveSheet();
    $rows = $sheet->toArray();

    expect($rows[0])->toBe(['name_en', 'name_ar', 'details_en', 'details_ar', 'status', 'image_desktop_url', 'image_mobile_url'])
        ->and($rows[1][0])->toBe('Alpha')
        ->and($rows[1][1])->toBe('ألفا')
        ->and($rows[2][0])->toBe('Beta')
        ->and($rows[1][4])->toBe('1');
});

it('marks a brand export failed when the row is not a brand export', function () {
    Storage::fake('imports');
    $row = brandExportRow(['type' => FileOperationType::PRODUCT_EXPORT]);

    (new ExportBrandsJob($row->id))->handle();

    expect($row->fresh()->status)->toBe('failed');
});
