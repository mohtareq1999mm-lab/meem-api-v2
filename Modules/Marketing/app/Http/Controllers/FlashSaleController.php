<?php

namespace Modules\Marketing\Http\Controllers;

use App\Enums\FrontendResource;
use App\Enums\Permission;
use App\Exceptions\MarvelException;
use App\Http\Controllers\CoreController;
use App\Traits\ApiResponse;
use App\Traits\HasCache;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Marketing\Http\Requests\CreateFlashSaleRequest;
use Modules\Marketing\Http\Requests\UpdateFlashSaleRequest;
use Modules\Marketing\Http\Resources\FlashSaleResource;
use Modules\Marketing\Models\FlashSale;
use Modules\Marketing\Repositories\FlashSaleRepository;
use Modules\Product\Models\Product;
use Symfony\Component\HttpKernel\Exception\HttpException;

// Parity port of Marvel\Http\Controllers\FlashSaleController
// (legacy packages/marvel/src/Http/Controllers/FlashSaleController.php, all lines).
// getProductsByFlashSale/fetchProductsByFlashSale have no route in legacy and are not ported.
// The FlashSaleProcessed event is only fired by the vendor request flow (shops) and is excluded.
class FlashSaleController extends CoreController
{
    use ApiResponse, HasCache;

    public function __construct(private readonly FlashSaleRepository $repository)
    {
        $this->middleware('permission:'.Permission::VIEW_FlASH_SALE, ['only' => ['index', 'show']]);
        $this->middleware('permission:'.Permission::CREATE_FlASH_SALE, ['only' => ['store']]);
        $this->middleware('permission:'.Permission::UPDATE_FlASH_SALE, ['only' => ['update', 'reorder']]);
        $this->middleware('permission:'.Permission::DELETE_FlASH_SALE, ['only' => ['destroy']]);
    }

    public function index(Request $request): JsonResponse
    {
        try {
            $limit = $request->per_page ?? $request->limit ?? 10;
            $flashSales = $this->fetchFlashSales($request)->paginate($limit)->withQueryString();
            $flashSaleData = FlashSaleResource::collection($flashSales)->response()->getData(true);
            $cache = $this->remember(FrontendResource::FLASH_SALES->value, md5($request->fullUrl()), $flashSaleData);

            return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, [
                'data' => $cache['data'] ?? [],
                'page' => $cache['meta']['current_page'] ?? 0,
                'current_page' => $cache['meta']['current_page'] ?? 0,
                'from' => $cache['meta']['from'] ?? 0,
                'to' => $cache['meta']['to'] ?? 0,
                'last_page' => $cache['meta']['last_page'] ?? 0,
                'path' => $cache['meta']['path'] ?? '',
                'per_page' => $cache['meta']['per_page'] ?? 0,
                'total' => $cache['meta']['total'] ?? 0,
                'next_page_url' => $cache['links']['next'] ?? '',
                'prev_page_url' => $cache['links']['prev'] ?? '',
                'last_page_url' => $cache['links']['last'] ?? '',
                'first_page_url' => $cache['links']['first'] ?? '',
            ]);
        } catch (MarvelException $e) {
            return $this->apiResponse(SOMETHING_WENT_WRONG, 500, false);
        }
    }

    /**
     * @return Builder<FlashSale>
     */
    public function fetchFlashSales(Request $request): Builder
    {
        $active = $request->active ?? null;
        $inactive = $request->inactive ?? null;
        $search = $request->search ?? null;
        $order = $request->order;
        $sortedBy = $request->sortedBy ?? 'asc';
        $query = $this->repository->modelQuery();
        if ($active) {
            $query = $query->valid();
        }
        if ($inactive) {
            $query = $query->invalid();
        }
        if ($search) {
            $query = $query->search('title', $search, app()->getLocale());
        }
        if ($order && in_array($order, ['id', 'title', 'slug', 'type', 'discount', 'status', 'start_date', 'end_date', 'created_at', 'updated_at'])) {
            $query = $query->orderBy($order, $sortedBy === 'desc' ? 'desc' : 'asc');
        }

        return $query;
    }

    public function store(CreateFlashSaleRequest $request): JsonResponse
    {
        try {
            $flashSale = $this->repository->storeFlashSale($request);
            $flashSale->load('products');
            $this->flushTag(FrontendResource::FLASH_SALES->value);

            return $this->apiResponse(CREATE_FLASH_SALE_SUCCESSFULLY, 200, true, FlashSaleResource::make($flashSale));
        } catch (MarvelException $e) {
            return $this->apiResponse(SOMETHING_WENT_WRONG, 500, false);
        }
    }

    public function show(Request $request, string $params): JsonResponse
    {
        $flashSale = is_numeric($params)
            ? FlashSale::query()->with('products')->where('id', (int) $params)->first()
            : FlashSale::query()->with('products')->where('slug', $params)->first();

        if (! $flashSale) {
            return $this->apiResponse(NOT_FOUND, 404, false);
        }

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, FlashSaleResource::make($flashSale));
    }

    public function update(UpdateFlashSaleRequest $request, string $id): JsonResponse
    {
        try {
            $request->merge(['id' => $id]);
            $flashSale = $this->repository->updateFlashSale($request, $id);
            $flashSale->load('products');
            $this->flushTag(FrontendResource::FLASH_SALES->value);

            return $this->apiResponse(UPDATE_FLASH_SALE_SUCCESSFULLY, 200, true, FlashSaleResource::make($flashSale));
        } catch (MarvelException $e) {
            return $this->apiResponse(SOMETHING_WENT_WRONG, 500, false);
        }
    }

    public function reorder(Request $request): JsonResponse
    {
        try {
            $request->validate([
                'flash_sales' => 'required|array',
                'flash_sales.*' => 'required|exists:flash_sales,id',
            ]);
            $this->repository->reorder($request->flash_sales);

            return $this->apiResponse(FLASH_SALE_REORDERED_SUCCESSFULLY, 200, true);
        } catch (HttpException $e) {
            return $this->apiResponse(SOMETHING_WENT_WRONG, 500, false);
        }
    }

    public function destroy(string $id): JsonResponse
    {
        $flashSale = FlashSale::query()->find($id);
        if (! $flashSale) {
            return $this->apiResponse(NOT_FOUND, 404, false);
        }
        $flashSale->delete();
        $this->flushTag(FrontendResource::FLASH_SALES->value);

        return $this->apiResponse(DELETE_FLASH_SALE_SUCCESSFULLY, 200, true);
    }

    public function getFlashSaleInfoByProductID(Request $request): JsonResponse
    {
        $flashSaleInfo = [];
        $product = Product::query()->find($request->id);

        if ($product) {
            $flashSaleInfo = $product->flash_sales;
        }

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, $flashSaleInfo);
    }
}
