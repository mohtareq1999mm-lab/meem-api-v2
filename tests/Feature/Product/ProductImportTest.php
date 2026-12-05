<?php

// K6c2: products import (legacy Rest/Routes.php 262 and 268-274),
// ProductImportController, ProductImportRequest, the ImportProductsJob family
// and the import half of the product workbook schema.

use App\Enums\FileOperationType;
use App\Enums\ImportStatus;
use App\Enums\Permission as P;
use App\Enums\Role;
use App\Models\Import;
use App\Services\Import\ImportReport;
use App\Services\Import\ProductImportService;
use App\Services\Import\RunOutcome;
use App\Services\Import\SsrfGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\Product\Imports\ProductsImport;
use Modules\Product\Jobs\ImportProductsJob;
use Modules\Product\Workbook\ProductWorkbookSchema;
use Modules\Users\Models\User;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role as SpatieRole;

uses(RefreshDatabase::class);

beforeEach(function () {
    // Heartbeat signals and staged files live on disk and outlive the database.
    File::deleteDirectory(storage_path('app/imports'));
    File::deleteDirectory(storage_path('app/private'));
});

function importUser(array $permissions = [], string $type = 'admin'): User
{
    $user = User::factory()->create(['type' => $type]);
    foreach ($permissions as $p) {
        Permission::findOrCreate($p, 'api');
        $user->givePermissionTo($p);
    }
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function importRow(array $overrides = []): Import
{
    return Import::create(array_merge([
        'type' => FileOperationType::PRODUCT_IMPORT,
        'file_path' => 'imports/workbook.xlsx',
        'file_name' => 'workbook.xlsx',
        'status' => 'pending',
        'total_rows' => 0,
        'created_by' => User::factory()->create(['type' => 'admin'])->id,
    ], $overrides));
}

function workbookUpload(): UploadedFile
{
    $spreadsheet = new Spreadsheet;
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle(ProductWorkbookSchema::title(ProductWorkbookSchema::PRODUCTS));
    $sheet->fromArray(ProductWorkbookSchema::headings(ProductWorkbookSchema::PRODUCTS), null, 'A1');

    $path = sys_get_temp_dir().'/product-import-'.uniqid().'.xlsx';
    (new Xlsx($spreadsheet))->save($path);

    return new UploadedFile(
        $path,
        'products.xlsx',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        null,
        true
    );
}

// ---- routes ----

it('rejects every import route without a token', function (string $method, string $uri) {
    $this->json($method, $uri, [])->assertUnauthorized();
})->with([
    ['GET', '/api/v1/products/import/sample'],
    ['POST', '/api/v1/products/import'],
    ['GET', '/api/v1/products/import/1'],
    ['POST', '/api/v1/products/import/1/cancel'],
    ['POST', '/api/v1/products/import/1/retry'],
    ['GET', '/api/v1/products/import/1/download-errors'],
]);

it('gates every import route on import-product', function (string $method, string $uri) {
    importUser([]);
    $this->json($method, $uri, [])->assertForbidden();

    importUser([P::IMPORT_PRODUCT]);
    expect($this->json($method, $uri, [])->getStatusCode())->not->toBe(403);
})->with([
    ['GET', '/api/v1/products/import/sample'],
    ['POST', '/api/v1/products/import'],
    ['GET', '/api/v1/products/import/1'],
    ['POST', '/api/v1/products/import/1/cancel'],
    ['POST', '/api/v1/products/import/1/retry'],
    ['GET', '/api/v1/products/import/1/download-errors'],
]);

// ---- sample ----

it('downloads the product import sample', function () {
    importUser([P::IMPORT_PRODUCT]);

    $response = $this->get('/api/v1/products/import/sample');

    $response->assertOk();
    expect($response->headers->get('content-disposition'))->toContain('product-import-sample.xlsx');
});

it('returns 404 when the sample file is missing', function () {
    importUser([P::IMPORT_PRODUCT]);
    config(['import.samples.product' => '/tmp/does-not-exist.xlsx']);

    $this->get('/api/v1/products/import/sample')->assertNotFound();
});

// ---- import ----

it('stores the workbook, creates the import row and dispatches the job', function () {
    Queue::fake();
    Storage::fake('imports');
    $user = importUser([P::IMPORT_PRODUCT]);

    $response = $this->post('/api/v1/products/import', ['file' => workbookUpload()]);

    $response->assertStatus(202);
    $response->assertJsonPath('success', true);
    $response->assertJsonPath('data.status', 'pending');

    $import = Import::sole();
    expect($import->created_by)->toBe($user->id);
    expect($import->type)->toBe(FileOperationType::PRODUCT_IMPORT);
    Storage::disk('imports')->assertExists($import->file_path);
    Queue::assertPushed(ImportProductsJob::class);
});

it('validates the uploaded file', function (array $payload) {
    Queue::fake();
    importUser([P::IMPORT_PRODUCT]);

    $this->postJson('/api/v1/products/import', $payload)->assertStatus(422);
    Queue::assertNothingPushed();
})->with([
    'missing file' => [[]],
]);

it('rejects a file with a disallowed extension', function () {
    Queue::fake();
    importUser([P::IMPORT_PRODUCT]);

    $file = UploadedFile::fake()->create('notes.txt', 10, 'text/plain');

    $this->postJson('/api/v1/products/import', ['file' => $file])->assertStatus(422);
    Queue::assertNothingPushed();
});

// ---- status ----

it('returns the import status with the counter invariant applied', function () {
    $user = importUser([P::IMPORT_PRODUCT]);
    $import = importRow([
        'created_by' => $user->id,
        'status' => 'processing',
        'total_rows' => 10,
        'processed_rows' => 12,
        'success_rows' => 7,
        'failed_rows' => 5,
    ]);

    $response = $this->getJson("/api/v1/products/import/{$import->id}");

    $response->assertOk();
    $response->assertJsonPath('data.id', $import->id);
    $response->assertJsonPath('data.status', 'processing');
    $response->assertJsonPath('data.processed_rows', 10);
    $response->assertJsonPath('data.success_rows', 7);
    $response->assertJsonPath('data.failed_rows', 5);
});

it('hides another admin import and shows it to a super admin', function () {
    $owner = User::factory()->create(['type' => 'admin']);
    $import = importRow(['created_by' => $owner->id]);

    importUser([P::IMPORT_PRODUCT]);
    $this->getJson("/api/v1/products/import/{$import->id}")->assertNotFound();

    $superAdmin = User::factory()->create(['type' => 'admin']);
    SpatieRole::create(['name' => Role::SUPER_ADMIN, 'display_name' => 'Super Admin', 'guard_name' => 'api']);
    $superAdmin->assignRole(Role::SUPER_ADMIN);
    Permission::findOrCreate(P::IMPORT_PRODUCT, 'api');
    $superAdmin->givePermissionTo(P::IMPORT_PRODUCT);
    Sanctum::actingAs($superAdmin, ['*'], 'sanctum');

    $this->getJson("/api/v1/products/import/{$import->id}")->assertOk();
});

// ---- cancel ----

it('cancels a pending import', function () {
    $user = importUser([P::IMPORT_PRODUCT]);
    $import = importRow(['created_by' => $user->id]);

    $response = $this->postJson("/api/v1/products/import/{$import->id}/cancel");

    $response->assertOk();
    $response->assertJsonPath('data.status', ImportStatus::CANCELLED);
    expect($import->fresh()->status)->toBe(ImportStatus::CANCELLED);
});

it('treats a second cancel as idempotent success', function () {
    $user = importUser([P::IMPORT_PRODUCT]);
    $import = importRow(['created_by' => $user->id, 'status' => ImportStatus::CANCELLED]);

    $this->postJson("/api/v1/products/import/{$import->id}/cancel")
        ->assertOk()
        ->assertJsonPath('data.status', ImportStatus::CANCELLED);
});

it('refuses to cancel a terminal import', function () {
    $user = importUser([P::IMPORT_PRODUCT]);
    $import = importRow(['created_by' => $user->id, 'status' => 'completed']);

    $this->postJson("/api/v1/products/import/{$import->id}/cancel")->assertStatus(409);
    expect($import->fresh()->status)->toBe('completed');
});

// ---- retry ----

it('retries a failed import whose workbook is still stored', function () {
    Queue::fake();
    Storage::fake('imports');
    $user = importUser([P::IMPORT_PRODUCT]);
    Storage::disk('imports')->put('imports/workbook.xlsx', 'xlsx');
    $import = importRow(['created_by' => $user->id, 'status' => 'failed', 'failed_rows' => 3]);

    $response = $this->postJson("/api/v1/products/import/{$import->id}/retry");

    $response->assertStatus(202);
    $response->assertJsonPath('data.status', 'pending');
    expect($import->fresh()->status)->toBe('pending');
    expect($import->fresh()->failed_rows)->toBe(0);
    Queue::assertPushed(ImportProductsJob::class);
});

it('refuses to retry an import that is not failed', function () {
    Queue::fake();
    $user = importUser([P::IMPORT_PRODUCT]);
    $import = importRow(['created_by' => $user->id, 'status' => 'processing']);

    $this->postJson("/api/v1/products/import/{$import->id}/retry")->assertStatus(409);
    Queue::assertNothingPushed();
});

it('refuses to retry when the workbook is gone', function () {
    Queue::fake();
    Storage::fake('imports');
    $user = importUser([P::IMPORT_PRODUCT]);
    $import = importRow(['created_by' => $user->id, 'status' => 'failed']);

    $this->postJson("/api/v1/products/import/{$import->id}/retry")->assertStatus(409);
    Queue::assertNothingPushed();
});

// ---- error report ----

it('returns 404 for the error report when the import has no errors', function () {
    $user = importUser([P::IMPORT_PRODUCT]);
    $import = importRow(['created_by' => $user->id, 'errors' => null]);

    $this->getJson("/api/v1/products/import/{$import->id}/download-errors")->assertNotFound();
});

it('downloads the error report as an xlsx', function () {
    $user = importUser([P::IMPORT_PRODUCT]);
    $import = importRow([
        'created_by' => $user->id,
        'errors' => [[
            'sheet' => 'products',
            'row' => 4,
            'sku' => 'SKU-1',
            'error_message' => 'Invalid price',
        ]],
    ]);

    $response = $this->get("/api/v1/products/import/{$import->id}/download-errors");

    $response->assertOk();
    expect($response->headers->get('content-disposition'))
        ->toContain("failed_import_rows_{$import->id}.xlsx");
});

// ---- schema ----

it('builds one importer per workbook sheet and keeps images last', function () {
    $importers = ProductWorkbookSchema::importers();

    expect(array_keys($importers))->toBe([
        ProductWorkbookSchema::PRODUCTS,
        ProductWorkbookSchema::PRODUCT_BARCODES,
        ProductWorkbookSchema::PRODUCT_VARIANTS,
        ProductWorkbookSchema::CATEGORIES,
        ProductWorkbookSchema::BRANDS,
        ProductWorkbookSchema::TAGS,
        ProductWorkbookSchema::IMAGES,
    ]);

    $sheets = (new ProductsImport(new ProductImportService))->sheets();
    expect(array_keys($sheets))->toBe(array_map(
        fn (string $key): string => ProductWorkbookSchema::title($key),
        array_keys($importers)
    ));

    $withoutImages = (new ProductsImport(new ProductImportService, false))->sheets();
    expect($withoutImages)->not->toHaveKey(ProductWorkbookSchema::title(ProductWorkbookSchema::IMAGES));
});

it('reads the image cell as one url or a pipe separated gallery', function () {
    expect(ProductWorkbookSchema::imageUrls(['image' => 'https://a.test/1.png']))
        ->toBe(['https://a.test/1.png']);

    expect(ProductWorkbookSchema::imageUrls(['images' => 'https://a.test/1.png| https://a.test/2.png ']))
        ->toBe(['https://a.test/1.png', 'https://a.test/2.png']);

    expect(ProductWorkbookSchema::imageUrls([]))->toBe([]);
});

// ---- outcome and guard units ----

it('derives the terminal status and clamps counters through RunOutcome', function () {
    $completed = RunOutcome::fromCounts(5, 0, 5);
    expect($completed->status())->toBe('completed');

    $partial = RunOutcome::fromCounts(4, 1, 5);
    expect($partial->status())->toBe('completed_with_errors');

    $failed = RunOutcome::fromCounts(0, 5, 5);
    expect($failed->status())->toBe(ImportStatus::FAILED);

    $overcounted = RunOutcome::fromCounts(9, 4, 10);
    expect($overcounted->clampedProcessed())->toBe(10);
    expect($overcounted->clampedSuccess())->toBe(9);
    expect($overcounted->clampedFailed())->toBe(4);
});

it('caps the error report at the RunOutcome error cap', function () {
    $errors = array_fill(0, RunOutcome::ERROR_CAP + 5, ['error_message' => 'x']);
    $outcome = RunOutcome::fromCounts(0, count($errors), count($errors), $errors);

    expect($outcome->errors())->toHaveCount(RunOutcome::ERROR_CAP);
    expect($outcome->downloadAvailable())->toBeTrue();
});

it('keeps the persisted error list when merging a chunk report', function () {
    $merged = ImportReport::mergePersisted(
        [['sheet' => 'products', 'row' => 2, 'sku' => 'A', 'error_message' => 'one']],
        [['sheet' => 'images', 'row' => 2, 'sku' => 'A', 'error_message' => 'two']]
    );

    expect($merged)->toHaveCount(2);
});

it('blocks private and reserved hosts in the ssrf guard', function (string $ip, bool $blocked) {
    expect((new SsrfGuard)->isBlockedIp($ip))->toBe($blocked);
})->with([
    ['127.0.0.1', true],
    ['10.0.0.5', true],
    ['192.168.1.10', true],
    ['169.254.169.254', true],
    ['::1', true],
    ['fd00::1', true],
    ['::ffff:127.0.0.1', true],
    ['8.8.8.8', false],
    ['1.1.1.1', false],
]);
