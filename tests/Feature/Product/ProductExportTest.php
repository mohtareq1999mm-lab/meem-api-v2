<?php

// K6c: products export (legacy Rest/Routes.php 263-267), ProductExportController,
// ExportProductsJob, the product workbook schema and its export sheets.

use App\Enums\FileOperationType;
use App\Enums\Permission as P;
use App\Enums\Role;
use App\Models\Import;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\Product\Jobs\ExportProductsJob;
use Modules\Product\Models\Product;
use Modules\Product\Workbook\ProductWorkbookSchema;
use Modules\Users\Models\User;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

beforeEach(function () {
    // Heartbeat signals live on disk and outlive the database between cases.
    File::deleteDirectory(storage_path('app/imports'));
});

function exportUser(array $permissions = [], string $type = 'admin'): User
{
    $user = User::factory()->create(['type' => $type]);
    foreach ($permissions as $p) {
        Permission::findOrCreate($p, 'api');
        $user->givePermissionTo($p);
    }
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function exportRow(array $overrides = []): Import
{
    return Import::create(array_merge([
        'type' => FileOperationType::PRODUCT_EXPORT,
        'file_path' => '',
        'file_name' => '',
        'status' => 'pending',
        'total_rows' => 0,
        'created_by' => User::factory()->create(['type' => 'admin'])->id,
    ], $overrides));
}

function exportProduct(array $overrides = []): Product
{
    static $n = 0;
    $n++;

    return Product::create(array_merge([
        'name' => ['en' => "Export {$n}", 'ar' => "تصدير {$n}"],
        'slug' => "export-{$n}",
        'description' => ['en' => 'd', 'ar' => 'و'],
        'price' => 100,
        'quantity' => 5,
        'stock_quantity' => 5,
        'in_stock' => true,
        'status' => true,
        'product_type' => 'simple',
    ], $overrides));
}

// ---- routes ----

it('rejects every export route without a token', function (string $method, string $uri) {
    $this->json($method, $uri, [])->assertUnauthorized();
})->with([
    ['GET', '/api/v1/products/export'],
    ['POST', '/api/v1/products/export'],
    ['GET', '/api/v1/products/export/1'],
    ['GET', '/api/v1/products/export/1/download'],
    ['POST', '/api/v1/products/export/1/cancel'],
]);

it('gates every export route on export-product', function (string $method, string $uri) {
    exportUser([]);
    $this->json($method, $uri, [])->assertForbidden();

    exportUser([P::EXPORT_PRODUCT]);
    expect($this->json($method, $uri, [])->status())->not->toBe(403);
})->with([
    ['GET', '/api/v1/products/export'],
    ['POST', '/api/v1/products/export'],
    ['GET', '/api/v1/products/export/1'],
    ['GET', '/api/v1/products/export/1/download'],
    ['POST', '/api/v1/products/export/1/cancel'],
]);

// ---- start an export ----

it('starts an export and dispatches the job', function () {
    Queue::fake();
    $user = exportUser([P::EXPORT_PRODUCT]);

    $res = $this->getJson('/api/v1/products/export')->assertStatus(202);

    $res->assertJsonPath('data.status', 'pending');
    $id = $res->json('data.export_id');
    expect($id)->toBeInt();

    $row = Import::findOrFail($id);
    expect($row->type)->toBe(FileOperationType::PRODUCT_EXPORT);
    expect($row->status)->toBe('pending');
    expect($row->created_by)->toBe($user->id);
    // The legacy controller writes empty strings, not nulls.
    expect($row->file_path)->toBe('');
    expect($row->file_name)->toBe('');

    Queue::assertPushed(ExportProductsJob::class);
});

it('accepts the same export filters on POST and rejects an invalid one', function () {
    Queue::fake();
    exportUser([P::EXPORT_PRODUCT]);

    $this->postJson('/api/v1/products/export', ['product_type' => 'simple', 'status' => true])
        ->assertStatus(202);

    // The legacy manual validation answers its own envelope, not the ApiResponse one.
    $bad = $this->postJson('/api/v1/products/export', ['product_type' => 'nope'])->assertStatus(422);
    $bad->assertJsonPath('success', false);
    $bad->assertJsonPath('message', 'Validation failed');
    expect($bad->json('errors.product_type'))->not->toBeNull();
});

it('replays the same export for a repeated idempotency key', function () {
    Queue::fake();
    exportUser([P::EXPORT_PRODUCT]);

    $first = $this->getJson('/api/v1/products/export', ['Idempotency-Key' => 'abc-1'])->assertStatus(202);
    $second = $this->getJson('/api/v1/products/export', ['Idempotency-Key' => 'abc-1'])->assertStatus(202);

    expect($second->json('data.export_id'))->toBe($first->json('data.export_id'));
    expect(Import::query()->count())->toBe(1);
});

// ---- status ----

it('answers the status envelope with no-cache headers', function () {
    $user = exportUser([P::EXPORT_PRODUCT]);
    $row = exportRow(['created_by' => $user->id, 'total_rows' => 3, 'processed_rows' => 3, 'success_rows' => 3]);

    $res = $this->getJson("/api/v1/products/export/{$row->id}")->assertOk();

    $res->assertJsonPath('status', 200);
    $res->assertJsonPath('success', true);
    // The legacy controller reuses the brand export message here.
    $res->assertJsonPath('message', 'Brand export status fetched successfully');
    $res->assertJsonPath('data.id', $row->id);
    $res->assertJsonPath('data.successful_rows', 3);
    $res->assertJsonPath('data.error_count', 0);
    expect($res->headers->get('Cache-Control'))->toContain('no-store');
});

it('answers 404 for an export of another user and lets a super admin read it', function () {
    $owner = exportUser([P::EXPORT_PRODUCT]);
    $row = exportRow(['created_by' => $owner->id]);

    $other = exportUser([P::EXPORT_PRODUCT]);
    $this->getJson("/api/v1/products/export/{$row->id}")->assertNotFound();

    $admin = User::factory()->create(['type' => 'admin']);
    Spatie\Permission\Models\Role::create(['name' => Role::SUPER_ADMIN, 'display_name' => 'Super Admin', 'guard_name' => 'api']);
    $admin->assignRole(Role::SUPER_ADMIN);
    // The route still needs export-product: the super admin only widens the ownership scope.
    Permission::findOrCreate(P::EXPORT_PRODUCT, 'api');
    $admin->givePermissionTo(P::EXPORT_PRODUCT);
    Sanctum::actingAs($admin, ['*'], 'sanctum');
    $this->getJson("/api/v1/products/export/{$row->id}")->assertOk();

    expect($other->id)->not->toBe($owner->id);
});

// ---- cancel ----

it('cancels a pending export and writes the cancel signal', function () {
    $user = exportUser([P::EXPORT_PRODUCT]);
    $row = exportRow(['created_by' => $user->id]);

    $this->postJson("/api/v1/products/export/{$row->id}/cancel")
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled');

    expect($row->fresh()->status)->toBe('cancelled');
});

it('answers 409 when cancelling a terminal export', function (string $status) {
    $user = exportUser([P::EXPORT_PRODUCT]);
    $row = exportRow(['created_by' => $user->id, 'status' => $status]);

    $this->postJson("/api/v1/products/export/{$row->id}/cancel")->assertStatus(409);
})->with(['completed', 'completed_with_errors', 'failed', 'cancelled']);

// ---- download ----

it('answers 409 for a download that is not ready', function () {
    Storage::fake('imports');
    $user = exportUser([P::EXPORT_PRODUCT]);
    $row = exportRow(['created_by' => $user->id, 'status' => 'processing']);

    $this->getJson("/api/v1/products/export/{$row->id}/download")->assertStatus(409);
});

it('downloads a completed export as an xlsx attachment', function () {
    Storage::fake('imports');
    Storage::disk('imports')->put('products.xlsx', 'xlsx-bytes');
    $user = exportUser([P::EXPORT_PRODUCT]);
    $row = exportRow(['created_by' => $user->id, 'status' => 'completed', 'file_path' => 'products.xlsx', 'file_name' => 'products.xlsx']);

    $res = $this->get("/api/v1/products/export/{$row->id}/download")->assertOk();

    expect($res->headers->get('content-type'))->toContain('spreadsheetml');
    expect($res->headers->get('content-disposition'))->toContain('products.xlsx');
});

// ---- the job and the workbook ----

it('writes the seven-sheet workbook and marks the export completed', function () {
    Storage::fake('imports');
    exportProduct(['sku' => 'SKU-1']);

    $row = exportRow();
    (new ExportProductsJob($row->id))->handle();

    $row->refresh();
    expect($row->status)->toBe('completed');
    expect($row->total_rows)->toBe(1);
    expect($row->file_path)->not->toBe('');
    Storage::disk('imports')->assertExists($row->file_path);

    $path = Storage::disk('imports')->path($row->file_path);
    $spreadsheet = IOFactory::load($path);
    $titles = $spreadsheet->getSheetNames();

    expect($titles)->toBe([
        'products',
        'product_barcodes',
        'product_variants',
        'categories',
        'brands',
        'tags',
        'images',
    ]);

    $sheet = $spreadsheet->getSheetByName('products');
    expect($sheet->getCell('A1')->getValue())->toBe('sku');
    expect($sheet->getCell('A2')->getValue())->toBe('SKU-1');
    expect($sheet->getCell('F1')->getValue())->toBe('price');
});

it('marks the export failed when the row is not an export operation', function () {
    Storage::fake('imports');
    $row = exportRow(['type' => 'product']);

    (new ExportProductsJob($row->id))->handle();

    expect($row->fresh()->status)->toBe('failed');
});

it('applies the declared export filters', function () {
    Storage::fake('imports');
    exportProduct(['sku' => 'ON', 'status' => true]);
    exportProduct(['sku' => 'OFF', 'status' => false]);

    $row = exportRow();
    (new ExportProductsJob($row->id, ['status' => false]))->handle();

    $row->refresh();
    expect($row->total_rows)->toBe(1);

    $spreadsheet = IOFactory::load(Storage::disk('imports')->path($row->file_path));
    expect($spreadsheet->getSheetByName('products')->getCell('A2')->getValue())->toBe('OFF');
});

it('drops the flash-sale and slider sheets from the workbook contract (S25)', function () {
    expect(ProductWorkbookSchema::keys())->toBe([
        'products',
        'product_barcodes',
        'product_variants',
        'categories',
        'brands',
        'tags',
        'images',
    ]);
    expect(ProductWorkbookSchema::headings('products'))->toContain('has_flash_sale');
    expect(ProductWorkbookSchema::exportFilters('products'))
        ->toBe(['status', 'product_type', 'item_type', 'category_id', 'brand_id']);
    expect(ProductWorkbookSchema::keyColumn('products'))->toBe('sku');
});
