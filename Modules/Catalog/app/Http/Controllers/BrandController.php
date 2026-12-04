<?php

namespace Modules\Catalog\Http\Controllers;

use App\Enums\FrontendResource;
use App\Enums\Permission;
use App\Exceptions\MarvelException;
use App\Http\Controllers\CoreController;
use App\Traits\ApiResponse;
use App\Traits\HasCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Catalog\Http\Requests\BrandCreateRequest;
use Modules\Catalog\Http\Requests\BrandsReorderRequest;
use Modules\Catalog\Http\Requests\BrandUpdateRequest;
use Modules\Catalog\Http\Resources\BrandResource;
use Modules\Catalog\Models\Brand;
use Modules\Catalog\Repositories\BrandRepository;

// Parity port of Marvel\Http\Controllers\BrandController
// (legacy packages/marvel/src/Http/Controllers/BrandController.php lines 17-141).
//
// Deviations recorded in docs/specs/catalog/tickets/K1-brands.md:
// S1: the repository is a plain class, so the query builder is asked for explicitly.
// K6b restores the K1 S2 `products` loads on store/update/show.
class BrandController extends CoreController
{
    use ApiResponse, HasCache;

    public function __construct(private readonly BrandRepository $repository)
    {
        $this->middleware('permission:'.Permission::VIEW_BRANDS, ['only' => ['index']]);
        $this->middleware('permission:'.Permission::VIEW_BRANDS, ['only' => ['show']]);
        $this->middleware('permission:'.Permission::CREATE_BRAND, ['only' => ['store']]);
        $this->middleware('permission:'.Permission::UPDATE_BRAND, ['only' => ['update']]);
        $this->middleware('permission:'.Permission::DELETE_BRAND, ['only' => ['destroy']]);
        $this->middleware('permission:'.Permission::UPDATE_BRAND, ['only' => ['reorder']]);
    }

    public function index(Request $request): JsonResponse
    {
        $limit = $request->per_page ?? $request->limit ?? 15;
        $active = $request->active ?? null;
        $inactive = $request->inactive ?? null;
        $search = $request->search ?? null;
        $order = $request->order;
        $sortedBy = $request->sortedBy ?? 'asc';

        $brandsQuery = $this->repository->query();

        if ($active) {
            $brandsQuery = $brandsQuery->active();
        }
        if ($inactive) {
            $brandsQuery = $brandsQuery->inactive();
        }
        if ($search) {
            $brandsQuery = $brandsQuery->search('name', $search, app()->getLocale());
        }
        if ($order && in_array($order, ['id', 'name', 'slug', 'status', 'created_at', 'updated_at'])) {
            $brandsQuery = $brandsQuery->orderBy($order, $sortedBy === 'desc' ? 'desc' : 'asc');
        }

        $brands = $brandsQuery->ordered()->paginate($limit);
        $data = BrandResource::collection($brands)->response()->getData(true);
        $dataCache = $this->remember(FrontendResource::BRANDS->value, md5($request->fullUrl()), $data);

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

    public function store(BrandCreateRequest $request): JsonResponse
    {
        try {
            $brand = $this->repository->saveBrand($request);
            $brand->load('products');
            $this->flushTag(FrontendResource::BRANDS->value);

            return $this->apiResponse(BRAND_CREATED_SUCCESSFULLY, 201, true, BrandResource::make($brand));
        } catch (\Exception $th) {
            throw new MarvelException(COULD_NOT_CREATE_THE_RESOURCE);
        }
    }

    public function show(Request $request, string $params): JsonResponse
    {
        try {
            if (is_numeric($params)) {
                $brand = $this->repository->query()->with('products')->where('id', (int) $params)->firstOrFail();
            } else {
                $brand = $this->repository->query()->with('products')->where('slug', $params)->firstOrFail();
            }

            return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, BrandResource::make($brand));
        } catch (\Exception $e) {
            throw new MarvelException(NOT_FOUND);
        }
    }

    public function update(BrandUpdateRequest $request, string $id): JsonResponse
    {
        try {
            $request->merge(['id' => $id]);
            $brand = $this->brandUpdate($request);
            $brand->load('products');
            $this->flushTag(FrontendResource::BRANDS->value);

            return $this->apiResponse(BRAND_UPDATED_SUCCESSFULLY, 200, true, BrandResource::make($brand));
        } catch (\Exception $e) {
            throw new MarvelException(NOT_FOUND);
        }
    }

    private function brandUpdate(BrandUpdateRequest $request): Brand
    {
        $brand = $this->repository->findOrFail((int) $request->id);

        return $this->repository->updateBrand($request, $brand);
    }

    public function destroy(string $id): JsonResponse
    {
        try {
            $this->repository->findOrFail($id)->delete();
            $this->flushTag(FrontendResource::BRANDS->value);

            return $this->apiResponse(BRAND_DELETED_SUCCESSFULLY, 200, true);
        } catch (\Exception $e) {
            throw new MarvelException(NOT_FOUND);
        }
    }

    public function reorder(BrandsReorderRequest $request): JsonResponse
    {
        $this->repository->reorder((array) $request->input('brands', []));
        $this->flushTag(FrontendResource::BRANDS->value);

        return $this->apiResponse(BRANDS_REORDERED_SUCCESSFULLY, 200, true);
    }
}
