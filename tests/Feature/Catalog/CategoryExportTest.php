<?php

// K5: categories export ported from legacy Rest/Routes.php lines 177-180,
// CategoryExportController, ExportCategoriesJob and CategoriesExport
// (docs/specs/catalog/tickets/K5-categories.md).

use App\Enums\FileOperationType;
use App\Enums\Permission as P;
use App\Models\Import;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\Catalog\Jobs\ExportCategoriesJob;
use Modules\Catalog\Models\Category;
use Modules\Users\Models\User;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

beforeEach(function () {
    File::deleteDirectory(storage_path('app/imports'));
    Storage::fake('imports');
    Storage::fake('local');
});

function categoryExportUser(array $permissions = []): User
{
    $user = User::factory()->create(['type' => 'admin']);
    foreach ($permissions as $p) {
        Permission::findOrCreate($p, 'api');
        $user->givePermissionTo($p);
    }
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function categoryExportRow(array $overrides = []): Import
{
    return Import::create(array_merge([
        'type' => FileOperationType::CATEGORY_EXPORT,
        'file_path' => '',
        'file_name' => '',
        'status' => 'pending',
        'total_rows' => 0,
        'created_by' => User::factory()->create(['type' => 'admin'])->id,
    ], $overrides));
}

function categoryPair(): array
{
    $parent = Category::create([
        'name' => ['en' => 'Electronics', 'ar' => 'الكترونيات'],
        'details' => ['en' => 'Devices', 'ar' => 'أجهزة'],
        'slug' => 'electronics',
        'status' => 1,
        'is_featured' => 1,
        'parent_id' => null,
    ]);

    $child = Category::create([
        'name' => ['en' => 'Phones', 'ar' => 'هواتف'],
        'details' => ['en' => '', 'ar' => ''],
        'slug' => 'phones',
        'status' => 1,
        'is_featured' => 0,
        'parent_id' => $parent->id,
    ]);

    return [$parent, $child];
}

it('rejects every category export route without a token', function (string $method, string $uri) {
    $this->json($method, $uri, [])->assertUnauthorized();
})->with([
    ['GET', '/api/v1/categories/export'],
    ['GET', '/api/v1/categories/export/1'],
    ['GET', '/api/v1/categories/export/1/download'],
    ['POST', '/api/v1/categories/export/1/cancel'],
]);

it('gates every category export route on export-category', function (string $method, string $uri) {
    categoryExportUser([]);
    $this->json($method, $uri, [])->assertForbidden();

    categoryExportUser([P::EXPORT_CATEGORY]);
    expect($this->json($method, $uri, [])->baseResponse->getStatusCode())->not->toBe(403);
})->with([
    ['GET', '/api/v1/categories/export'],
    ['GET', '/api/v1/categories/export/1'],
    ['GET', '/api/v1/categories/export/1/download'],
    ['POST', '/api/v1/categories/export/1/cancel'],
]);

it('queues a category export and dispatches the job', function () {
    Queue::fake();
    $user = categoryExportUser([P::EXPORT_CATEGORY]);

    $res = $this->getJson('/api/v1/categories/export')->assertStatus(202);

    $row = Import::findOrFail($res->json('data.export_id'));
    expect($row->type)->toBe(FileOperationType::CATEGORY_EXPORT)
        ->and($row->status)->toBe('pending')
        ->and($row->created_by)->toBe($user->id);

    Queue::assertPushed(ExportCategoriesJob::class);
});

it('exports every category with hierarchy and translation columns', function () {
    $user = categoryExportUser([P::EXPORT_CATEGORY]);
    categoryPair();
    $row = categoryExportRow(['created_by' => $user->id]);

    (new ExportCategoriesJob($row->id))->handle();

    $row->refresh();
    expect($row->status)->toBe('completed')
        ->and($row->total_rows)->toBe(2)
        ->and($row->success_rows)->toBe(2)
        ->and($row->file_path)->not->toBe('');

    $path = Storage::disk('imports')->path($row->file_path);
    expect(is_file($path))->toBeTrue();

    $sheet = IOFactory::load($path)->getActiveSheet();
    $rows = $sheet->toArray(null, true, false, false);

    expect($rows[0])->toBe(['name_en', 'name_ar', 'details_en', 'details_ar', 'parent_name_en', 'status', 'is_featured', 'image_desktop_url', 'image_mobile_url'])
        ->and($rows[1][0])->toBe('Electronics')
        ->and($rows[1][1])->toBe('الكترونيات')
        ->and($rows[2][0])->toBe('Phones')
        ->and($rows[2][4])->toBe('Electronics');
});

it('answers the export status envelope and hides another admin run', function () {
    $user = categoryExportUser([P::EXPORT_CATEGORY]);
    $row = categoryExportRow(['created_by' => $user->id, 'status' => 'completed', 'total_rows' => 2, 'processed_rows' => 2, 'success_rows' => 2]);

    $res = $this->getJson("/api/v1/categories/export/{$row->id}")->assertOk();
    $res->assertJsonPath('data.status', 'completed')
        ->assertJsonPath('data.successful_rows', 2);
    expect($res->headers->get('Cache-Control'))->toContain('no-store');

    $other = categoryExportRow(['created_by' => User::factory()->create(['type' => 'admin'])->id]);
    $this->getJson("/api/v1/categories/export/{$other->id}")->assertNotFound();
});

it('downloads a completed export and refuses a pending one', function () {
    $user = categoryExportUser([P::EXPORT_CATEGORY]);
    categoryPair();
    $row = categoryExportRow(['created_by' => $user->id]);

    $this->getJson("/api/v1/categories/export/{$row->id}/download")->assertStatus(409);

    (new ExportCategoriesJob($row->id))->handle();
    $row->refresh();

    $res = $this->get("/api/v1/categories/export/{$row->id}/download")->assertOk();
    expect($res->headers->get('content-disposition'))->toContain('categories-export-');
});

it('cancels a pending export and refuses a terminal one', function () {
    $user = categoryExportUser([P::EXPORT_CATEGORY]);
    $row = categoryExportRow(['created_by' => $user->id]);

    $this->postJson("/api/v1/categories/export/{$row->id}/cancel")
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled');
    expect($row->fresh()->status)->toBe('cancelled');

    $this->postJson("/api/v1/categories/export/{$row->id}/cancel")->assertStatus(409);
});
