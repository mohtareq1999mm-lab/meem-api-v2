<?php

namespace Modules\Catalog\Http\Controllers;

use App\Enums\FileOperationType;
use App\Enums\FrontendResource;
use App\Enums\Permission;
use App\Exceptions\MarvelException;
use App\Http\Controllers\CoreController;
use App\Models\Import;
use App\Support\OperationHeartbeat;
use App\Traits\ApiResponse;
use App\Traits\HasCache;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Catalog\Http\Requests\BulkDeleteCategoriesRequest;
use Modules\Catalog\Http\Requests\CategoryCreateRequest;
use Modules\Catalog\Http\Requests\CategoryFeatureToggleRequest;
use Modules\Catalog\Http\Requests\CategoryUpdateRequest;
use Modules\Catalog\Http\Resources\CategoryResource;
use Modules\Catalog\Jobs\BulkDeleteCategoriesJob;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Repositories\CategoryRepository;
use Modules\Catalog\Services\CategoryHierarchyService;

// Parity port of Marvel\Http\Controllers\CategoryController
// (legacy packages/marvel/src/Http/Controllers/CategoryController.php lines 29-221).
//
// Deviations (docs/specs/catalog/tickets/K2-categories.md):
// S4 Prettus base class not ported (ADR 0024); K6b restores the K2 S5 products loads, counts and sort key.
// The bulk-delete trio (legacy lines 223-314) is ported here on the shared
// file-operation foundation (K2b, ADR 0043).
class CategoryController extends CoreController
{
    use ApiResponse, HasCache;

    public function __construct(private readonly CategoryRepository $repository)
    {
        $this->middleware('permission:'.Permission::VIEW_CATEGORIES, ['only' => ['index', 'show']]);
        $this->middleware('permission:'.Permission::CREATE_CATEGORY, ['only' => ['store']]);
        $this->middleware('permission:'.Permission::UPDATE_CATEGORY, ['only' => ['update']]);
        $this->middleware('permission:'.Permission::DELETE_CATEGORY, ['only' => ['destroy']]);
        $this->middleware('permission:'.Permission::UPDATE_CATEGORY, ['only' => ['addOrRemoveCategoryFromFeature']]);
        $this->middleware('permission:'.Permission::DELETE_CATEGORY, ['only' => ['bulkDelete', 'bulkDeleteStatus', 'cancelBulkDelete']]);
    }

    public function index(Request $request): JsonResponse
    {
        $parent = $request->parent ?? null;
        $selfId = $request->exceptSelf ?? null;
        $limit = (int) ($request->per_page ?? $request->limit ?? 15);
        $limit = $limit > 0 ? min($limit, 100) : 15;
        $active = $request->active ?? null;
        $inactive = $request->inactive ?? null;
        $search = $request->search ?? null;
        $featureCategory = $request->input('feature-category');
        $level = $request->input('level', $request->query('level'));
        $parentId = $request->input('parent_id', $request->query('parent_id'));
        $statusParam = $request->input('status', $request->query('status'));
        $activeNavParam = $request->input('active_nav', $request->query('active_nav'));
        $order = $request->order;
        $sortedBy = $request->sortedBy ?? 'asc';

        $categoriesQuery = $this->repository->query()->with(['parent'])->withCount(['products']);

        if ($featureCategory) {
            $categoriesQuery = $categoriesQuery->where('is_featured', true);
        }
        if ($activeNavParam !== null && $activeNavParam !== '') {
            if (in_array($activeNavParam, [1, '1', true, 'true', 'True', 'TRUE'], true)) {
                $categoriesQuery = $categoriesQuery->where('active_nav', true);
            } elseif (in_array($activeNavParam, [0, '0', false, 'false', 'False', 'FALSE'], true)) {
                $categoriesQuery = $categoriesQuery->where('active_nav', false);
            }
        }
        if ($order && in_array($order, ['id', 'name', 'slug', 'products_count', 'created_at', 'updated_at', 'level'])) {
            $categoriesQuery = $categoriesQuery->orderBy($order, $sortedBy === 'desc' ? 'desc' : 'asc');
        }
        if ($parent) {
            $categoriesQuery = $categoriesQuery->whereNull('parent_id');
        }
        if ($selfId) {
            $categoriesQuery = $categoriesQuery->where('id', '!=', $selfId);
        }
        if ($active) {
            $categoriesQuery = $categoriesQuery->active();
        }
        if ($inactive) {
            $categoriesQuery = $categoriesQuery->inactive();
        }
        // status param: ?status=1 / ?status=true vs ?status=0 / ?status=false (AND-combined, updates total)
        if ($statusParam !== null && $statusParam !== '') {
            $normalized = null;
            if (in_array($statusParam, [1, '1', true, 'true', 'True', 'TRUE'], true)) {
                $normalized = 1;
            } elseif (in_array($statusParam, [0, '0', false, 'false', 'False', 'FALSE'], true)) {
                $normalized = 0;
            }
            if ($normalized !== null) {
                $categoriesQuery = $categoriesQuery->where('status', $normalized);
            }
        }
        if ($search) {
            $categoriesQuery = $categoriesQuery->search('name', $search, app()->getLocale());
        }
        if ($level !== null && $level !== '') {
            if (is_numeric($level)) {
                $categoriesQuery = $categoriesQuery->where('level', (int) $level);
            }
        }
        if ($parentId !== null && $parentId !== '') {
            if (is_numeric($parentId)) {
                $categoriesQuery = $categoriesQuery->where('parent_id', (int) $parentId);
            } elseif (strtolower((string) $parentId) === 'null') {
                $categoriesQuery = $categoriesQuery->whereNull('parent_id');
            }
        }

        $categories = $categoriesQuery->paginate($limit);
        $data = CategoryResource::collection($categories)->response()->getData(true);
        $dataCache = $this->remember(FrontendResource::CATEGORIES->value, md5($request->fullUrl()), $data);

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, [
            'data' => $dataCache['data'] ?? [],
            'page' => $dataCache['meta']['current_page'] ?? 0,
            'current_page' => $dataCache['meta']['current_page'] ?? 0,
            'from' => $dataCache['meta']['from'] ?? 0,
            'to' => $dataCache['meta']['to'] ?? 0,
            'last_page' => $dataCache['meta']['last_page'] ?? 0,
            'path' => $dataCache['meta']['path'] ?? '',
            'per_page' => $dataCache['meta']['per_page'] ?? 0,
            'total' => $dataCache['meta']['total'] ?? 0,
            'next_page_url' => $dataCache['links']['next'] ?? '',
            'prev_page_url' => $dataCache['links']['prev'] ?? '',
            'last_page_url' => $dataCache['links']['last'] ?? '',
            'first_page_url' => $dataCache['links']['first'] ?? '',
        ]);
    }

    public function store(CategoryCreateRequest $request): JsonResponse
    {
        try {
            $category = $this->repository->saveCategory($request);
            $category->load('products');
            $this->flushTag(FrontendResource::CATEGORIES->value);

            return $this->apiResponse(CATEGORY_CREATED_SUCCESSFULLY, 200, true, CategoryResource::make($category));
        } catch (MarvelException $th) {
            throw new MarvelException(COULD_NOT_CREATE_THE_RESOURCE);
        }
    }

    public function show(Request $request, string $id): JsonResponse
    {
        try {
            $category = $this->repository->query()
                ->with(['parent', 'products'])
                ->withCount('products')
                ->where('id', $id)->firstOrFail();
            app(CategoryHierarchyService::class)->loadDirectChildren($category, true);

            return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, CategoryResource::make($category));
        } catch (MarvelException $e) {
            throw new MarvelException(NOT_FOUND);
        }
    }

    public function update(CategoryUpdateRequest $request, string $id): JsonResponse
    {
        try {
            $request->merge(['id' => $id]);
            $category = $this->categoryUpdate($request);
            $this->flushTag(FrontendResource::CATEGORIES->value);

            return $this->apiResponse(CATEGORY_UPDATED_SUCCESSFULLY, 200, true, CategoryResource::make($category));
        } catch (MarvelException $e) {
            throw new MarvelException(NOT_FOUND);
        }
    }

    private function categoryUpdate(CategoryUpdateRequest $request): Category
    {
        $category = $this->repository->findOrFail((int) $request->id);

        $category = $this->repository->updateCategory($request, $category);
        $category->load('products');

        return $category;
    }

    public function destroy(string $id): JsonResponse
    {
        try {
            $this->repository->findOrFail($id)->delete();

            return $this->apiResponse(CATEGORY_DELETED_SUCCESSFULLY, 200, true);
        } catch (ModelNotFoundException $e) {
            throw new MarvelException(NOT_FOUND);
        } catch (QueryException $e) {
            throw new MarvelException(CANNOT_DELETE_CATEGORY_WITH_ASSOCIATED_RESOURCES);
        }
    }

    public function bulkDelete(BulkDeleteCategoriesRequest $request): JsonResponse
    {
        $ids = array_values(array_unique($request->input('ids')));

        $import = Import::create([
            'type' => FileOperationType::CATEGORY_BULK_DELETE,
            'file_path' => '',
            'file_name' => '',
            'status' => 'pending',
            'total_rows' => count($ids),
            'created_by' => $request->user()->id,
        ]);

        $this->writeBulkDeleteIdsSignal($import->id, $ids);

        BulkDeleteCategoriesJob::dispatch($import->id);

        return $this->apiResponse(CATEGORY_BULK_DELETE_STARTED, 202, true, [
            'bulk_delete_id' => $import->id,
            'status' => $import->status,
        ]);
    }

    public function bulkDeleteStatus(int $id): JsonResponse
    {
        $import = Import::findOrFail($id);

        $progress = $this->readBulkDeleteSignal($import->id, 'progress');
        $cancelPending = $this->bulkDeleteSignalExists($import->id, 'cancel');

        $effectiveStatus = $cancelPending ? 'cancelling' : $import->status;

        $isTerminal = in_array($import->status, ['completed', 'completed_with_errors', 'failed', 'cancelled'], true);

        return response()->json([
            'status' => 200,
            'message' => CATEGORY_BULK_DELETE_STATUS_FETCHED,
            'success' => true,
            'data' => [
                'id' => $import->id,
                'status' => $effectiveStatus,
                'total_rows' => $import->total_rows,
                'processed_rows' => $progress['processed_rows'] ?? $import->processed_rows,
                'successful_rows' => $progress['success_rows'] ?? $import->success_rows,
                'failed_rows' => $progress['failed_rows'] ?? $import->failed_rows,
                'errors' => $import->errors,
                'error_count' => is_array($import->errors) ? count($import->errors) : 0,
                'created_at' => optional($import->created_at)->toIso8601String(),
                'completed_at' => $isTerminal ? optional($import->updated_at)->toIso8601String() : null,
            ],
        ])->header('Cache-Control', 'no-cache, no-store, must-revalidate')
            ->header('Pragma', 'no-cache')
            ->header('Expires', '0');
    }

    public function cancelBulkDelete(int $id): JsonResponse
    {
        $import = Import::findOrFail($id);

        if (in_array($import->status, ['completed', 'completed_with_errors', 'failed', 'cancelled'], true)) {
            return $this->apiResponse(__('message.MESSAGE.IMPORT_CANNOT_CANCEL'), 409, false);
        }

        $this->writeBulkDeleteIdsSignal($import->id, null, 'cancel');

        return $this->apiResponse(__('message.MESSAGE.IMPORT_CANCELLED_SUCCESSFULLY'), 200, true, [
            'bulk_delete_id' => $import->id,
            'status' => 'cancelling',
        ]);
    }

    protected function heartbeat(int $operationId): OperationHeartbeat
    {
        return OperationHeartbeat::for($operationId);
    }

    protected function bulkDeleteSignalExists(int $importId, string $type): bool
    {
        return $this->heartbeat($importId)->exists($type);
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function readBulkDeleteSignal(int $importId, string $type): ?array
    {
        return $this->heartbeat($importId)->read($type);
    }

    /**
     * @param  array<int, int>|null  $ids
     */
    protected function writeBulkDeleteIdsSignal(int $importId, ?array $ids, string $type = 'ids'): void
    {
        $data = $type === 'cancel' ? ['cancelled_at' => now()->toIso8601String()] : ['ids' => $ids];

        $this->heartbeat($importId)->write($type, $data);
    }

    public function addOrRemoveCategoryFromFeature(CategoryFeatureToggleRequest $request): JsonResponse
    {
        /** @var Category $category the legacy find() relies on the request's exists rule */
        $category = Category::query()->find($request->id);
        $category->is_featured = ! $category->is_featured;
        $category->save();
        $this->flushTag(FrontendResource::CATEGORIES->value);

        return $this->apiResponse(CATEGORY_FEATURE_TOGGLED_SUCCESSFULLY, 200, true);
    }
}
