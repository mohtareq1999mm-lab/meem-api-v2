<?php

// K5: categories import ported from legacy Rest/Routes.php lines 172-176,
// CategoryImportController, ImportCategoriesJob, CategoryImportService/CategoryRowWriter/
// CategoryHierarchyLinker, CategoriesImport and FinalizesImportOutcome
// (docs/specs/catalog/tickets/K5-categories.md).

use App\Enums\FileOperationType;
use App\Enums\Permission as P;
use App\Models\Import;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\Catalog\Jobs\ImportCategoriesJob;
use Modules\Catalog\Models\Category;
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

function categoryImportUser(array $permissions = []): User
{
    $user = User::factory()->create(['type' => 'admin']);
    foreach ($permissions as $p) {
        Permission::findOrCreate($p, 'api');
        $user->givePermissionTo($p);
    }
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function categoryImportRow(array $overrides = []): Import
{
    return Import::create(array_merge([
        'type' => FileOperationType::CATEGORY_IMPORT,
        'file_path' => 'imports/categories.xlsx',
        'file_name' => 'categories.xlsx',
        'status' => 'pending',
        'total_rows' => 0,
        'created_by' => User::factory()->create(['type' => 'admin'])->id,
    ], $overrides));
}

function categoryWorkbook(array $rows, string $path = 'imports/categories.xlsx'): string
{
    $spreadsheet = new Spreadsheet;
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('categories');
    $sheet->fromArray([
        ['name_en', 'name_ar', 'details_en', 'details_ar', 'parent_name_en', 'status', 'is_featured'],
        ...$rows,
    ], null, 'A1');

    Storage::disk('imports')->makeDirectory('imports');
    (new Xlsx($spreadsheet))->save(Storage::disk('imports')->path($path));

    return $path;
}

it('rejects every category import route without a token', function (string $method, string $uri) {
    $this->json($method, $uri, [])->assertUnauthorized();
})->with([
    ['POST', '/api/v1/categories/import'],
    ['GET', '/api/v1/categories/import/sample'],
    ['GET', '/api/v1/categories/import/1'],
    ['POST', '/api/v1/categories/import/1/cancel'],
    ['GET', '/api/v1/categories/import/1/download-errors'],
]);

it('gates every category import route on import-category', function (string $method, string $uri) {
    categoryImportUser([]);
    $this->json($method, $uri, [])->assertForbidden();

    categoryImportUser([P::IMPORT_CATEGORY]);
    // A binary sample response has no status() helper; read the base response.
    expect($this->json($method, $uri, [])->baseResponse->getStatusCode())->not->toBe(403);
})->with([
    ['POST', '/api/v1/categories/import'],
    ['GET', '/api/v1/categories/import/sample'],
    ['GET', '/api/v1/categories/import/1'],
    ['POST', '/api/v1/categories/import/1/cancel'],
    ['GET', '/api/v1/categories/import/1/download-errors'],
]);

it('serves the category sample workbook and 404s when it is missing', function () {
    categoryImportUser([P::IMPORT_CATEGORY]);

    $res = $this->get('/api/v1/categories/import/sample')->assertOk();
    expect($res->headers->get('content-disposition'))->toContain('category-import-sample.xlsx');

    config()->set('import.samples.category', base_path('Modules/Catalog/resources/categories/missing.xlsx'));
    $this->getJson('/api/v1/categories/import/sample')->assertNotFound();
});

it('stores an upload, writes the progress signal and dispatches the job', function () {
    Queue::fake();
    $user = categoryImportUser([P::IMPORT_CATEGORY]);

    $res = $this->post('/api/v1/categories/import', [
        'file' => UploadedFile::fake()->create('categories.xlsx', 8, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'),
    ], ['Accept' => 'application/json'])->assertStatus(202);

    $row = Import::findOrFail($res->json('data.import_id'));
    expect($row->type)->toBe(FileOperationType::CATEGORY_IMPORT)
        ->and($row->status)->toBe('pending')
        ->and($row->created_by)->toBe($user->id)
        ->and($row->file_name)->toBe('categories.xlsx');

    Storage::disk('imports')->assertExists($row->file_path);
    Queue::assertPushed(ImportCategoriesJob::class);
});

it('answers the category import status envelope with progress and no-cache headers', function () {
    $user = categoryImportUser([P::IMPORT_CATEGORY]);
    $row = categoryImportRow(['created_by' => $user->id, 'status' => 'completed', 'total_rows' => 4, 'processed_rows' => 4, 'success_rows' => 3, 'failed_rows' => 1]);

    $res = $this->getJson("/api/v1/categories/import/{$row->id}")->assertOk();

    $res->assertJsonPath('data.status', 'completed')
        ->assertJsonPath('data.progress', 100)
        ->assertJsonPath('data.successful_rows', 3)
        ->assertJsonPath('data.failed_rows', 1)
        ->assertJsonPath('data.error_count', 0);

    expect($res->headers->get('Cache-Control'))->toContain('no-store');
});

it('hides another admin category import from a non-super-admin', function () {
    $owner = User::factory()->create(['type' => 'admin']);
    $row = categoryImportRow(['created_by' => $owner->id]);

    categoryImportUser([P::IMPORT_CATEGORY]);
    $this->getJson("/api/v1/categories/import/{$row->id}")->assertNotFound();
});

it('cancels a pending category import and refuses a terminal one', function () {
    $user = categoryImportUser([P::IMPORT_CATEGORY]);
    $row = categoryImportRow(['created_by' => $user->id]);

    $this->postJson("/api/v1/categories/import/{$row->id}/cancel")
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled');
    expect($row->fresh()->status)->toBe('cancelled');

    $this->postJson("/api/v1/categories/import/{$row->id}/cancel")->assertStatus(409);
});

it('404s the error report when the run recorded no errors', function () {
    $user = categoryImportUser([P::IMPORT_CATEGORY]);
    $row = categoryImportRow(['created_by' => $user->id, 'status' => 'completed', 'errors' => []]);

    $this->getJson("/api/v1/categories/import/{$row->id}/download-errors")->assertNotFound();
});

it('downloads the error report as an xlsx when the run recorded errors', function () {
    $user = categoryImportUser([P::IMPORT_CATEGORY]);
    $row = categoryImportRow([
        'created_by' => $user->id,
        'status' => 'completed_with_errors',
        'errors' => [[
            'sheet' => 'categories',
            'row' => 3,
            'name_en' => 'Phones',
            'name_ar' => '',
            'parent_name_en' => '',
            'error_message' => 'Arabic name is required',
        ]],
    ]);

    $res = $this->get("/api/v1/categories/import/{$row->id}/download-errors")->assertOk();
    expect($res->headers->get('content-disposition'))->toContain("failed_category_import_rows_{$row->id}");
});

it('imports a workbook: creates categories, links the parent and completes', function () {
    $user = categoryImportUser([P::IMPORT_CATEGORY]);
    $path = categoryWorkbook([
        ['Electronics', 'الكترونيات', '', '', '', '1', '1'],
        ['Phones', 'هواتف', '', '', 'Electronics', '1', '0'],
    ]);
    $row = categoryImportRow(['created_by' => $user->id, 'file_path' => $path]);

    (new ImportCategoriesJob($row->id))->handle();

    $row->refresh();
    expect($row->status)->toBe('completed')
        ->and($row->success_rows)->toBe(2)
        ->and($row->failed_rows)->toBe(0);

    $parent = Category::where('slug', 'electronics')->firstOrFail();
    $child = Category::where('slug', 'phones')->firstOrFail();

    expect($child->parent_id)->toBe($parent->id)
        ->and($parent->getTranslation('name', 'ar', false))->toBe('الكترونيات')
        ->and((int) $parent->is_featured)->toBe(1);
});

it('records row errors and finishes completed_with_errors', function () {
    $user = categoryImportUser([P::IMPORT_CATEGORY]);
    $path = categoryWorkbook([
        ['Electronics', 'الكترونيات', '', '', '', '1', '0'],
        ['Broken', '', '', '', '', '1', '0'],
    ]);
    $row = categoryImportRow(['created_by' => $user->id, 'file_path' => $path]);

    (new ImportCategoriesJob($row->id))->handle();

    $row->refresh();
    expect($row->status)->toBe('completed_with_errors')
        ->and($row->success_rows)->toBe(1)
        ->and($row->failed_rows)->toBe(1)
        ->and($row->errors[0]['row'])->toBe(3);
});

it('updates an existing category in place on re-import', function () {
    $user = categoryImportUser([P::IMPORT_CATEGORY]);
    $path = categoryWorkbook([['Electronics', 'الكترونيات', 'first', '', '', '1', '0']]);
    $row = categoryImportRow(['created_by' => $user->id, 'file_path' => $path]);
    (new ImportCategoriesJob($row->id))->handle();

    $path2 = categoryWorkbook([['Electronics', 'الكترونيات', 'second', '', '', '1', '1']], 'imports/categories2.xlsx');
    $row2 = categoryImportRow(['created_by' => $user->id, 'file_path' => $path2]);
    (new ImportCategoriesJob($row2->id))->handle();

    expect(Category::where('slug', 'electronics')->count())->toBe(1);
    $category = Category::where('slug', 'electronics')->firstOrFail();
    expect($category->getTranslation('details', 'en', false))->toBe('second')
        ->and((int) $category->is_featured)->toBe(1);
});

it('fails the run when the operation type is not a category import', function () {
    $user = categoryImportUser([P::IMPORT_CATEGORY]);
    $row = categoryImportRow(['created_by' => $user->id, 'type' => FileOperationType::CATEGORY_EXPORT]);

    (new ImportCategoriesJob($row->id))->handle();

    $row->refresh();
    expect($row->status)->toBe('failed')
        ->and($row->errors[0]['sheet'])->toBe('system');
});
