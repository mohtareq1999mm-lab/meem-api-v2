<?php

// K4 (import half): brands import ported from legacy Rest/Routes.php lines 160-164,
// BrandImportController, ImportBrandsJob, BrandImportService/BrandRowWriter, BrandsImport and
// FinalizesImportOutcome (docs/specs/catalog/tickets/K4-brands-import.md).

use App\Enums\FileOperationType;
use App\Enums\Permission as P;
use App\Models\Import;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\Catalog\Jobs\ImportBrandsJob;
use Modules\Catalog\Models\Brand;
use Modules\Users\Models\User;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

beforeEach(function () {
    // Heartbeat signals and staged files live on disk and outlive the database between cases.
    File::deleteDirectory(storage_path('app/imports'));
    Storage::fake('imports');
    Storage::fake('local');
});

function brandImportUser(array $permissions = []): User
{
    $user = User::factory()->create(['type' => 'admin']);
    foreach ($permissions as $p) {
        Permission::findOrCreate($p, 'api');
        $user->givePermissionTo($p);
    }
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function brandImportRow(array $overrides = []): Import
{
    return Import::create(array_merge([
        'type' => FileOperationType::BRAND_IMPORT,
        'file_path' => 'imports/brands.xlsx',
        'file_name' => 'brands.xlsx',
        'status' => 'pending',
        'total_rows' => 0,
        'created_by' => User::factory()->create(['type' => 'admin'])->id,
    ], $overrides));
}

function brandWorkbook(array $rows, string $path = 'imports/brands.xlsx'): string
{
    $spreadsheet = new Spreadsheet;
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('brands');
    $sheet->fromArray([
        ['name_en', 'name_ar', 'details_en', 'details_ar', 'status'],
        ...$rows,
    ], null, 'A1');

    Storage::disk('imports')->makeDirectory('imports');
    (new Xlsx($spreadsheet))->save(Storage::disk('imports')->path($path));

    return $path;
}

it('rejects every brand import route without a token', function (string $method, string $uri) {
    $this->json($method, $uri, [])->assertUnauthorized();
})->with([
    ['POST', '/api/v1/brands/import'],
    ['GET', '/api/v1/brands/import/sample'],
    ['GET', '/api/v1/brands/import/1'],
    ['POST', '/api/v1/brands/import/1/cancel'],
    ['GET', '/api/v1/brands/import/1/download-errors'],
]);

it('gates every brand import route on import-brand', function (string $method, string $uri) {
    brandImportUser([]);
    $this->json($method, $uri, [])->assertForbidden();

    brandImportUser([P::IMPORT_BRAND]);
    // A binary sample response has no status() helper; read the base response.
    expect($this->json($method, $uri, [])->baseResponse->getStatusCode())->not->toBe(403);
})->with([
    ['POST', '/api/v1/brands/import'],
    ['GET', '/api/v1/brands/import/sample'],
    ['GET', '/api/v1/brands/import/1'],
    ['POST', '/api/v1/brands/import/1/cancel'],
    ['GET', '/api/v1/brands/import/1/download-errors'],
]);

it('serves the brand sample workbook and 404s when it is missing', function () {
    brandImportUser([P::IMPORT_BRAND]);

    $res = $this->get('/api/v1/brands/import/sample')->assertOk();
    expect($res->headers->get('content-disposition'))->toContain('brand-import-sample.xlsx');

    config()->set('import.samples.brand', base_path('Modules/Catalog/resources/brands/missing.xlsx'));
    $this->getJson('/api/v1/brands/import/sample')->assertNotFound();
});

it('stores an upload, writes the progress signal and dispatches the job', function () {
    Queue::fake();
    $user = brandImportUser([P::IMPORT_BRAND]);

    $res = $this->post('/api/v1/brands/import', [
        'file' => UploadedFile::fake()->create('brands.xlsx', 8, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'),
    ], ['Accept' => 'application/json'])->assertStatus(202);

    $row = Import::findOrFail($res->json('data.import_id'));
    expect($row->type)->toBe(FileOperationType::BRAND_IMPORT)
        ->and($row->status)->toBe('pending')
        ->and($row->created_by)->toBe($user->id)
        ->and($row->file_name)->toBe('brands.xlsx');

    Storage::disk('imports')->assertExists($row->file_path);
    Queue::assertPushed(ImportBrandsJob::class);
});

it('replays a repeated idempotency key instead of importing twice', function () {
    Queue::fake();
    brandImportUser([P::IMPORT_BRAND]);

    $file = fn () => UploadedFile::fake()->create('brands.xlsx', 8, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

    $first = $this->post('/api/v1/brands/import', ['file' => $file()], ['Accept' => 'application/json', 'Idempotency-Key' => 'k1'])->assertStatus(202);
    $second = $this->post('/api/v1/brands/import', ['file' => $file()], ['Accept' => 'application/json', 'Idempotency-Key' => 'k1'])->assertStatus(202);

    expect($second->json('data.import_id'))->toBe($first->json('data.import_id'))
        ->and(Import::whereOperationType(FileOperationType::BRAND_IMPORT)->count())->toBe(1);
});

it('answers the brand import status envelope with progress and no-cache headers', function () {
    $user = brandImportUser([P::IMPORT_BRAND]);
    $row = brandImportRow(['created_by' => $user->id, 'status' => 'completed', 'total_rows' => 4, 'processed_rows' => 4, 'success_rows' => 3, 'failed_rows' => 1]);

    $res = $this->getJson("/api/v1/brands/import/{$row->id}")->assertOk();

    $res->assertJsonPath('data.status', 'completed')
        ->assertJsonPath('data.progress', 100)
        ->assertJsonPath('data.successful_rows', 3)
        ->assertJsonPath('data.failed_rows', 1)
        ->assertJsonPath('data.error_count', 0);

    expect($res->headers->get('Cache-Control'))->toContain('no-store');
});

it('cancels a pending brand import and answers 409 on a terminal one', function () {
    $user = brandImportUser([P::IMPORT_BRAND]);
    $row = brandImportRow(['created_by' => $user->id]);

    $this->postJson("/api/v1/brands/import/{$row->id}/cancel")
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled');
    expect($row->fresh()->status)->toBe('cancelled');

    $done = brandImportRow(['created_by' => $user->id, 'status' => 'completed']);
    $this->postJson("/api/v1/brands/import/{$done->id}/cancel")->assertStatus(409);
});

it('answers 404 without errors and an xlsx report when rows failed', function () {
    $user = brandImportUser([P::IMPORT_BRAND]);

    $clean = brandImportRow(['created_by' => $user->id]);
    $this->getJson("/api/v1/brands/import/{$clean->id}/download-errors")->assertNotFound();

    $failed = brandImportRow(['created_by' => $user->id, 'errors' => [
        ['sheet' => 'brands', 'row' => 2, 'name_en' => 'X', 'name_ar' => '', 'error_message' => 'Arabic name is required'],
    ]]);
    $res = $this->get("/api/v1/brands/import/{$failed->id}/download-errors")->assertOk();

    expect($res->headers->get('content-disposition'))->toContain('failed_brand_import_rows_'.$failed->id);
});

it('imports brands end to end and records failed rows', function () {
    brandWorkbook([
        ['Alpha', 'ألفا', 'd', 'و', '1'],
        ['Beta', 'بيتا', 'd', 'و', '0'],
        ['NoArabic', '', 'd', 'و', '1'],
    ]);

    $row = brandImportRow();
    (new ImportBrandsJob($row->id))->handle();

    $row->refresh();
    expect($row->status)->toBe('completed_with_errors')
        ->and($row->success_rows)->toBe(2)
        ->and($row->failed_rows)->toBe(1)
        ->and($row->errors)->toHaveCount(1);

    expect(Brand::count())->toBe(2);
    $alpha = Brand::where('slug', 'alpha')->firstOrFail();
    expect($alpha->getTranslation('name', 'en'))->toBe('Alpha')
        ->and($alpha->getTranslation('name', 'ar'))->toBe('ألفا')
        ->and((int) $alpha->status)->toBe(1);
});

it('updates an existing brand in place on re-import', function () {
    Brand::create(['name' => ['en' => 'Alpha', 'ar' => 'قديم'], 'details' => ['en' => 'd', 'ar' => 'و'], 'slug' => 'alpha', 'status' => true]);
    brandWorkbook([['Alpha', 'جديد', 'd2', 'و2', '0']]);

    $row = brandImportRow();
    (new ImportBrandsJob($row->id))->handle();

    expect(Brand::count())->toBe(1);
    $alpha = Brand::firstOrFail();
    expect($alpha->getTranslation('name', 'ar'))->toBe('جديد')
        ->and((int) $alpha->status)->toBe(0);
});

it('marks a brand import failed when the row is not a brand import', function () {
    $row = brandImportRow(['type' => FileOperationType::PRODUCT_EXPORT]);

    (new ImportBrandsJob($row->id))->handle();

    expect($row->fresh()->status)->toBe('failed');
});
