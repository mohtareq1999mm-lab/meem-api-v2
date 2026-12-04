<?php

// K2b: the bulk-delete trio ported from legacy CategoryController lines 223-314
// on the shared file-operation foundation (imports table + Import model +
// OperationHeartbeat signal files + BulkDeleteCategoriesJob). Route surface =
// legacy Rest/Routes.php lines 186-196, registered before the apiResource.

use App\Enums\FileOperationType;
use App\Enums\Permission as P;
use App\Models\Import;
use App\Support\OperationHeartbeat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Modules\Catalog\Jobs\BulkDeleteCategoriesJob;
use Modules\Catalog\Models\Category;
use Modules\Users\Models\User;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function bulkAdmin(array $permissions = []): User
{
    $user = User::factory()->create(['type' => 'admin']);
    foreach ($permissions as $p) {
        Permission::findOrCreate($p, 'api');
        $user->givePermissionTo($p);
    }
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function bulkCategory(array $overrides = []): Category
{
    static $i = 100;
    $i++;

    return Category::create(array_merge([
        'name' => ['en' => "Bulk {$i}", 'ar' => "جملة {$i}"],
        'slug' => "bulk-{$i}",
        'status' => true,
    ], $overrides));
}

function bulkOwner(): int
{
    return User::factory()->create(['type' => 'admin'])->id;
}

function bulkSignalDir(): string
{
    return storage_path('app/imports');
}

function bulkClearSignals(): void
{
    foreach (glob(bulkSignalDir().'/*.json') ?: [] as $file) {
        @unlink($file);
    }
}

beforeEach(fn () => bulkClearSignals());
afterEach(fn () => bulkClearSignals());

// ---- auth + permission matrix ----

it('rejects the bulk-delete routes without a token', function () {
    $this->postJson('/api/v1/categories/bulk-delete', [])->assertUnauthorized();
    $this->getJson('/api/v1/categories/bulk-delete/1')->assertUnauthorized();
    $this->postJson('/api/v1/categories/bulk-delete/1/cancel')->assertUnauthorized();
});

it('gates the bulk-delete routes on delete-category', function (string $method, string $uri) {
    bulkAdmin();
    expect($this->json($method, $uri)->status())->toBe(403);

    bulkAdmin([P::DELETE_CATEGORY]);
    expect($this->json($method, $uri, [])->status())->not->toBe(403);
})->with([
    ['POST', '/api/v1/categories/bulk-delete'],
    ['GET', '/api/v1/categories/bulk-delete/1'],
    ['POST', '/api/v1/categories/bulk-delete/1/cancel'],
]);

// ---- bulkDelete ----

it('validates the ids payload', function (array $payload, string $field) {
    bulkAdmin([P::DELETE_CATEGORY]);

    $this->postJson('/api/v1/categories/bulk-delete', $payload)
        ->assertStatus(422)
        ->assertJsonValidationErrors($field);
})->with([
    'missing' => [[], 'ids'],
    'empty' => [['ids' => []], 'ids'],
    'not an array' => [['ids' => 5], 'ids'],
    'non integer' => [['ids' => ['x']], 'ids.0'],
    'unknown id' => [['ids' => [999999]], 'ids.0'],
]);

it('rejects a duplicated id in the payload', function () {
    bulkAdmin([P::DELETE_CATEGORY]);
    $category = bulkCategory();

    $this->postJson('/api/v1/categories/bulk-delete', ['ids' => [$category->id, $category->id]])
        ->assertStatus(422)
        ->assertJsonValidationErrors('ids.1');
});

it('creates a pending import, writes the ids signal and dispatches the job', function () {
    Queue::fake();
    $user = bulkAdmin([P::DELETE_CATEGORY]);
    $a = bulkCategory();
    $b = bulkCategory();

    $json = $this->postJson('/api/v1/categories/bulk-delete', ['ids' => [$a->id, $b->id]])
        ->assertStatus(202)
        ->json();

    expect($json['success'])->toBeTrue();
    expect($json['message'])->toBe(__('message.MESSAGE.CATEGORY_BULK_DELETE_STARTED'));
    expect($json['data']['status'])->toBe('pending');

    $import = Import::findOrFail($json['data']['bulk_delete_id']);
    expect($import->type)->toBe(FileOperationType::CATEGORY_BULK_DELETE);
    expect($import->status)->toBe('pending');
    expect($import->total_rows)->toBe(2);
    expect($import->created_by)->toBe($user->id);

    // the imports table has no operation_type column in legacy, so the model must
    // not have tried to write it
    expect($import->getAttributes())->not->toHaveKey('operation_type');

    $signal = OperationHeartbeat::for($import->id)->read('ids');
    expect($signal['ids'])->toBe([$a->id, $b->id]);

    Queue::assertPushed(BulkDeleteCategoriesJob::class, fn ($job) => true);
});

// ---- bulkDeleteStatus ----

it('answers 404 for an unknown bulk-delete id', function () {
    bulkAdmin([P::DELETE_CATEGORY]);

    $this->getJson('/api/v1/categories/bulk-delete/999999')->assertNotFound();
});

it('reports the stored status with the progress signal and no-cache headers', function () {
    bulkAdmin([P::DELETE_CATEGORY]);
    $import = Import::create([
        'type' => FileOperationType::CATEGORY_BULK_DELETE,
        'file_path' => '',
        'file_name' => '',
        'status' => 'processing',
        'total_rows' => 4,
        'created_by' => bulkOwner(),
    ]);
    OperationHeartbeat::for($import->id)->write('progress', [
        'processed_rows' => 2,
        'success_rows' => 1,
        'failed_rows' => 1,
        'progress' => 50.0,
    ]);

    $response = $this->getJson("/api/v1/categories/bulk-delete/{$import->id}")->assertOk();

    expect($response->headers->get('Cache-Control'))->toContain('no-store');
    expect($response->headers->get('Pragma'))->toBe('no-cache');

    $json = $response->json();
    expect($json['status'])->toBe(200);
    // quirk pinned: this response is a plain response()->json(), so the constant
    // goes out untranslated, unlike the apiResponse paths above.
    expect($json['message'])->toBe('MESSAGE.CATEGORY_BULK_DELETE_STATUS_FETCHED');
    expect($json['data'])->toHaveKeys([
        'id', 'status', 'total_rows', 'processed_rows', 'successful_rows',
        'failed_rows', 'errors', 'error_count', 'created_at', 'completed_at',
    ]);
    expect($json['data']['status'])->toBe('processing');
    // the progress signal wins over the stored counters
    expect($json['data']['processed_rows'])->toBe(2);
    expect($json['data']['successful_rows'])->toBe(1);
    expect($json['data']['completed_at'])->toBeNull();
});

it('reports cancelling while a cancel signal is pending', function () {
    bulkAdmin([P::DELETE_CATEGORY]);
    $import = Import::create([
        'type' => FileOperationType::CATEGORY_BULK_DELETE,
        'file_path' => '',
        'file_name' => '',
        'status' => 'processing',
        'total_rows' => 1,
        'created_by' => bulkOwner(),
    ]);
    OperationHeartbeat::for($import->id)->write('cancel', ['cancelled_at' => now()->toIso8601String()]);

    expect($this->getJson("/api/v1/categories/bulk-delete/{$import->id}")->json('data.status'))
        ->toBe('cancelling');
});

// ---- cancelBulkDelete ----

it('writes the cancel signal for a running import', function () {
    bulkAdmin([P::DELETE_CATEGORY]);
    $import = Import::create([
        'type' => FileOperationType::CATEGORY_BULK_DELETE,
        'file_path' => '',
        'file_name' => '',
        'status' => 'processing',
        'total_rows' => 1,
        'created_by' => bulkOwner(),
    ]);

    $json = $this->postJson("/api/v1/categories/bulk-delete/{$import->id}/cancel")->assertOk()->json();

    expect($json['message'])->toBe(__('message.MESSAGE.IMPORT_CANCELLED_SUCCESSFULLY'));
    expect($json['data']['status'])->toBe('cancelling');
    expect(OperationHeartbeat::for($import->id)->exists('cancel'))->toBeTrue();
});

it('refuses to cancel a terminal import with 409', function (string $status) {
    bulkAdmin([P::DELETE_CATEGORY]);
    $import = Import::create([
        'type' => FileOperationType::CATEGORY_BULK_DELETE,
        'file_path' => '',
        'file_name' => '',
        'status' => $status,
        'total_rows' => 1,
        'created_by' => bulkOwner(),
    ]);

    $json = $this->postJson("/api/v1/categories/bulk-delete/{$import->id}/cancel")
        ->assertStatus(409)
        ->json();

    expect($json['success'])->toBeFalse();
    expect($json['message'])->toBe(__('message.MESSAGE.IMPORT_CANNOT_CANCEL'));
    expect(OperationHeartbeat::for($import->id)->exists('cancel'))->toBeFalse();
})->with(['completed', 'completed_with_errors', 'failed', 'cancelled']);

it('answers 404 when cancelling an unknown id', function () {
    bulkAdmin([P::DELETE_CATEGORY]);

    $this->postJson('/api/v1/categories/bulk-delete/999999/cancel')->assertNotFound();
});

// ---- the job ----

it('deletes leaf categories and completes', function () {
    $a = bulkCategory();
    $b = bulkCategory();
    $import = Import::create([
        'type' => FileOperationType::CATEGORY_BULK_DELETE,
        'file_path' => '',
        'file_name' => '',
        'status' => 'pending',
        'total_rows' => 2,
        'created_by' => bulkOwner(),
    ]);
    OperationHeartbeat::for($import->id)->write('ids', ['ids' => [$a->id, $b->id]]);

    (new BulkDeleteCategoriesJob($import->id))->handle();

    $import->refresh();
    expect($import->status)->toBe('completed');
    expect($import->processed_rows)->toBe(2);
    expect($import->success_rows)->toBe(2);
    expect($import->failed_rows)->toBe(0);
    expect($import->errors)->toBe([]);
    expect(Category::withTrashed()->whereIn('id', [$a->id, $b->id])->whereNull('deleted_at')->count())->toBe(0);
    expect(OperationHeartbeat::for($import->id)->read('progress')['processed_rows'])->toBe(2);
});

it('records an error for a category that still has children and finishes with errors', function () {
    $parent = bulkCategory();
    $child = bulkCategory(['parent_id' => $parent->id, 'level' => 2]);
    $leaf = bulkCategory();

    $import = Import::create([
        'type' => FileOperationType::CATEGORY_BULK_DELETE,
        'file_path' => '',
        'file_name' => '',
        'status' => 'pending',
        'total_rows' => 3,
        'created_by' => bulkOwner(),
    ]);
    OperationHeartbeat::for($import->id)->write('ids', ['ids' => [$parent->id, $leaf->id, 999999]]);

    (new BulkDeleteCategoriesJob($import->id))->handle();

    $import->refresh();
    expect($import->status)->toBe('completed_with_errors');
    expect($import->processed_rows)->toBe(3);
    expect($import->success_rows)->toBe(1);
    expect($import->failed_rows)->toBe(2);

    $errors = collect($import->errors)->keyBy('category_id');
    // the job runs outside a request, so the app locale (ar) applies
    expect($errors[$parent->id]['error'])->toBe(trans('message.MESSAGE.CATEGORY_BULK_DELETE_HAS_CHILDREN', [], 'ar'));
    expect($errors[999999]['error'])->toBe(trans('message.MESSAGE.CATEGORY_BULK_DELETE_NOT_FOUND', [], 'ar'));
    expect($errors[999999]['category_name_en'])->toBe('');

    // the parent survives because it still has a child
    expect(Category::find($parent->id))->not->toBeNull();
    expect(Category::find($child->id))->not->toBeNull();
    expect(Category::find($leaf->id))->toBeNull();
});

it('fails when nothing could be deleted', function () {
    $parent = bulkCategory();
    bulkCategory(['parent_id' => $parent->id, 'level' => 2]);

    $import = Import::create([
        'type' => FileOperationType::CATEGORY_BULK_DELETE,
        'file_path' => '',
        'file_name' => '',
        'status' => 'pending',
        'total_rows' => 1,
        'created_by' => bulkOwner(),
    ]);
    OperationHeartbeat::for($import->id)->write('ids', ['ids' => [$parent->id]]);

    (new BulkDeleteCategoriesJob($import->id))->handle();

    expect($import->refresh()->status)->toBe('failed');
});

it('marks the import cancelled when a cancel signal is already present', function () {
    $category = bulkCategory();
    $import = Import::create([
        'type' => FileOperationType::CATEGORY_BULK_DELETE,
        'file_path' => '',
        'file_name' => '',
        'status' => 'pending',
        'total_rows' => 1,
        'created_by' => bulkOwner(),
    ]);
    OperationHeartbeat::for($import->id)->write('ids', ['ids' => [$category->id]]);
    OperationHeartbeat::for($import->id)->write('cancel', ['cancelled_at' => now()->toIso8601String()]);

    (new BulkDeleteCategoriesJob($import->id))->handle();

    expect($import->refresh()->status)->toBe('cancelled');
    // nothing was deleted
    expect(Category::find($category->id))->not->toBeNull();
});

it('does nothing for an import that is already terminal', function () {
    $category = bulkCategory();
    $import = Import::create([
        'type' => FileOperationType::CATEGORY_BULK_DELETE,
        'file_path' => '',
        'file_name' => '',
        'status' => 'completed',
        'total_rows' => 1,
        'created_by' => bulkOwner(),
    ]);
    OperationHeartbeat::for($import->id)->write('ids', ['ids' => [$category->id]]);

    (new BulkDeleteCategoriesJob($import->id))->handle();

    expect($import->refresh()->status)->toBe('completed');
    expect(Category::find($category->id))->not->toBeNull();
});
